<?php

namespace App\Services;

use App\Models\FoundersCircleSetting;
use App\Models\FoundersTrialChange;
use App\Models\RecurringEnrollment;
use App\Models\RecurringPayment;
use App\Models\RecurringTrialChange;
use App\Models\User;
use App\Support\RecurringBillingSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Replace a magazine trial's upcoming price while retaining its original end. */
class FoundersTrialChangeService
{
    public function __construct(private TrialBillingService $stripe) {}

    public function start(User $user, RecurringEnrollment $source, string $interval, int $consentedAmount): FoundersTrialChange
    {
        $change = DB::transaction(function () use ($user, $source, $interval, $consentedAmount) {
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $source = RecurringEnrollment::lockForUpdate()->findOrFail($source->id);
            abort_unless((int) $source->user_id === (int) $user->id, 403);
            $settings = FoundersCircleSetting::find(1);
            abort_unless($settings && $settings->is_active && in_array($interval, ['month', 'year'], true), 422, 'Founders Circle is unavailable.');
            $amount = $interval === 'month' ? $settings->monthly_amount_minor : $settings->annual_amount_minor;
            abort_unless($amount > 0 && $amount === $consentedAmount, 422, 'The Founders Circle price has changed. Please review it.');
            abort_unless($source->kind === 'magazine' && $source->interval === 'month'
                && in_array($source->delivery_type, ['digital', 'both'], true) && strtolower($source->currency) === 'usd'
                && $source->status === 'trialing' && !$source->cancel_requested && $source->starts_at
                && $source->trial_ends_at?->isFuture() && $source->stripe_schedule_id && $source->stripe_subscription_id
                && !RecurringPayment::where('recurring_enrollment_id', $source->id)->exists(), 422, 'Only an unpaid monthly trial can be changed.');
            abort_if(RecurringTrialChange::where('recurring_enrollment_id', $source->id)->where('status', 'pending')->exists(), 422, 'A plan change is already in progress.');
            abort_if(RecurringEnrollment::where('user_id', $user->id)->where('kind', 'founders')->blockingNewCheckout()->exists(), 422, 'A Founders Circle membership is already active or pending.');
            $existing = FoundersTrialChange::where('recurring_enrollment_id', $source->id)->where('status', 'pending')->first();
            if ($existing) {
                abort_unless($existing->interval === $interval && $existing->amount_minor === $amount, 422, 'A plan change is already in progress.');
                return $existing;
            }
            return FoundersTrialChange::create(['recurring_enrollment_id' => $source->id, 'interval' => $interval, 'amount_minor' => $amount]);
        });
        $this->process($change);
        abort_unless($change->fresh()->status === 'completed', 422, 'Your trial ended before the plan change could be completed.');
        return $change->fresh();
    }

