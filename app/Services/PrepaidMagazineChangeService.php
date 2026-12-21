<?php

namespace App\Services;

use App\Models\Plan;
use App\Models\PrepaidMagazineChange;
use App\Models\RecurringEnrollment;
use App\Models\RecurringPayment;
use App\Models\ScheduledMembershipChange;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Pay for a new magazine plan now; begin it after the paid monthly period. */
class PrepaidMagazineChangeService
{
    public function __construct(private TrialBillingService $stripe) {}

    public function start(User $user, RecurringEnrollment $source, int $targetPlanId, int $consentedAmount, array $address = [], string $deliveryType = 'both'): PrepaidMagazineChange
    {
        return DB::transaction(function () use ($user, $source, $targetPlanId, $consentedAmount, $address, $deliveryType) {
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $source = RecurringEnrollment::lockForUpdate()->findOrFail($source->id);
            abort_unless((int) $source->user_id === (int) $user->id, 403);
            $address = $deliveryType === 'both' ? ($address ?: $source->delivery_address) : [];
            $target = Plan::findOrFail($targetPlanId);
            abort_unless(in_array($deliveryType, ['digital', 'both'], true), 422);
            $price = $target->getAttribute($deliveryType.'_price');
            $targetInterval = ($target->duration_type === 'months' && (int) $target->duration === 1) ? 'month' : 'year';
            $amount = (int) round((float) $price * 100);
            abort_unless($target->status && !$target->isTrial()
                && $price !== null && $amount > 0 && $amount === $consentedAmount
                && (($target->duration_type === 'years' && (int) $target->duration === 1)
                    || ($target->duration_type === 'months' && in_array((int) $target->duration, [1, 12], true)))
                && ($deliveryType !== 'both' || !empty($address)),
                422, 'The selected plan or delivery address is unavailable, or the price changed.');
            abort_unless(in_array($source->kind, ['magazine', 'founders'], true) && $source->interval === 'month'
                && strtolower($source->currency) === 'usd'
                && in_array($source->status, ['active', 'past_due', 'canceled', 'prepaid'], true)
                && ($source->stripe_subscription_id || $source->stripe_schedule_id) && $source->period_ends_at?->gt(now()->addMinutes(35))
                && (!$source->starts_at || $source->starts_at->lte(now()))
                && RecurringPayment::where('recurring_enrollment_id', $source->id)->where('amount_minor', '>', 0)->exists(), 422, 'A paid monthly subscription is required.');
            abort_if($source->kind === 'magazine' && $source->interval === $targetInterval
                && (int) $source->plan_id === $targetPlanId && $source->delivery_type === $deliveryType, 422, 'This is already your current plan.');
            abort_if(ScheduledMembershipChange::where('source_enrollment_id', $source->id)->whereIn('status', ['pending', 'scheduled', 'canceling'])->exists(), 422, 'A plan change is already in progress.');
            $existing = PrepaidMagazineChange::where('source_enrollment_id', $source->id)->first();
            abort_if(\App\Models\PrepaidFoundersChange::where('source_enrollment_id', $source->id)->whereIn('status', ['pending', 'paid', 'scheduled'])->exists(), 422, 'A plan change is already in progress.');
            if ($existing) {
                if ($existing->status === 'canceled' && !$existing->target_enrollment_id && !$existing->payment_intent_id) {
                    $start = CarbonImmutable::instance($source->period_ends_at);
                    $existing->update(['status' => 'pending', 'target_plan_id' => $targetPlanId, 'target_delivery_type' => $deliveryType, 'target_interval' => $targetInterval, 'delivery_address' => $address, 'amount_minor' => $consentedAmount, 'currency' => $source->currency,
                        'starts_at' => $start, 'ends_at' => $targetInterval === 'year' ? $start->addYearNoOverflow() : $start->addMonthNoOverflow(), 'customer_id' => null]);
                    return $existing;
                }
                abort_unless($existing->status === 'pending' && (int) $existing->target_plan_id === $targetPlanId && $existing->amount_minor === $consentedAmount
                    && $existing->delivery_address === $address && $existing->target_delivery_type === $deliveryType && $existing->target_interval === $targetInterval
                    && $existing->starts_at->equalTo($source->period_ends_at), 422, 'A plan change is already in progress.');
                return $existing;
            }
            $start = CarbonImmutable::instance($source->period_ends_at);
            return PrepaidMagazineChange::create([
                'user_id' => $user->id, 'source_enrollment_id' => $source->id, 'target_plan_id' => $targetPlanId, 'target_delivery_type' => $deliveryType, 'target_interval' => $targetInterval, 'delivery_address' => $address,
                'stripe_idempotency_token' => (string) Str::uuid(),
                'amount_minor' => $consentedAmount, 'currency' => $source->currency,
                'starts_at' => $start, 'ends_at' => $targetInterval === 'year' ? $start->addYearNoOverflow() : $start->addMonthNoOverflow(),
            ]);
        });
    }

