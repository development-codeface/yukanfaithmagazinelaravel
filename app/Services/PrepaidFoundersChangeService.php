<?php

namespace App\Services;

use App\Models\FoundersCircleSetting;
use App\Models\PrepaidFoundersChange;
use App\Models\RecurringEnrollment;
use App\Models\RecurringPayment;
use App\Models\ScheduledMembershipChange;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Full annual payment now, Founders access after the paid monthly period. */
class PrepaidFoundersChangeService
{
    public function __construct(private TrialBillingService $stripe) {}

    public function start(User $user, RecurringEnrollment $source, int $consentedAmount): PrepaidFoundersChange
    {
        return DB::transaction(function () use ($user, $source, $consentedAmount) {
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $source = RecurringEnrollment::lockForUpdate()->findOrFail($source->id);
            abort_unless((int) $source->user_id === (int) $user->id, 403);
            $settings = FoundersCircleSetting::find(1);
            abort_unless($settings && $settings->is_active && $settings->annual_amount_minor > 0
                && $settings->annual_amount_minor === $consentedAmount, 422, 'The Founders Circle price has changed. Please review it.');
            abort_unless($source->kind === 'magazine' && $source->interval === 'month'
                && strtolower($source->currency) === 'usd'
                && in_array($source->delivery_type, ['digital', 'both'], true)
                && in_array($source->status, ['active', 'past_due', 'canceled'], true)
                && $source->stripe_subscription_id && $source->period_ends_at?->gt(now()->addMinutes(35))
                && RecurringPayment::where('recurring_enrollment_id', $source->id)->exists(), 422, 'A paid monthly subscription is required.');
            abort_if(ScheduledMembershipChange::where('source_enrollment_id', $source->id)->whereIn('status', ['pending', 'scheduled', 'canceling'])->exists(), 422, 'A plan change is already in progress.');
            abort_if(\Illuminate\Support\Facades\Schema::hasTable('prepaid_magazine_changes') && \App\Models\PrepaidMagazineChange::where('source_enrollment_id', $source->id)->whereIn('status', ['pending', 'paid', 'scheduled'])->exists(), 422, 'A plan change is already in progress.');
            $existing = PrepaidFoundersChange::where('source_enrollment_id', $source->id)->first();
            abort_if(RecurringEnrollment::where('user_id', $user->id)->where('kind', 'founders')
                ->blockingNewCheckout()->exists(), 422, 'A Founders Circle membership is already active or pending.');
            if ($existing) {
                if ($existing->status === 'canceled' && !$existing->target_enrollment_id && !$existing->payment_intent_id) {
                    $start = CarbonImmutable::instance($source->period_ends_at);
                    $existing->update(['status' => 'pending', 'amount_minor' => $consentedAmount, 'currency' => $source->currency,
                        'starts_at' => $start, 'ends_at' => $start->addYearNoOverflow(), 'customer_id' => null]);
                    return $existing;
                }
                abort_unless($existing->status === 'pending' && $existing->amount_minor === $consentedAmount
                    && $existing->starts_at->equalTo($source->period_ends_at), 422, 'A plan change is already in progress.');
                return $existing;
            }
            $start = CarbonImmutable::instance($source->period_ends_at);
            return PrepaidFoundersChange::create([
                'user_id' => $user->id, 'source_enrollment_id' => $source->id,
                'amount_minor' => $consentedAmount, 'currency' => $source->currency,
                'starts_at' => $start, 'ends_at' => $start->addYearNoOverflow(),
            ]);
        });
    }

