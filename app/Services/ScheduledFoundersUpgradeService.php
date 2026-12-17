<?php

namespace App\Services;

use App\Models\FoundersCircleSetting;
use App\Models\RecurringEnrollment;
use App\Models\RecurringPayment;
use App\Models\ScheduledMembershipChange;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Schedules a separate Founders subscription after a verified paid magazine period. */
class ScheduledFoundersUpgradeService
{
    public function __construct(private TrialBillingService $stripe, private MagazineRecurringService $magazine) {}

    public function start(User $user, RecurringEnrollment $source, int $amount): ScheduledMembershipChange
    {
        $change = DB::transaction(function () use ($user, $source, $amount) {
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $source = RecurringEnrollment::lockForUpdate()->findOrFail($source->id);
            abort_unless((int) $source->user_id === (int) $user->id, 403);
            $settings = FoundersCircleSetting::find(1);
            abort_unless($settings && $settings->is_active && (int) $settings->monthly_amount_minor > 0, 422, 'Founders Circle is unavailable.');
            abort_unless((int) $settings->monthly_amount_minor === $amount, 422, 'The price changed. Please review it again.');
            abort_unless($source->kind === 'magazine' && $source->interval === 'month'
                && in_array($source->delivery_type, ['digital', 'both'], true)
                && in_array($source->status, ['active', 'past_due', 'canceled'], true)
                && strtolower($source->currency) === 'usd'
                && $source->stripe_subscription_id && $source->period_ends_at?->gt(now()->addMinute())
                && RecurringPayment::where('recurring_enrollment_id', $source->id)->exists(), 422,
                'A paid monthly magazine subscription is required.');
            abort_if(ScheduledMembershipChange::where('source_enrollment_id', $source->id)->where('status', 'canceling')->exists(), 422, 'Your previous plan change is being canceled.');
            $existing = ScheduledMembershipChange::where('source_enrollment_id', $source->id)->whereIn('status', ['pending', 'scheduled'])->first();
            if ($existing) {
                abort_unless($existing->target->amount_minor === $amount, 422, 'A plan change is already being processed.');
                return $existing;
            }
            abort_if(\App\Models\PrepaidFoundersChange::where('source_enrollment_id', $source->id)
                ->whereIn('status', ['pending', 'paid', 'scheduled'])->exists(), 422, 'A plan change is already being processed.');
            abort_if(\Illuminate\Support\Facades\Schema::hasTable('prepaid_magazine_changes') && \App\Models\PrepaidMagazineChange::where('source_enrollment_id', $source->id)
                ->whereIn('status', ['pending', 'paid', 'scheduled'])->exists(), 422, 'A plan change is already being processed.');
            abort_if(RecurringEnrollment::where('user_id', $user->id)->where('kind', 'founders')->blockingNewCheckout()->exists(), 422, 'A Founders Circle membership is already active or pending.');
            $target = RecurringEnrollment::create(['user_id' => $user->id, 'kind' => 'founders', 'interval' => 'month',
                'amount_minor' => $amount, 'currency' => $source->currency, 'status' => 'pending', 'starts_at' => $source->period_ends_at]);
            return ScheduledMembershipChange::create(['source_enrollment_id' => $source->id, 'target_enrollment_id' => $target->id,
                'starts_at' => $source->period_ends_at, 'status' => 'pending']);
        });
        $this->process($change);
        return $change->fresh();
    }

    /** Idempotent Stripe calls permit recovery when a response is lost. */
    public function process(ScheduledMembershipChange $change): void
    {
        DB::transaction(function () use ($change) {
            $change = ScheduledMembershipChange::lockForUpdate()->findOrFail($change->id);
            if ($change->status !== 'pending') return;
            $source = RecurringEnrollment::lockForUpdate()->findOrFail($change->source_enrollment_id);
            $target = RecurringEnrollment::lockForUpdate()->findOrFail($change->target_enrollment_id);
            abort_unless($source->user_id === $target->user_id && $target->kind === 'founders' && $target->interval === 'month'
                && $source->stripe_subscription_id && $source->period_ends_at && $source->period_ends_at->equalTo($change->starts_at), 422);
            $subscription = $this->stripe->stripe('GET', 'subscriptions/'.$source->stripe_subscription_id);
            abort_unless(($subscription['id'] ?? '') === $source->stripe_subscription_id, 502);
            $customer = is_array($subscription['customer'] ?? null) ? ($subscription['customer']['id'] ?? '') : ($subscription['customer'] ?? '');
            $method = is_array($subscription['default_payment_method'] ?? null) ? ($subscription['default_payment_method']['id'] ?? '') : ($subscription['default_payment_method'] ?? '');
            abort_unless(str_starts_with($customer, 'cus_'), 422, 'The current subscription has no saved payment customer.');
            if (!$method) {
                $customerData = $this->stripe->stripe('GET', 'customers/'.$customer);
                $method = $customerData['invoice_settings']['default_payment_method'] ?? '';
                if (is_array($method)) $method = $method['id'] ?? '';
            }
            abort_unless(is_string($method) && str_starts_with($method, 'pm_'), 422, 'The current subscription has no saved card.');
            // Stop the old renewal before creating another Stripe schedule. If
            // schedule creation fails, retries can safely complete the change;
            // the original paid access is not shortened.
            $this->magazine->cancel($source);
            $schedule = $this->createSchedule($change, $target, $customer, $method);
            abort_unless(str_starts_with($schedule['id'] ?? '', 'sub_sched_'), 502);
            $target->update(['stripe_schedule_id' => $schedule['id']]);
            $change->update(['status' => 'scheduled']);
        });
    }