    public function checkout(PrepaidMagazineChange $change): array
    {
        return DB::transaction(function () use ($change) {
        $source = RecurringEnrollment::lockForUpdate()->findOrFail($change->source_enrollment_id);
        $change = PrepaidMagazineChange::lockForUpdate()->findOrFail($change->id);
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
        $subscription = $source->stripe_subscription_id
            ? $this->stripe->stripe('GET', 'subscriptions/'.$source->stripe_subscription_id)
            : $this->stripe->stripe('GET', 'subscription_schedules/'.$source->stripe_schedule_id);
        $customer = is_array($subscription['customer'] ?? null) ? ($subscription['customer']['id'] ?? '') : ($subscription['customer'] ?? '');
        abort_unless(str_starts_with($customer, 'cus_'), 422, 'Unable to find your payment account.');
        $metadata = ['purchase_type' => 'prepaid_magazine_change', 'change_id' => (string) $change->id,
            'user_id' => (string) $change->user_id, 'source_enrollment_id' => (string) $source->id];
        $session = $this->stripe->stripe('POST', 'checkout/sessions', [
            'mode' => 'payment', 'customer' => $customer, 'payment_method_types' => ['card'],
            'expires_at' => min(now()->addHours(23)->timestamp, $change->starts_at->timestamp - 300),
            'success_url' => route('user.magazine.prepaid.success').'?session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => route('user.subscriptions').'#memberships', 'metadata' => $metadata,
            'invoice_creation' => ['enabled' => 'true'],
            'payment_intent_data' => ['setup_future_usage' => 'off_session', 'metadata' => $metadata],
            'line_items' => [['quantity' => 1, 'price_data' => ['currency' => $change->currency,
                'unit_amount' => $change->amount_minor, 'product_data' => ['name' => ($change->target_delivery_type === 'both' ? 'Print + Digital' : 'Digital').' - first '.$change->target_interval]]]],
        ], 'magazine-prepay-checkout-'.($change->stripe_idempotency_token ?: $change->id).'-'.$change->checkout_attempt);
        abort_unless(str_starts_with($session['id'] ?? '', 'cs_') && !empty($session['url']), 502);
        $change->update(['checkout_session_id' => $session['id'], 'customer_id' => $customer]);
        return $session;
        });
    }

    /** Close an abandoned checkout without ever canceling a completed payment. */
    public function cancelPending(User $user, PrepaidMagazineChange $change): void
    {
        DB::transaction(function () use ($user, $change) {
            RecurringEnrollment::lockForUpdate()->findOrFail($change->source_enrollment_id);
            $change = PrepaidMagazineChange::lockForUpdate()->findOrFail($change->id);
            abort_unless((int) $change->user_id === (int) $user->id, 403);
            if ($change->status === 'canceled') return;
            abort_unless($change->status === 'pending', 422, 'The payment has already been received.');
            if ($change->checkout_session_id) {
                $session = $this->stripe->stripe('GET', 'checkout/sessions/'.$change->checkout_session_id);
                abort_if(($session['status'] ?? '') === 'complete', 422, 'Payment is complete and is being processed. Refresh your account.');
                if (($session['status'] ?? '') === 'open') {
                    $session = $this->stripe->stripe('POST', 'checkout/sessions/'.$change->checkout_session_id.'/expire', [],
                        'magazine-prepay-expire-'.($change->stripe_idempotency_token ?: $change->id).'-'.$change->checkout_attempt);
                }
                abort_unless(($session['status'] ?? '') === 'expired', 422, 'Unable to close checkout. Please try again.');
            }
            $change->update(['status' => 'canceled', 'checkout_session_id' => null,
                'checkout_attempt' => $change->checkout_attempt + 1]);
        });
    }