    public function checkout(PrepaidFoundersChange $change): array
    {
        return DB::transaction(function () use ($change) {
        $source = RecurringEnrollment::lockForUpdate()->findOrFail($change->source_enrollment_id);
        $change = PrepaidFoundersChange::lockForUpdate()->findOrFail($change->id);
        abort_unless($change->status === 'pending', 422, 'This plan change is already being processed.');
        if ($change->checkout_session_id) {
            $existing = $this->stripe->stripe('GET', 'checkout/sessions/'.$change->checkout_session_id);
            if (($existing['status'] ?? '') === 'open') return $existing;
            if (($existing['status'] ?? '') === 'complete') {
                abort(422, 'Your payment is already complete and is being processed. Refresh your account.');
            }
            abort_unless(($existing['status'] ?? '') === 'expired', 422, 'Unable to reopen checkout.');
            $change->update(['checkout_session_id' => null, 'checkout_attempt' => $change->checkout_attempt + 1]);
        }
        abort_unless($source->period_ends_at?->equalTo($change->starts_at) && $change->starts_at->gt(now()->addMinutes(35)), 422, 'The current subscription has changed or is ending soon.');
        $subscription = $this->stripe->stripe('GET', 'subscriptions/'.$source->stripe_subscription_id);
        $customer = is_array($subscription['customer'] ?? null) ? ($subscription['customer']['id'] ?? '') : ($subscription['customer'] ?? '');
        abort_unless(str_starts_with($customer, 'cus_'), 422, 'Unable to find your payment account.');
        $metadata = ['purchase_type' => 'prepaid_founders_change', 'change_id' => (string) $change->id,
            'user_id' => (string) $change->user_id, 'source_enrollment_id' => (string) $source->id];
        $session = $this->stripe->stripe('POST', 'checkout/sessions', [
            'mode' => 'payment', 'customer' => $customer, 'payment_method_types' => ['card'],
            'expires_at' => min(now()->addHours(23)->timestamp, $change->starts_at->timestamp - 300),
            'success_url' => route('user.founders.prepaid.success').'?session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => route('user.subscriptions').'#memberships', 'metadata' => $metadata,
            'invoice_creation' => ['enabled' => 'true'],
            'payment_intent_data' => ['setup_future_usage' => 'off_session', 'metadata' => $metadata],
            'line_items' => [['quantity' => 1, 'price_data' => ['currency' => $change->currency,
                'unit_amount' => $change->amount_minor, 'product_data' => ['name' => 'Founders Circle - first year']]]],
        ], 'founders-prepay-checkout-'.$change->id.'-'.$change->checkout_attempt);
        abort_unless(str_starts_with($session['id'] ?? '', 'cs_') && !empty($session['url']), 502);
        $change->update(['checkout_session_id' => $session['id'], 'customer_id' => $customer]);
        return $session;
        });
    }

    /** Close an abandoned checkout without ever canceling a completed payment. */
    public function cancelPending(User $user, PrepaidFoundersChange $change): void
    {
        DB::transaction(function () use ($user, $change) {
            RecurringEnrollment::lockForUpdate()->findOrFail($change->source_enrollment_id);
            $change = PrepaidFoundersChange::lockForUpdate()->findOrFail($change->id);
            abort_unless((int) $change->user_id === (int) $user->id, 403);
            if ($change->status === 'canceled') return;
            abort_unless($change->status === 'pending', 422, 'The payment has already been received.');
            if ($change->checkout_session_id) {
                $session = $this->stripe->stripe('GET', 'checkout/sessions/'.$change->checkout_session_id);
                abort_if(($session['status'] ?? '') === 'complete', 422, 'Payment is complete and is being processed. Refresh your account.');
                if (($session['status'] ?? '') === 'open') {
                    $session = $this->stripe->stripe('POST', 'checkout/sessions/'.$change->checkout_session_id.'/expire', [],
                        'founders-prepay-expire-'.$change->id.'-'.$change->checkout_attempt);
                }
                abort_unless(($session['status'] ?? '') === 'expired', 422, 'Unable to close checkout. Please try again.');
            }
            $change->update(['status' => 'canceled', 'checkout_session_id' => null,
                'checkout_attempt' => $change->checkout_attempt + 1]);
        });
    }