    public function cancel(User $user, ScheduledMembershipChange $change): void
    {
        abort_unless((int) $change->source->user_id === (int) $user->id, 403);
        DB::transaction(function () use ($change) {
            $locked = ScheduledMembershipChange::lockForUpdate()->findOrFail($change->id);
            if (in_array($locked->status, ['pending', 'scheduled'], true)) $locked->update(['status' => 'canceling']);
        });
        $this->finishCancellation($change);
    }

    public function finishCancellation(ScheduledMembershipChange $change): void
    {
        DB::transaction(function () use ($change) {
            $change = ScheduledMembershipChange::lockForUpdate()->findOrFail($change->id);
            $source = RecurringEnrollment::lockForUpdate()->findOrFail($change->source_enrollment_id);
            $target = RecurringEnrollment::lockForUpdate()->findOrFail($change->target_enrollment_id);
            if ($change->status === 'canceled') return;
            abort_unless($change->status === 'canceling', 422);
            // The earlier source-cancellation response may also have been lost
            // in a rolled-back transaction. Reconcile it before reporting that
            // the queued change was canceled.
            $this->magazine->cancel($source);
            if (!$target->stripe_schedule_id) {
                // The schedule response may have been lost before it was saved.
                // Replaying the same idempotency keys discovers it before canceling.
                $subscription = $this->stripe->stripe('GET', 'subscriptions/'.$source->stripe_subscription_id);
                $customer = is_array($subscription['customer'] ?? null) ? ($subscription['customer']['id'] ?? '') : ($subscription['customer'] ?? '');
                $method = is_array($subscription['default_payment_method'] ?? null) ? ($subscription['default_payment_method']['id'] ?? '') : ($subscription['default_payment_method'] ?? '');
                if (!$method && str_starts_with($customer, 'cus_')) {
                    $customerData = $this->stripe->stripe('GET', 'customers/'.$customer);
                    $method = $customerData['invoice_settings']['default_payment_method'] ?? '';
                    if (is_array($method)) $method = $method['id'] ?? '';
                }
                abort_unless(str_starts_with($customer, 'cus_') && is_string($method) && str_starts_with($method, 'pm_'), 422);
                $created = $this->createSchedule($change, $target, $customer, $method);
                $target->update(['stripe_schedule_id' => $created['id']]);
            }
            $schedule = $this->stripe->stripe('GET', 'subscription_schedules/'.$target->stripe_schedule_id);
            $status = $schedule['status'] ?? '';
            if ($status === 'not_started') {
                $schedule = $this->stripe->stripe('POST', 'subscription_schedules/'.$target->stripe_schedule_id.'/cancel', ['invoice_now' => 'false', 'prorate' => 'false'], 'scheduled-founders-cancel-'.$change->id);
                abort_unless(($schedule['status'] ?? '') === 'canceled', 502);
                $target->update(['status' => 'canceled', 'cancel_requested' => true]);
            } elseif ($status === 'canceled') {
                $target->update(['status' => 'canceled', 'cancel_requested' => true]);
            } else {
                abort_unless(in_array($status, ['active', 'released', 'completed'], true), 422);
                // The start date crossed while cancellation was being processed.
                // Verify any paid invoice before stopping renewal, preserving any paid access.
                $founders = app(FoundersCircleService::class);
                $founders->reconcile($target);
                $target = $target->fresh();
                abort_unless($target->stripe_subscription_id, 502);
                $founders->cancel($target);
            }
            $change->update(['status' => 'canceled']);
        });
    }

    private function createSchedule(ScheduledMembershipChange $change, RecurringEnrollment $target, string $customer, string $method): array
    {
        $metadata = ['founders_enrollment_id' => (string) $target->id, 'user_id' => (string) $target->user_id];
        $price = $this->stripe->stripe('POST', 'prices', ['currency' => $target->currency, 'unit_amount' => $target->amount_minor,
            'recurring' => ['interval' => 'month'], 'product_data' => ['name' => 'Founders Circle']], 'scheduled-founders-price-'.$change->id);
        abort_unless(str_starts_with($price['id'] ?? '', 'price_'), 502);
        $schedule = $this->stripe->stripe('POST', 'subscription_schedules', [
            'customer' => $customer, 'start_date' => $change->starts_at->timestamp, 'end_behavior' => 'release',
            'default_settings' => ['default_payment_method' => $method], 'metadata' => $metadata,
            'phases' => [['items' => [['price' => $price['id'], 'quantity' => 1]], 'iterations' => 1, 'metadata' => $metadata]],
        ], 'scheduled-founders-schedule-'.$change->id);
        abort_unless(str_starts_with($schedule['id'] ?? '', 'sub_sched_'), 502);
        return $schedule;
    }
}
