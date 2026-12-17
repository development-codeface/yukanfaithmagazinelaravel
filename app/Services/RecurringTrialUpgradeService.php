<?php

namespace App\Services;

use App\Models\Plan;
use App\Models\RecurringEnrollment;
use App\Models\RecurringTrialChange;
use App\Models\User;
use App\Support\RecurringBillingSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Changes an existing magazine schedule while its original free trial is active. */
class RecurringTrialUpgradeService
{
    public function __construct(private TrialBillingService $stripe) {}

    public function start(User $user, RecurringEnrollment $enrollment, Plan $plan, string $type, int $consentedAmount, array $address): void
    {
        $prices = $plan->prices();
        $amount = isset($prices[$type]) ? (int) round((float) $prices[$type] * 100) : 0;
        $interval = match (true) {
            $plan->duration_type === 'months' && (int) $plan->duration === 1 => 'month',
            $plan->duration_type === 'years' && (int) $plan->duration === 1 => 'year',
            default => null,
        };
        abort_unless((int) $plan->status === 1 && !$plan->isTrial() && $interval && in_array($type, ['digital', 'both'], true) && $amount > 0, 422, 'This plan is unavailable.');
        abort_unless($amount === $consentedAmount, 422, 'The plan price has changed. Please review it before continuing.');
        abort_if($type === 'both' && !$address, 422, 'A delivery address is required.');

        $change = DB::transaction(function () use ($user, $enrollment, $plan, $type, $address, $amount, $interval) {
            $locked = RecurringEnrollment::lockForUpdate()->findOrFail($enrollment->id);
            abort_unless((int) $locked->user_id === (int) $user->id, 403);
            abort_unless($locked->kind === 'magazine' && $locked->status === 'trialing' && !$locked->cancel_requested
                && $locked->stripe_schedule_id && $locked->stripe_subscription_id && $locked->starts_at && $locked->trial_ends_at?->isFuture(), 422, 'This trial cannot be changed.');
            $eligibleDigitalChange = $locked->delivery_type === 'digital'
                && ($interval === 'year' || ($interval === 'month' && $type === 'both' && $amount > $locked->amount_minor));
            $eligiblePrintAnnual = $locked->delivery_type === 'both' && $type === 'both' && $interval === 'year';
            abort_unless($locked->interval === 'month' && ($eligibleDigitalChange || $eligiblePrintAnnual), 422, 'Choose an eligible upgrade.');
            abort_if(\App\Models\RecurringPayment::where('recurring_enrollment_id', $locked->id)->where('amount_minor', '>', 0)->exists(), 422, 'This subscription has already been charged.');
            abort_if(\Illuminate\Support\Facades\Schema::hasTable('founders_trial_changes')
                && \App\Models\FoundersTrialChange::where('recurring_enrollment_id', $locked->id)->where('status', 'pending')->exists(),
                422, 'A Founders Circle plan change is already in progress.');
            $pending = RecurringTrialChange::where('recurring_enrollment_id', $locked->id)->where('status', 'pending')->first();
            if ($pending) {
                abort_unless((int) $pending->plan_id === (int) $plan->id && $pending->interval === $interval && $pending->delivery_type === $type
                    && $pending->amount_minor === $amount && $pending->delivery_address === ($address ?: null), 422, 'Your previous plan change is still being processed.');
                return $pending;
            }
            return RecurringTrialChange::create(['recurring_enrollment_id' => $locked->id, 'plan_id' => $plan->id, 'plan_name' => $plan->name, 'interval' => $interval,
                'delivery_type' => $type, 'delivery_address' => $address ?: null, 'amount_minor' => $amount]);
        });

        $this->process($change);
        abort_unless($change->fresh()->status === 'completed', 422, 'The trial ended before your plan change could be completed.');
    }