    public function process(FoundersTrialChange $change): void
    {
        DB::transaction(function () use ($change) {
            $source = RecurringEnrollment::lockForUpdate()->findOrFail($change->recurring_enrollment_id);
            $change = FoundersTrialChange::lockForUpdate()->findOrFail($change->id);
            if ($change->status !== 'pending') return;
            abort_unless($source->kind === 'magazine' && $source->stripe_schedule_id && $source->stripe_subscription_id, 422);
            $price = $this->stripe->stripe('POST', 'prices', [
                'currency' => $source->currency, 'unit_amount' => $change->amount_minor,
                'recurring' => ['interval' => $change->interval], 'product_data' => ['name' => 'Founders Circle'],
            ], 'founders-trial-price-'.$change->id);
            $priceId = $price['id'] ?? '';
            abort_unless(str_starts_with($priceId, 'price_'), 502);
            $schedule = $this->stripe->stripe('GET', 'subscription_schedules/'.$source->stripe_schedule_id);
            $subscription = is_array($schedule['subscription'] ?? null) ? ($schedule['subscription']['id'] ?? '') : ($schedule['subscription'] ?? '');
            if (!$subscription) $subscription = is_array($schedule['released_subscription'] ?? null) ? ($schedule['released_subscription']['id'] ?? '') : ($schedule['released_subscription'] ?? '');
            abort_unless(($schedule['id'] ?? '') === $source->stripe_schedule_id && $subscription === $source->stripe_subscription_id, 422);
            $phase = $schedule['current_phase'] ?? [];
            $phases = $schedule['phases'] ?? [];
            $active = collect($phases)->first(fn ($p) => ($p['start_date'] ?? null) === ($phase['start_date'] ?? null));
            $currentPrice = $active['items'][0]['price'] ?? null;
            if (is_array($currentPrice)) $currentPrice = $currentPrice['id'] ?? null;
            if ($currentPrice !== $priceId) {
                if ($source->cancel_requested || $source->status !== 'trialing' || !$source->trial_ends_at?->isFuture()) {
                    $change->update(['status' => 'failed']);
                    return;
                }
                abort_unless(($schedule['status'] ?? '') === 'active' && ($phase['end_date'] ?? null) === $source->trial_ends_at->timestamp
                    && isset($phase['start_date']) && count($active['items'] ?? []) === 1, 422, 'This subscription schedule requires assistance to change.');
                foreach ($phases as $existingPhase) {
                    foreach (['discounts', 'coupon', 'add_invoice_items', 'default_tax_rates', 'transfer_data', 'invoice_settings', 'default_payment_method', 'application_fee_percent', 'billing_thresholds'] as $key) {
                        abort_if(!empty($existingPhase[$key]), 422, 'This subscription schedule requires assistance to change.');
                    }
                    abort_if(!empty($existingPhase['automatic_tax']['enabled']) || count($existingPhase['items'] ?? []) !== 1, 422, 'This subscription schedule requires assistance to change.');
                    $oldItem = $existingPhase['items'][0];
                    abort_if((int) ($oldItem['quantity'] ?? 1) !== 1 || !empty($oldItem['discounts']) || !empty($oldItem['tax_rates']) || !empty($oldItem['billing_thresholds']), 422, 'This subscription schedule requires assistance to change.');
                    abort_if(array_diff_assoc($existingPhase['metadata'] ?? [], ['magazine_enrollment_id' => (string) $source->id, 'user_id' => (string) $source->user_id]), 422, 'This subscription schedule requires assistance to change.');
                }
                $metadata = ['magazine_enrollment_id' => '', 'founders_enrollment_id' => (string) $source->id, 'user_id' => (string) $source->user_id];
                $start = CarbonImmutable::instance($source->starts_at)->utc();
                $renewal = RecurringBillingSchedule::forStart($start, $change->interval)['first_renewal'];
                $item = [['price' => $priceId, 'quantity' => 1]];
                $updatedPhases = [
                    ['start_date' => $phase['start_date'], 'end_date' => $source->trial_ends_at->timestamp, 'trial_end' => $source->trial_ends_at->timestamp, 'items' => $item, 'metadata' => $metadata],
                    ['items' => $item, 'end_date' => $renewal->timestamp, 'billing_cycle_anchor' => 'phase_start', 'proration_behavior' => 'none', 'metadata' => $metadata],
                ];
                if ($change->interval === 'month' && $start->day !== $renewal->day) {
                    $next = $start->addMonthsNoOverflow(2);
                    $days = (int) (($next->timestamp - $renewal->timestamp) / 86400);
                    $bridge = $this->stripe->stripe('POST', 'prices', [
                        'currency' => $source->currency, 'unit_amount' => $change->amount_minor,
                        'recurring' => ['interval' => 'day', 'interval_count' => $days], 'product_data' => ['name' => 'Founders Circle - monthly renewal'],
                    ], 'founders-trial-bridge-'.$change->id);
                    abort_unless(str_starts_with($bridge['id'] ?? '', 'price_'), 502);
                    $updatedPhases[] = ['items' => [['price' => $bridge['id'], 'quantity' => 1]], 'end_date' => $next->timestamp,
                        'billing_cycle_anchor' => 'phase_start', 'proration_behavior' => 'none', 'metadata' => $metadata];
                }
                $updatedPhases[] = ['items' => $item, 'iterations' => 1, 'billing_cycle_anchor' => 'phase_start', 'proration_behavior' => 'none', 'metadata' => $metadata];
                $updated = $this->stripe->stripe('POST', 'subscription_schedules/'.$source->stripe_schedule_id,
                    ['end_behavior' => 'release', 'proration_behavior' => 'none', 'phases' => $updatedPhases], 'founders-trial-schedule-'.$change->id);
                abort_unless(($updated['id'] ?? '') === $source->stripe_schedule_id, 502);
            }
            $source->update(['kind' => 'founders', 'plan_id' => null, 'interval' => $change->interval, 'delivery_type' => null,
                'delivery_address' => null, 'amount_minor' => $change->amount_minor]);
            $change->update(['status' => 'completed']);
        });
    }
}
