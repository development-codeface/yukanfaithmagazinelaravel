<?php

namespace App\Services;

use App\Models\FoundersCircleSetting;
use App\Models\PaidTrialUpgrade;
use App\Models\Plan;
use App\Models\RecurringEnrollment;
use App\Models\RecurringPayment;
use App\Models\User;
use App\Support\RecurringBillingSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/** One full payment during a trial, with the first renewal anchored to the trial start. */
class PaidTrialUpgradeService
{
    public function __construct(private TrialBillingService $stripe) {}

    public function start(User $user, RecurringEnrollment $source, string $kind, string $interval, int $amount, ?Plan $plan = null, ?string $type = null, array $address = []): PaidTrialUpgrade
    {
        return DB::transaction(function () use ($user, $source, $kind, $interval, $amount, $plan, $type, $address) {
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $source = RecurringEnrollment::lockForUpdate()->findOrFail($source->id);
            abort_unless((int) $source->user_id === (int) $user->id, 403);
            abort_unless(in_array($source->kind, ['magazine', 'founders'], true) && $source->status === 'trialing' && !$source->cancel_requested
                && $source->starts_at && $source->trial_ends_at?->gt(now()->addMinutes(95))
                && $source->stripe_schedule_id && $source->stripe_subscription_id && strtolower($source->currency) === 'usd'
                && !RecurringPayment::where('recurring_enrollment_id', $source->id)->where('amount_minor', '>', 0)->exists(), 422,
                'This trial cannot be upgraded now. Please contact support if it is close to ending.');
            abort_unless(in_array($kind, ['magazine', 'founders'], true) && in_array($interval, ['month', 'year'], true), 422);
            if ($kind === 'founders') {
                $setting = FoundersCircleSetting::find(1);
                $price = $interval === 'month' ? $setting?->monthly_amount_minor : $setting?->annual_amount_minor;
                abort_unless($setting?->is_active && $price > 0 && (int) $price === $amount, 422, 'This Founders Circle price or upgrade is unavailable.');
                $plan = null; $type = null; $address = [];
            } else {
                $price = $plan?->prices()[$type] ?? null;
                $targetInterval = match (true) {
                    $plan?->duration_type === 'months' && (int) $plan?->duration === 1 => 'month',
                    $plan?->duration_type === 'years' && (int) $plan?->duration === 1 => 'year',
                    $plan?->duration_type === 'months' && (int) $plan?->duration === 12 => 'year',
                    default => null,
                };
                abort_unless($plan && $plan->status && !$plan->isTrial() && in_array($type, ['digital', 'both'], true)
                    && $targetInterval === $interval && $price !== null && (int) round((float) $price * 100) === $amount && $amount > 0, 422, 'This plan or price is unavailable.');
                abort_unless($type !== 'both' || $address, 422, 'Provide a print delivery address.');
            }
            $samePlan = $source->kind === $kind && ($kind === 'founders' || $source->delivery_type === $type);
            $eligible = !($samePlan && $source->interval === $interval)
                && ($source->interval === 'month'
                    || ($source->interval === 'year' && $interval === 'year' && $amount > $source->amount_minor
                        && \App\Support\SubscriptionUpgradeRules::allowsAnnualTarget($source, $kind, $type)));
            abort_unless($eligible, 422, 'Choose a different eligible plan. Annual plans can only change to a higher-priced annual plan.');
            abort_if(\App\Models\RecurringTrialChange::where('recurring_enrollment_id', $source->id)->where('status', 'pending')->exists()
                || \App\Models\FoundersTrialChange::where('recurring_enrollment_id', $source->id)->where('status', 'pending')->exists(), 422, 'Another plan change is in progress.');
            $existing = PaidTrialUpgrade::where('source_enrollment_id', $source->id)->whereIn('status', ['guarding', 'pending', 'paid'])->first();
            if ($existing) {
                abort_unless($existing->kind === $kind && $existing->interval === $interval && $existing->amount_minor === $amount
                    && (int) $existing->plan_id === (int) $plan?->id && $existing->delivery_type === $type
                    && ($existing->delivery_address ?: []) === $address, 422, 'Another plan change is in progress.');
                return $existing;
            }
            $schedule = $this->stripe->stripe('GET', 'subscription_schedules/'.$source->stripe_schedule_id);
            $subscription = $this->stripe->stripe('GET', 'subscriptions/'.$source->stripe_subscription_id);
            $customer = is_array($subscription['customer'] ?? null) ? ($subscription['customer']['id'] ?? '') : ($subscription['customer'] ?? '');
            $linked = is_array($schedule['subscription'] ?? null) ? ($schedule['subscription']['id'] ?? '') : ($schedule['subscription'] ?? '');
            abort_unless(($schedule['id'] ?? '') === $source->stripe_schedule_id && ($schedule['status'] ?? '') === 'active'
                && $linked === $source->stripe_subscription_id && ($subscription['status'] ?? '') === 'trialing'
                && str_starts_with($customer, 'cus_') && ($schedule['current_phase']['end_date'] ?? null) === $source->trial_ends_at->timestamp, 422, 'The trial schedule has changed.');
            $phases = $this->snapshotPhases($schedule, $source);
            $dates = RecurringBillingSchedule::forStart(CarbonImmutable::instance($source->starts_at), $interval);
            return PaidTrialUpgrade::create(['stripe_idempotency_token' => (string) Str::uuid(), 'user_id' => $user->id, 'source_enrollment_id' => $source->id, 'plan_id' => $plan?->id,
                'kind' => $kind, 'interval' => $interval, 'delivery_type' => $type, 'delivery_address' => $address ?: null,
                'amount_minor' => $amount, 'currency' => strtolower($source->currency), 'starts_at' => $source->starts_at,
                'ends_at' => $dates['first_renewal'], 'trial_ends_at' => $source->trial_ends_at, 'original_phases' => $phases, 'customer_id' => $customer]);
        });
    }