    /** Can be retried after a timeout; operation-specific keys prevent duplicate Stripe mutations. */
    public function process(RecurringTrialChange $change): void
    {
        DB::transaction(function () use ($change) {
            $enrollment = RecurringEnrollment::lockForUpdate()->findOrFail($change->recurring_enrollment_id);
            $change = RecurringTrialChange::lockForUpdate()->findOrFail($change->id);
            if ($change->status !== 'pending') return;
            abort_unless($enrollment->kind === 'magazine' && $enrollment->stripe_schedule_id && $enrollment->stripe_subscription_id, 422);
            $metadata = ['magazine_enrollment_id' => (string) $enrollment->id, 'user_id' => (string) $enrollment->user_id];
            $name = $change->plan_name.' - '.($change->delivery_type === 'both' ? 'Print + Digital' : 'Digital');
            $price = $this->stripe->stripe('POST', 'prices', [
                'currency' => $enrollment->currency, 'unit_amount' => $change->amount_minor,
                'recurring' => ['interval' => $change->interval], 'product_data' => ['name' => $name],
            ], 'trial-change-price-'.$change->id);
            $priceId = $price['id'] ?? '';
            abort_unless(str_starts_with($priceId, 'price_'), 502);
            $schedule = $this->stripe->stripe('GET', 'subscription_schedules/'.$enrollment->stripe_schedule_id);
            $subscription = is_array($schedule['subscription'] ?? null) ? ($schedule['subscription']['id'] ?? '') : ($schedule['subscription'] ?? '');
            abort_unless(($schedule['id'] ?? '') === $enrollment->stripe_schedule_id && $subscription === $enrollment->stripe_subscription_id, 422);
            $phase = $schedule['current_phase'] ?? [];
            $phases = $schedule['phases'] ?? [];
            $activePhase = collect($phases)->first(fn ($item) => ($item['start_date'] ?? null) === ($phase['start_date'] ?? null));
            $currentPrice = $activePhase['items'][0]['price'] ?? null;
            if (is_array($currentPrice)) $currentPrice = $currentPrice['id'] ?? null;

            // A previous request may have succeeded at Stripe before its response was lost.
            if ($currentPrice !== $priceId) {
                if ($enrollment->cancel_requested || $enrollment->status !== 'trialing' || !$enrollment->trial_ends_at?->isFuture()) {
                    $change->update(['status' => 'failed']);
                    return;
                }
                abort_unless(($schedule['status'] ?? '') === 'active' && ($phase['end_date'] ?? null) === $enrollment->trial_ends_at->timestamp
                    && isset($phase['start_date']) && count($activePhase['items'] ?? []) === 1, 422, 'This subscription schedule cannot be changed automatically.');
                // Do not overwrite discounts, tax rules, or other settings that
                // may have been added manually in Stripe after checkout.
                foreach ($phases as $existingPhase) {
                    foreach (['discounts', 'coupon', 'add_invoice_items', 'default_tax_rates', 'transfer_data', 'invoice_settings', 'default_payment_method', 'application_fee_percent', 'billing_thresholds'] as $key) {
                        abort_if(!empty($existingPhase[$key]), 422, 'This subscription schedule requires assistance to change.');
                    }
                    abort_if(!empty($existingPhase['automatic_tax']['enabled']) || count($existingPhase['items'] ?? []) !== 1, 422, 'This subscription schedule requires assistance to change.');
                    $existingItem = $existingPhase['items'][0];
                    abort_if((int) ($existingItem['quantity'] ?? 1) !== 1 || !empty($existingItem['discounts']) || !empty($existingItem['tax_rates']) || !empty($existingItem['billing_thresholds']), 422, 'This subscription schedule requires assistance to change.');
                    $phaseMetadata = $existingPhase['metadata'] ?? [];
                    abort_if(array_diff_assoc($phaseMetadata, $metadata), 422, 'This subscription schedule requires assistance to change.');
                }
                $start = CarbonImmutable::instance($enrollment->starts_at)->utc();
                $firstRenewal = RecurringBillingSchedule::forStart($start, $change->interval)['first_renewal'];
                $item = [['price' => $priceId, 'quantity' => 1]];
                $updatedPhases = [
                    ['start_date' => $phase['start_date'], 'end_date' => $enrollment->trial_ends_at->timestamp,
                        'trial_end' => $enrollment->trial_ends_at->timestamp, 'items' => $item, 'metadata' => $metadata],
                    ['items' => $item, 'end_date' => $firstRenewal->timestamp, 'billing_cycle_anchor' => 'phase_start', 'proration_behavior' => 'none', 'metadata' => $metadata],
                ];
                if ($change->interval === 'month' && $start->day !== $firstRenewal->day) {
                    $next = $start->addMonthsNoOverflow(2);
                    $days = (int) (($next->timestamp - $firstRenewal->timestamp) / 86400);
                    $bridge = $this->stripe->stripe('POST', 'prices', [
                        'currency' => $enrollment->currency, 'unit_amount' => $change->amount_minor,
                        'recurring' => ['interval' => 'day', 'interval_count' => $days], 'product_data' => ['name' => $name.' - monthly renewal'],
                    ], 'trial-change-bridge-'.$change->id);
                    abort_unless(str_starts_with($bridge['id'] ?? '', 'price_'), 502);
                    $updatedPhases[] = ['items' => [['price' => $bridge['id'], 'quantity' => 1]], 'end_date' => $next->timestamp,
                        'billing_cycle_anchor' => 'phase_start', 'proration_behavior' => 'none', 'metadata' => $metadata];
                }
                $updatedPhases[] = ['items' => $item, 'iterations' => 1, 'billing_cycle_anchor' => 'phase_start', 'proration_behavior' => 'none', 'metadata' => $metadata];
                $updated = $this->stripe->stripe('POST', 'subscription_schedules/'.$enrollment->stripe_schedule_id,
                    ['end_behavior' => 'release', 'proration_behavior' => 'none', 'phases' => $updatedPhases], 'trial-change-schedule-'.$change->id);
                abort_unless(($updated['id'] ?? '') === $enrollment->stripe_schedule_id, 502);
            }
            $enrollment->update(['plan_id' => $change->plan_id, 'interval' => $change->interval, 'delivery_type' => $change->delivery_type,
                'delivery_address' => $change->delivery_address, 'amount_minor' => $change->amount_minor]);
            $change->update(['status' => 'completed']);
        });
    }
}