    public function confirm(array $session): PrepaidMagazineChange
    {
        $id = $session['metadata']['change_id'] ?? null;
        $change = PrepaidMagazineChange::findOrFail($id);
        abort_unless(($session['mode'] ?? '') === 'payment' && ($session['status'] ?? '') === 'complete'
            && ($session['payment_status'] ?? '') === 'paid' && ($session['id'] ?? '') === $change->checkout_session_id
            && ($session['metadata']['purchase_type'] ?? '') === 'prepaid_magazine_change'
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
            $locked = PrepaidMagazineChange::lockForUpdate()->findOrFail($change->id);
            if ($locked->status !== 'pending') return;
            $target = RecurringEnrollment::create([
                'user_id' => $locked->user_id, 'kind' => 'magazine', 'plan_id' => $locked->target_plan_id, 'delivery_type' => $locked->target_delivery_type, 'delivery_address' => $locked->delivery_address, 'interval' => $locked->target_interval,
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
    public function process(PrepaidMagazineChange $change): void
    {
        DB::transaction(function () use ($change) {
        $source = RecurringEnrollment::lockForUpdate()->findOrFail($change->source_enrollment_id);
        $change = PrepaidMagazineChange::lockForUpdate()->findOrFail($change->id);
        if ($change->status === 'scheduled') return;
        abort_unless($change->status === 'paid' && $change->target_enrollment_id, 422);
        $target = RecurringEnrollment::lockForUpdate()->findOrFail($change->target_enrollment_id);
        abort_unless($source->period_ends_at?->equalTo($change->starts_at) && $change->ends_at->isFuture(), 409, 'The source subscription changed. Please contact support about your payment.');
        abort_if($change->starts_at->isPast() && !$source->cancel_requested, 409,
            'The previous renewal could not be confirmed before the transition. Please contact support about your payment.');
        // Stop the old renewal first. If the new schedule cannot be created,
        // retry finalization without leaving the old plan renewing in parallel.
        app($source->kind === 'founders' ? FoundersCircleService::class : MagazineRecurringService::class)->cancel($source);
        $metadata = ['magazine_enrollment_id' => (string) $target->id, 'user_id' => (string) $target->user_id];
        $price = $this->stripe->stripe('POST', 'prices', [
            'currency' => $change->currency, 'unit_amount' => $change->amount_minor,
            'recurring' => ['interval' => $change->target_interval], 'product_data' => ['name' => ($change->target_delivery_type === 'both' ? 'Print + Digital' : 'Digital').' - renewal'],
        ], 'magazine-prepay-price-'.($change->stripe_idempotency_token ?: $change->id));
        abort_unless(str_starts_with($price['id'] ?? '', 'price_'), 502);
        $phases = [['items' => [['price' => $price['id'], 'quantity' => 1]], 'iterations' => 1, 'metadata' => $metadata]];
        $start = CarbonImmutable::instance($change->starts_at);
        $firstRenewal = CarbonImmutable::instance($change->ends_at);
        if ($change->target_interval === 'month' && $start->day !== $firstRenewal->day) {
            // Bridge the short month so the next renewal returns to the
            // original day, instead of remaining on February's last day.
            $secondRenewal = $start->addMonthsNoOverflow(2);
            $days = (int) (($secondRenewal->timestamp - $firstRenewal->timestamp) / 86400);
            $bridge = $this->stripe->stripe('POST', 'prices', [
                'currency' => $change->currency, 'unit_amount' => $change->amount_minor,
                'recurring' => ['interval' => 'day', 'interval_count' => $days],
                'product_data' => ['name' => 'Magazine monthly renewal'],
            ], 'magazine-prepay-bridge-'.($change->stripe_idempotency_token ?: $change->id));
            abort_unless(str_starts_with($bridge['id'] ?? '', 'price_'), 502);
            $phases = [
                ['items' => [['price' => $bridge['id'], 'quantity' => 1]], 'end_date' => $secondRenewal->timestamp, 'metadata' => $metadata],
                ['items' => [['price' => $price['id'], 'quantity' => 1]], 'iterations' => 1, 'metadata' => $metadata],
            ];
        }
        $schedule = $this->stripe->stripe('POST', 'subscription_schedules', [
            'customer' => $change->customer_id, 'start_date' => $change->ends_at->timestamp, 'end_behavior' => 'release',
            'default_settings' => ['default_payment_method' => $change->payment_method_id], 'metadata' => $metadata,
            'phases' => $phases,
        ], 'magazine-prepay-schedule-'.($change->stripe_idempotency_token ?: $change->id));
        abort_unless(str_starts_with($schedule['id'] ?? '', 'sub_sched_') && ($schedule['status'] ?? '') === 'not_started', 502);
        $target->update(['stripe_schedule_id' => $schedule['id']]);
        // A previous attempt may have created the remote schedule before the
        // local transaction rolled back. Recover it before honoring cancellation.
        if ($target->cancel_requested) {
            $current = $this->stripe->stripe('GET', 'subscription_schedules/'.$schedule['id']);
            abort_unless(($current['id'] ?? '') === $schedule['id'], 502);
            if (($current['status'] ?? '') === 'not_started') {
                $this->stripe->stripe('POST', 'subscription_schedules/'.$schedule['id'].'/cancel',
                    ['invoice_now' => 'false', 'prorate' => 'false'], 'magazine-prepaid-cancel-'.$target->id);
            } else abort_unless(($current['status'] ?? '') === 'canceled', 422);
        }
        $change->update(['status' => 'scheduled']);
        });
    }
}