    private function idempotencyKey(PaidTrialUpgrade $change, string $operation, ?string $scheduleId = null): string
    {
        if ($change->stripe_idempotency_token) {
            return 'paid-trial-'.$operation.'-'.$change->stripe_idempotency_token;
        }

        // Preserve legacy payment keys when the remote response may have been lost.
        return 'paid-trial-'.$operation.'-'.$change->id.($operation === 'guard' ? '-'.$scheduleId : '');
    }
    private function snapshotPhases(array $schedule, RecurringEnrollment $source): array
    {
        $currentStart = $schedule['current_phase']['start_date'] ?? null;
        $result = [];
        foreach ($schedule['phases'] ?? [] as $phase) {
            if (isset($phase['end_date']) && $phase['end_date'] <= $currentStart) continue;
            foreach (['discounts', 'coupon', 'add_invoice_items', 'default_tax_rates', 'transfer_data', 'invoice_settings', 'default_payment_method', 'application_fee_percent', 'billing_thresholds'] as $key)
                abort_if(!empty($phase[$key]), 422, 'This subscription needs assistance to change.');
            abort_if(!empty($phase['automatic_tax']['enabled']) || count($phase['items'] ?? []) !== 1, 422, 'This subscription needs assistance to change.');
            $item = $phase['items'][0];
            abort_if((int) ($item['quantity'] ?? 1) !== 1 || !empty($item['discounts']) || !empty($item['tax_rates']), 422, 'This subscription needs assistance to change.');
            $price = is_array($item['price'] ?? null) ? ($item['price']['id'] ?? '') : ($item['price'] ?? '');
            abort_unless(str_starts_with($price, 'price_'), 422);
            $entry = array_intersect_key($phase, array_flip(['start_date', 'end_date', 'trial_end', 'metadata', 'billing_cycle_anchor', 'proration_behavior']));
            if (!isset($entry['end_date']) && isset($phase['iterations'])) $entry['iterations'] = $phase['iterations'];
            $entry['items'] = [['price' => $price, 'quantity' => 1]];
            $result[] = $entry;
        }
        abort_unless(count($result) > 0 && ($result[0]['start_date'] ?? null) === $currentStart
            && ($result[0]['end_date'] ?? null) === $source->trial_ends_at->timestamp, 422);
        return $result;
    }