    public function confirm(array $session): PrepaidFoundersChange
    {
        $id = $session['metadata']['change_id'] ?? null;
        $change = PrepaidFoundersChange::findOrFail($id);
        abort_unless(($session['mode'] ?? '') === 'payment' && ($session['status'] ?? '') === 'complete'
            && ($session['payment_status'] ?? '') === 'paid' && ($session['id'] ?? '') === $change->checkout_session_id
            && ($session['metadata']['purchase_type'] ?? '') === 'prepaid_founders_change'
            && (int) ($session['metadata']['user_id'] ?? 0) === (int) $change->user_id
            && (int) ($session['metadata']['source_enrollment_id'] ?? 0) === (int) $change->source_enrollment_id
            && (int) ($session['amount_total'] ?? -1) === $change->amount_minor
            && strtolower($session['currency'] ?? '') === $change->currency, 422, 'Payment does not match this plan change.');
        $intentId = is_array($session['payment_intent'] ?? null) ? ($session['payment_intent']['id'] ?? '') : ($session['payment_intent'] ?? '');
        $invoiceId = is_array($session['invoice'] ?? null) ? ($session['invoice']['id'] ?? '') : ($session['invoice'] ?? '');
        abort_unless(str_starts_with($intentId, 'pi_') && str_starts_with($invoiceId, 'in_'), 422, 'Payment receipt is not ready.');
        $intent = $this->stripe->stripe('GET', 'payment_intents/'.$intentId);
        $method = is_array($intent['payment_method'] ?? null) ? ($intent['payment_method']['id'] ?? '') : ($intent['payment_method'] ?? '');
        $customer = is_array($intent['customer'] ?? null) ? ($intent['customer']['id'] ?? '') : ($intent['customer'] ?? '');
        abort_unless(($intent['status'] ?? '') === 'succeeded' && (int) ($intent['amount_received'] ?? -1) === $change->amount_minor
            && strtolower($intent['currency'] ?? '') === $change->currency && $customer === $change->customer_id
            && str_starts_with($method, 'pm_'), 422, 'Payment is incomplete.');
        DB::transaction(function () use ($change, $intentId, $invoiceId, $method) {
            $locked = PrepaidFoundersChange::lockForUpdate()->findOrFail($change->id);
            if ($locked->status !== 'pending') return;
            $target = RecurringEnrollment::create([
                'user_id' => $locked->user_id, 'kind' => 'founders', 'interval' => 'year',
                'amount_minor' => $locked->amount_minor, 'currency' => $locked->currency,
                'status' => 'prepaid', 'starts_at' => $locked->starts_at, 'period_ends_at' => $locked->ends_at,
            ]);
            RecurringPayment::create(['recurring_enrollment_id' => $target->id, 'stripe_invoice_id' => $invoiceId,
                'amount_minor' => $locked->amount_minor, 'currency' => $locked->currency, 'paid_at' => now()]);
            $locked->update(['status' => 'paid', 'target_enrollment_id' => $target->id, 'payment_intent_id' => $intentId,
                'invoice_id' => $invoiceId, 'payment_method_id' => $method]);
        });
        $this->process($change->fresh());
        return $change->fresh();
    }

    /** Retry paid transitions with the same Stripe idempotency keys after interruption. */
    public function process(PrepaidFoundersChange $change): void
    {
        DB::transaction(function () use ($change) {
        $source = RecurringEnrollment::lockForUpdate()->findOrFail($change->source_enrollment_id);
        $change = PrepaidFoundersChange::lockForUpdate()->findOrFail($change->id);
        if ($change->status === 'scheduled') return;
        abort_unless($change->status === 'paid' && $change->target_enrollment_id, 422);
        $target = RecurringEnrollment::lockForUpdate()->findOrFail($change->target_enrollment_id);
        abort_unless($source->period_ends_at?->equalTo($change->starts_at) && $change->ends_at->isFuture(), 409, 'The source subscription changed. Please contact support about your payment.');
        // A customer may cancel the future renewal while recovery is pending.
        // Their paid year remains valid, and the old monthly renewal must stop.
        if ($target->cancel_requested) {
            app(MagazineRecurringService::class)->cancel($source);
            $change->update(['status' => 'scheduled']);
            return;
        }
        $metadata = ['founders_enrollment_id' => (string) $target->id, 'user_id' => (string) $target->user_id];
        $price = $this->stripe->stripe('POST', 'prices', [
            'currency' => $change->currency, 'unit_amount' => $change->amount_minor,
            'recurring' => ['interval' => 'year'], 'product_data' => ['name' => 'Founders Circle - annual renewal'],
        ], 'founders-prepay-price-'.$change->id);
        abort_unless(str_starts_with($price['id'] ?? '', 'price_'), 502);
        $schedule = $this->stripe->stripe('POST', 'subscription_schedules', [
            'customer' => $change->customer_id, 'start_date' => $change->ends_at->timestamp, 'end_behavior' => 'release',
            'default_settings' => ['default_payment_method' => $change->payment_method_id], 'metadata' => $metadata,
            'phases' => [['items' => [['price' => $price['id'], 'quantity' => 1]], 'iterations' => 1, 'metadata' => $metadata]],
        ], 'founders-prepay-schedule-'.$change->id);
        abort_unless(str_starts_with($schedule['id'] ?? '', 'sub_sched_') && ($schedule['status'] ?? '') === 'not_started', 502);
        $target->update(['stripe_schedule_id' => $schedule['id']]);
        app(MagazineRecurringService::class)->cancel($source);
        $change->update(['status' => 'scheduled']);
        });
    }
}