    /** Shorten the old schedule so it cannot bill while payment is in flight. */
    public function checkout(PaidTrialUpgrade $change): array
    {
        return DB::transaction(function () use ($change) {
            $source = RecurringEnrollment::lockForUpdate()->findOrFail($change->source_enrollment_id);
            $change = PaidTrialUpgrade::lockForUpdate()->findOrFail($change->id);
            abort_unless(in_array($change->status, ['guarding', 'pending'], true) && !$source->cancel_requested
                && $source->status === 'trialing', 422, 'This trial cannot be changed.');
            if ($change->checkout_session_id) {
                $session = $this->stripe->stripe('GET', 'checkout/sessions/'.$change->checkout_session_id);
                if (($session['status'] ?? '') === 'open') return $session;
                abort(422, 'This checkout has ended or payment is being processed. Refresh your account.');
            }
            $expiresAt = min($change->created_at->copy()->addHours(23)->timestamp, $change->trial_ends_at->timestamp - 3600);
            abort_unless($expiresAt > now()->addMinutes(30)->timestamp, 409, 'This checkout needs reconciliation before the trial ends. Please contact support.');
            $first = $change->original_phases[0];
            $guard = $this->stripe->stripe('POST', 'subscription_schedules/'.$source->stripe_schedule_id,
                ['end_behavior' => 'cancel', 'proration_behavior' => 'none', 'phases' => [$first]], $this->idempotencyKey($change, 'guard', $source->stripe_schedule_id));
            abort_unless(($guard['id'] ?? '') === $source->stripe_schedule_id && ($guard['status'] ?? '') === 'active'
                && ($guard['end_behavior'] ?? '') === 'cancel', 502, 'The original trial could not be secured for checkout.');
            $meta = ['purchase_type' => 'paid_trial_upgrade', 'change_id' => (string) $change->id,
                'user_id' => (string) $change->user_id, 'source_enrollment_id' => (string) $source->id];
            $session = $this->stripe->stripe('POST', 'checkout/sessions', [
                'mode' => 'payment', 'customer' => $change->customer_id, 'payment_method_types' => ['card'],
                'expires_at' => $expiresAt,
                'success_url' => route('user.paid-trial.success').'?session_id={CHECKOUT_SESSION_ID}',
                'cancel_url' => route('user.paid-trial.cancel'), 'metadata' => $meta, 'invoice_creation' => ['enabled' => 'true'],
                'payment_intent_data' => ['setup_future_usage' => 'off_session', 'metadata' => $meta],
                'line_items' => [['quantity' => 1, 'price_data' => ['currency' => $change->currency, 'unit_amount' => $change->amount_minor,
                    'product_data' => ['name' => $change->kind === 'founders' ? 'Founders Circle' : 'Magazine subscription upgrade']]]],
            ], $this->idempotencyKey($change, 'checkout'));
            abort_unless(str_starts_with($session['id'] ?? '', 'cs_') && !empty($session['url']), 502);
            $change->update(['checkout_session_id' => $session['id'], 'status' => 'pending']);
            return $session;
        });
    }

    /** Restore original billing only after Stripe confirms no checkout payment occurred. */
    public function abandon(User $user, PaidTrialUpgrade $change): void
    {
        DB::transaction(function () use ($user, $change) {
            $source = RecurringEnrollment::lockForUpdate()->findOrFail($change->source_enrollment_id);
            $change = PaidTrialUpgrade::lockForUpdate()->findOrFail($change->id);
            abort_unless((int) $change->user_id === (int) $user->id, 403);
            if ($change->status === 'canceled') return;
            abort_unless(in_array($change->status, ['guarding', 'pending'], true), 422, 'Payment is already being processed.');
            if (!$change->checkout_session_id) {
                // The remote request may have succeeded before its response was lost.
                // Replay the same idempotency key before restoring the old billing.
                $this->checkout($change);
                $change->refresh();
            }
            if ($change->checkout_session_id) {
                $session = $this->stripe->stripe('GET', 'checkout/sessions/'.$change->checkout_session_id);
                abort_if(($session['status'] ?? '') === 'complete', 422, 'Payment has completed and is being processed.');
                if (($session['status'] ?? '') === 'open') $session = $this->stripe->stripe('POST', 'checkout/sessions/'.$change->checkout_session_id.'/expire', [], $this->idempotencyKey($change, 'expire'));
                abort_unless(($session['status'] ?? '') === 'expired', 422, 'Unable to close the checkout.');
            }
            abort_unless($change->trial_ends_at->isFuture(), 409, 'The original trial ended while the checkout was pending. Please contact support.');
            $restored = $this->stripe->stripe('POST', 'subscription_schedules/'.$source->stripe_schedule_id,
                ['end_behavior' => 'release', 'proration_behavior' => 'none', 'phases' => $change->original_phases], $this->idempotencyKey($change, 'restore'));
            abort_unless(($restored['id'] ?? '') === $source->stripe_schedule_id && ($restored['status'] ?? '') === 'active'
                && ($restored['end_behavior'] ?? '') === 'release', 502, 'The original trial could not be restored.');
            $change->update(['status' => 'canceled']);
        });
    }

    public function confirm(array $session): PaidTrialUpgrade
    {
        $change = PaidTrialUpgrade::findOrFail($session['metadata']['change_id'] ?? null);
        abort_unless(($session['mode'] ?? '') === 'payment' && ($session['status'] ?? '') === 'complete' && ($session['payment_status'] ?? '') === 'paid'
            && ($session['id'] ?? '') === $change->checkout_session_id && ($session['metadata']['purchase_type'] ?? '') === 'paid_trial_upgrade'
            && (int) ($session['metadata']['user_id'] ?? 0) === (int) $change->user_id
            && (int) ($session['metadata']['source_enrollment_id'] ?? 0) === (int) $change->source_enrollment_id
            && (int) ($session['amount_total'] ?? -1) === (int) $change->amount_minor && strtolower($session['currency'] ?? '') === $change->currency, 422);
        $intentId = is_array($session['payment_intent'] ?? null) ? ($session['payment_intent']['id'] ?? '') : ($session['payment_intent'] ?? '');
        $invoiceId = is_array($session['invoice'] ?? null) ? ($session['invoice']['id'] ?? '') : ($session['invoice'] ?? '');
        abort_unless(str_starts_with($intentId, 'pi_') && str_starts_with($invoiceId, 'in_'), 422);
        $intent = $this->stripe->stripe('GET', 'payment_intents/'.$intentId);
        $method = is_array($intent['payment_method'] ?? null) ? ($intent['payment_method']['id'] ?? '') : ($intent['payment_method'] ?? '');
        $customer = is_array($intent['customer'] ?? null) ? ($intent['customer']['id'] ?? '') : ($intent['customer'] ?? '');
        abort_unless(($intent['status'] ?? '') === 'succeeded' && (int) ($intent['amount_received'] ?? -1) === (int) $change->amount_minor
            && strtolower($intent['currency'] ?? '') === $change->currency && $customer === $change->customer_id && str_starts_with($method, 'pm_'), 422);
        DB::transaction(function () use ($change, $intentId, $invoiceId, $method) {
            RecurringEnrollment::lockForUpdate()->findOrFail($change->source_enrollment_id);
            $change = PaidTrialUpgrade::lockForUpdate()->findOrFail($change->id);
            if (in_array($change->status, ['paid', 'completed'], true)) return;
            abort_unless($change->status === 'pending', 409, 'This payment requires assistance.');
            $target = RecurringEnrollment::create(['user_id' => $change->user_id, 'kind' => $change->kind, 'plan_id' => $change->plan_id,
                'delivery_type' => $change->delivery_type, 'delivery_address' => $change->delivery_address, 'interval' => $change->interval,
                'amount_minor' => $change->amount_minor, 'currency' => $change->currency, 'status' => 'prepaid',
                'starts_at' => $change->starts_at, 'period_ends_at' => $change->ends_at]);
            RecurringPayment::create(['recurring_enrollment_id' => $target->id, 'stripe_invoice_id' => $invoiceId,
                'amount_minor' => $change->amount_minor, 'currency' => $change->currency, 'paid_at' => now()]);
            $change->update(['status' => 'paid', 'target_enrollment_id' => $target->id, 'payment_intent_id' => $intentId,
                'invoice_id' => $invoiceId, 'payment_method_id' => $method]);
        });
        $this->process($change->fresh());
        return $change->fresh();
    }

    public function process(PaidTrialUpgrade $change): void
    {
        DB::transaction(function () use ($change) {
            $source = RecurringEnrollment::lockForUpdate()->findOrFail($change->source_enrollment_id);
            $change = PaidTrialUpgrade::lockForUpdate()->findOrFail($change->id);
            if ($change->status === 'completed') return;
            abort_unless($change->status === 'paid' && $change->target_enrollment_id, 422);
            $target = RecurringEnrollment::lockForUpdate()->findOrFail($change->target_enrollment_id);
            $schedule = $this->stripe->stripe('GET', 'subscription_schedules/'.$source->stripe_schedule_id);
            abort_unless(($schedule['id'] ?? '') === $source->stripe_schedule_id, 502);
            if (($schedule['status'] ?? '') === 'active') $schedule = $this->stripe->stripe('POST', 'subscription_schedules/'.$source->stripe_schedule_id.'/cancel',
                ['invoice_now' => 'false', 'prorate' => 'false'], $this->idempotencyKey($change, 'cancel-source'));
            abort_unless(($schedule['status'] ?? '') === 'canceled', 409, 'The old trial needs payment reconciliation.');
            // The paid target starts now; the old trial must no longer grant
            // print access or appear as a second active subscription.
            $source->update(['status' => 'canceled', 'cancel_requested' => true, 'period_ends_at' => now()]);
            {
                abort_unless($change->ends_at->isFuture(), 409, 'Renewal needs payment reconciliation.');
                $key = $change->kind === 'founders' ? 'founders_enrollment_id' : 'magazine_enrollment_id';
                $meta = [$key => (string) $target->id, 'user_id' => (string) $target->user_id];
                $price = $this->stripe->stripe('POST', 'prices', ['currency' => $change->currency, 'unit_amount' => $change->amount_minor,
                    'recurring' => ['interval' => $change->interval], 'product_data' => ['name' => $change->kind === 'founders' ? 'Founders Circle renewal' : 'Magazine subscription renewal']], $this->idempotencyKey($change, 'price'));
                abort_unless(str_starts_with($price['id'] ?? '', 'price_'), 502);
                $phases = [['items' => [['price' => $price['id'], 'quantity' => 1]], 'iterations' => 1, 'metadata' => $meta]];
                $start = CarbonImmutable::instance($change->starts_at);
                $first = CarbonImmutable::instance($change->ends_at);
                if ($change->interval === 'month' && $start->day !== $first->day) {
                    $second = $start->addMonthsNoOverflow(2);
                    $days = (int) (($second->timestamp - $first->timestamp) / 86400);
                    $bridge = $this->stripe->stripe('POST', 'prices', ['currency' => $change->currency, 'unit_amount' => $change->amount_minor,
                        'recurring' => ['interval' => 'day', 'interval_count' => $days], 'product_data' => ['name' => 'Monthly renewal']], $this->idempotencyKey($change, 'bridge'));
                    abort_unless(str_starts_with($bridge['id'] ?? '', 'price_'), 502);
                    $phases = [['items' => [['price' => $bridge['id'], 'quantity' => 1]], 'end_date' => $second->timestamp, 'metadata' => $meta],
                        ['items' => [['price' => $price['id'], 'quantity' => 1]], 'iterations' => 1, 'metadata' => $meta]];
                }
                $renewal = $this->stripe->stripe('POST', 'subscription_schedules', ['customer' => $change->customer_id,
                    'start_date' => $change->ends_at->timestamp, 'end_behavior' => 'release', 'default_settings' => ['default_payment_method' => $change->payment_method_id],
                    'metadata' => $meta, 'phases' => $phases], $this->idempotencyKey($change, 'renewal'));
                abort_unless(str_starts_with($renewal['id'] ?? '', 'sub_sched_'), 502);
                if ($target->cancel_requested) {
                    $current = $this->stripe->stripe('GET', 'subscription_schedules/'.$renewal['id']);
                    if (($current['status'] ?? '') === 'not_started') $current = $this->stripe->stripe('POST', 'subscription_schedules/'.$renewal['id'].'/cancel',
                        ['invoice_now' => 'false', 'prorate' => 'false'], $this->idempotencyKey($change, 'cancel-renewal'));
                    abort_unless(($current['status'] ?? '') === 'canceled', 409, 'Renewal cancellation needs reconciliation.');
                } else abort_unless(($renewal['status'] ?? '') === 'not_started', 502);
                $target->update(['stripe_schedule_id' => $renewal['id']]);
            }
            $change->update(['status' => 'completed']);
        });
    }
}
