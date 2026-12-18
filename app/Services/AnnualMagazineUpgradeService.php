<?php

namespace App\Services;

use App\Models\AnnualMagazineUpgrade;
use App\Models\Plan;
use App\Models\RecurringEnrollment;
use App\Models\RecurringPayment;
use App\Models\User;
use App\Support\RecurringUpgradeQuote;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** A paid annual Digital subscriber pays the unused-period difference now. */
class AnnualMagazineUpgradeService
{
    public function __construct(private TrialBillingService $stripe) {}

    public function prepare(User $user, RecurringEnrollment $source, Plan $target, int $consentedAmount, array $address): AnnualMagazineUpgrade
    {
        return DB::transaction(function () use ($user, $source, $target, $consentedAmount, $address) {
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $source = RecurringEnrollment::lockForUpdate()->findOrFail($source->id);
            abort_unless((int) $source->user_id === (int) $user->id, 403);
            $targetAmount = (int) round((float) $target->both_price * 100);
            abort_unless($target->status && !$target->isTrial() && $targetAmount > $source->amount_minor
                && $targetAmount === $consentedAmount && (($target->duration_type === 'years' && (int) $target->duration === 1)
                    || ($target->duration_type === 'months' && (int) $target->duration === 12)), 422, 'The annual Print + Digital price has changed or is unavailable.');
            abort_unless($source->kind === 'magazine' && $source->delivery_type === 'digital' && $source->interval === 'year'
                && $source->status === 'active' && !$source->cancel_requested && $source->stripe_subscription_id
                && $source->starts_at && $source->period_ends_at?->gt(now()->addMinutes(35)) && !empty($address)
                && RecurringPayment::where('recurring_enrollment_id', $source->id)->where('amount_minor', '>', 0)->exists(), 422,
                'An active paid annual Digital subscription and delivery address are required.');
            abort_if(\App\Models\ScheduledMembershipChange::where('source_enrollment_id', $source->id)->whereIn('status', ['pending', 'scheduled', 'canceling'])->exists()
                || \App\Models\PrepaidFoundersChange::where('source_enrollment_id', $source->id)->whereIn('status', ['pending', 'paid', 'scheduled'])->exists()
                || \App\Models\PrepaidMagazineChange::where('source_enrollment_id', $source->id)->whereIn('status', ['pending', 'paid', 'scheduled'])->exists(), 422, 'Another plan change is in progress.');
            $existing = AnnualMagazineUpgrade::where('enrollment_id', $source->id)->whereIn('status', ['pending', 'paid'])->first();
            if ($existing) {
                abort_unless((int) $existing->plan_id === (int) $target->id && $existing->target_amount_minor === $targetAmount
                    && $existing->delivery_address === $address, 422, 'Another plan change is being processed.');
                return $existing;
            }
            $start = CarbonImmutable::instance($source->starts_at)->utc();
            $end = CarbonImmutable::instance($source->period_ends_at)->utc();
            $years = max(1, $end->year - $start->year);
            $currentStart = $start->addYearsNoOverflow($years - 1);
            $quote = RecurringUpgradeQuote::calculate('year', 'year', $source->amount_minor, $targetAmount,
                $currentStart, $end, CarbonImmutable::now('UTC'));
            abort_unless($quote['amount_due_now'] >= 50, 422, 'Too little time remains to process this upgrade.');
            return AnnualMagazineUpgrade::create(['user_id' => $user->id, 'enrollment_id' => $source->id,
                'plan_id' => $target->id, 'delivery_address' => $address, 'amount_minor' => $quote['amount_due_now'],
                'target_amount_minor' => $targetAmount, 'currency' => $source->currency, 'period_end' => $end]);
        });
    }

    public function checkout(User $user, AnnualMagazineUpgrade $change): array
    {
        $state = DB::transaction(function () use ($user, $change) {
            $source = RecurringEnrollment::lockForUpdate()->findOrFail($change->enrollment_id);
            $change = AnnualMagazineUpgrade::lockForUpdate()->findOrFail($change->id);
            abort_unless((int) $change->user_id === (int) $user->id, 403);
            abort_unless($change->status === 'pending' && $source->status === 'active' && !$source->cancel_requested
                && $source->delivery_type === 'digital' && $source->period_ends_at?->equalTo($change->period_end)
                && $change->period_end->gt(now()->addMinutes(35)), 422, 'This upgrade is no longer available.');
            if (!$change->checkout_session_id && !$change->checkout_expires_at && $change->created_at->lt(now()->subMinutes(30))) {
                $change->update(['status' => 'expired']);
                return ['expired' => true];
            }
            if ($change->checkout_session_id) {
                $session = $this->stripe->stripe('GET', 'checkout/sessions/'.$change->checkout_session_id);
                if (($session['status'] ?? '') === 'open') return $session;
                if (($session['status'] ?? '') === 'expired') {
                    $change->update(['status' => 'expired']);
                    return ['expired' => true];
                }
                abort(422, 'This payment is already being processed. Please refresh your account.');
            }
            if (!$change->checkout_expires_at) {
                $subscription = $this->stripe->stripe('GET', 'subscriptions/'.$source->stripe_subscription_id);
                $customer = is_array($subscription['customer'] ?? null) ? ($subscription['customer']['id'] ?? '') : ($subscription['customer'] ?? '');
                abort_unless(str_starts_with($customer, 'cus_'), 422, 'Unable to find your payment account.');
                $change->update(['customer_id' => $customer, 'checkout_expires_at' => CarbonImmutable::createFromTimestampUTC(min(now()->addMinutes(35)->timestamp, $change->period_end->timestamp - 300))]);
            }
            return ['create' => true];
        });
        if (empty($state['create'])) return $state;
        return DB::transaction(function () use ($change) {
            RecurringEnrollment::lockForUpdate()->findOrFail($change->enrollment_id);
            $locked = AnnualMagazineUpgrade::lockForUpdate()->findOrFail($change->id);
            abort_unless($locked->status === 'pending', 422, 'This checkout has been canceled.');
            if ($locked->checkout_session_id) return $this->stripe->stripe('GET', 'checkout/sessions/'.$locked->checkout_session_id);
            $session = $this->createSession($locked);
            $locked->update(['checkout_session_id' => $session['id']]);
            return $session;
        });
    }

    private function createSession(AnnualMagazineUpgrade $change): array
    {
        $meta = ['purchase_type' => 'annual_magazine_upgrade', 'upgrade_id' => (string) $change->id,
            'user_id' => (string) $change->user_id, 'enrollment_id' => (string) $change->enrollment_id];
        $session = $this->stripe->stripe('POST', 'checkout/sessions', [
            'mode' => 'payment', 'customer' => $change->customer_id, 'payment_method_types' => ['card'],
            'expires_at' => $change->checkout_expires_at->timestamp,
            'success_url' => route('user.magazine.annual-upgrade.success').'?session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => route('user.subscriptions').'#memberships', 'metadata' => $meta,
            'invoice_creation' => ['enabled' => 'true'], 'payment_intent_data' => ['setup_future_usage' => 'off_session', 'metadata' => $meta],
            'line_items' => [['quantity' => 1, 'price_data' => ['currency' => $change->currency,
                'unit_amount' => $change->amount_minor, 'product_data' => ['name' => 'Print + Digital - prorated annual upgrade']]]],
        ], 'annual-magazine-upgrade-checkout-'.$change->id);
        abort_unless(str_starts_with($session['id'] ?? '', 'cs_') && !empty($session['url']), 502);
        return $session;
    }

    /** Expire an abandoned checkout before allowing cancellation or another change. */
    public function cancelPending(User $user, AnnualMagazineUpgrade $change): void
    {
        DB::transaction(function () use ($user, $change) {
            RecurringEnrollment::lockForUpdate()->findOrFail($change->enrollment_id);
            $change = AnnualMagazineUpgrade::lockForUpdate()->findOrFail($change->id);
            abort_unless((int) $change->user_id === (int) $user->id, 403);
            if (in_array($change->status, ['canceled', 'expired'], true)) return;
            abort_unless($change->status === 'pending', 422, 'Payment has been received and is being processed.');
            // A timed-out create may have succeeded remotely. Resolve the same
            // idempotent request before declaring checkout canceled.
            if (!$change->checkout_session_id && $change->checkout_expires_at) {
                $session = $this->createSession($change);
                $change->update(['checkout_session_id' => $session['id']]);
            }
            if ($change->checkout_session_id) {
                $session = $this->stripe->stripe('GET', 'checkout/sessions/'.$change->checkout_session_id);
                abort_if(($session['status'] ?? '') === 'complete', 422, 'Payment has been received and is being processed.');
                if (($session['status'] ?? '') === 'open') $session = $this->stripe->stripe('POST', 'checkout/sessions/'.$change->checkout_session_id.'/expire', [], 'annual-upgrade-expire-'.$change->id);
                abort_unless(($session['status'] ?? '') === 'expired', 422, 'Unable to close checkout. Please try again.');
            }
            $change->update(['status' => 'canceled']);
        });
    }

    public function confirm(array $session): AnnualMagazineUpgrade
    {
        $change = AnnualMagazineUpgrade::findOrFail($session['metadata']['upgrade_id'] ?? 0);
        abort_unless(($session['mode'] ?? '') === 'payment' && ($session['status'] ?? '') === 'complete'
            && ($session['payment_status'] ?? '') === 'paid' && ($session['id'] ?? '') === $change->checkout_session_id
            && ($session['metadata']['purchase_type'] ?? '') === 'annual_magazine_upgrade'
            && (int) ($session['metadata']['user_id'] ?? 0) === (int) $change->user_id
            && (int) ($session['metadata']['enrollment_id'] ?? 0) === (int) $change->enrollment_id
            && (int) ($session['amount_total'] ?? -1) === $change->amount_minor
            && strtolower($session['currency'] ?? '') === $change->currency, 422, 'Payment does not match this upgrade.');
        $intentId = is_array($session['payment_intent'] ?? null) ? ($session['payment_intent']['id'] ?? '') : ($session['payment_intent'] ?? '');
        $invoiceId = is_array($session['invoice'] ?? null) ? ($session['invoice']['id'] ?? '') : ($session['invoice'] ?? '');
        abort_unless(str_starts_with($intentId, 'pi_') && str_starts_with($invoiceId, 'in_'), 422, 'Payment receipt is not ready.');
        $intent = $this->stripe->stripe('GET', 'payment_intents/'.$intentId);
        $customer = is_array($intent['customer'] ?? null) ? ($intent['customer']['id'] ?? '') : ($intent['customer'] ?? '');
        abort_unless(($intent['status'] ?? '') === 'succeeded' && (int) ($intent['amount_received'] ?? -1) === $change->amount_minor
            && strtolower($intent['currency'] ?? '') === $change->currency && $customer === $change->customer_id, 422, 'Payment is incomplete.');
        DB::transaction(function () use ($change, $intentId, $invoiceId) {
            RecurringEnrollment::lockForUpdate()->findOrFail($change->enrollment_id);
            $locked = AnnualMagazineUpgrade::lockForUpdate()->findOrFail($change->id);
            if ($locked->status !== 'pending') return;
            RecurringPayment::firstOrCreate(['stripe_invoice_id' => $invoiceId], ['recurring_enrollment_id' => $locked->enrollment_id,
                'amount_minor' => $locked->amount_minor, 'currency' => $locked->currency, 'paid_at' => now()]);
            $locked->update(['status' => 'paid', 'payment_intent_id' => $intentId, 'invoice_id' => $invoiceId]);
        });
        $this->process($change->fresh());
        return $change->fresh();
    }

    public function process(AnnualMagazineUpgrade $change): void
    {
        DB::transaction(function () use ($change) {
            $source = RecurringEnrollment::lockForUpdate()->findOrFail($change->enrollment_id);
            $change = AnnualMagazineUpgrade::lockForUpdate()->findOrFail($change->id);
            if ($change->status === 'completed') return;
            abort_unless($change->status === 'paid' && $source->delivery_type === 'digital' && !$source->cancel_requested
                && $source->period_ends_at?->equalTo($change->period_end) && $change->period_end->isFuture(), 409,
                'Your payment was received; please contact support to complete the upgrade.');
            $price = $this->stripe->stripe('POST', 'prices', ['currency' => $change->currency, 'unit_amount' => $change->target_amount_minor,
                'recurring' => ['interval' => 'year'], 'product_data' => ['name' => 'Print + Digital - annual']], 'annual-upgrade-price-'.$change->id);
            abort_unless(str_starts_with($price['id'] ?? '', 'price_'), 502);
            $schedule = $source->stripe_schedule_id ? $this->stripe->stripe('GET', 'subscription_schedules/'.$source->stripe_schedule_id) : null;
            if ($schedule && ($schedule['status'] ?? '') === 'active') {
                $phase = $schedule['current_phase'] ?? [];
                $scheduleSubscription = is_array($schedule['subscription'] ?? null) ? ($schedule['subscription']['id'] ?? '') : ($schedule['subscription'] ?? '');
                abort_unless(($schedule['id'] ?? '') === $source->stripe_schedule_id && $scheduleSubscription === $source->stripe_subscription_id
                    && ($phase['end_date'] ?? null) === $change->period_end->timestamp, 422, 'This schedule needs assistance.');
                $existing = collect($schedule['phases'] ?? [])->first(fn ($p) => ($p['start_date'] ?? null) === ($phase['start_date'] ?? null));
                abort_unless($existing && isset($phase['start_date'], $phase['end_date']) && count($existing['items'] ?? []) === 1, 422, 'This schedule needs assistance.');
                foreach ($schedule['phases'] as $p) {
                    foreach (['discounts', 'coupon', 'add_invoice_items', 'default_tax_rates', 'transfer_data', 'invoice_settings', 'default_payment_method', 'application_fee_percent', 'billing_thresholds'] as $key) abort_if(!empty($p[$key]), 422, 'This schedule needs assistance.');
                    abort_if(!empty($p['automatic_tax']['enabled']) || count($p['items'] ?? []) !== 1 || (int) ($p['items'][0]['quantity'] ?? 1) !== 1, 422, 'This schedule needs assistance.');
                }
                $meta = ['magazine_enrollment_id' => (string) $source->id, 'user_id' => (string) $source->user_id];
                $phases = [['start_date' => $phase['start_date'], 'end_date' => $phase['end_date'],
                    'items' => [['price' => $price['id'], 'quantity' => 1]], 'metadata' => $meta],
                    ['items' => [['price' => $price['id'], 'quantity' => 1]], 'iterations' => 1,
                        'billing_cycle_anchor' => 'phase_start', 'proration_behavior' => 'none', 'metadata' => $meta]];
                $updated = $this->stripe->stripe('POST', 'subscription_schedules/'.$source->stripe_schedule_id,
                    ['end_behavior' => 'release', 'proration_behavior' => 'none', 'phases' => $phases], 'annual-upgrade-schedule-'.$change->id);
                $updatedPhase = collect($updated['phases'] ?? [])->first(fn ($p) => ($p['start_date'] ?? null) === ($phase['start_date'] ?? null));
                $updatedPrice = $updatedPhase['items'][0]['price'] ?? null;
                if (is_array($updatedPrice)) $updatedPrice = $updatedPrice['id'] ?? null;
                abort_unless(($updated['id'] ?? '') === $source->stripe_schedule_id && $updatedPrice === $price['id'], 502);
            } else {
                abort_if($schedule && !in_array($schedule['status'] ?? '', ['released', 'completed'], true), 422, 'This schedule needs assistance.');
                $subscription = $this->stripe->stripe('GET', 'subscriptions/'.$source->stripe_subscription_id);
                $stripePeriodEnd = $subscription['current_period_end'] ?? $subscription['items']['data'][0]['current_period_end'] ?? null;
                abort_unless(($subscription['id'] ?? '') === $source->stripe_subscription_id && ($subscription['status'] ?? '') === 'active'
                    && $stripePeriodEnd === $change->period_end->timestamp
                    && count($subscription['items']['data'] ?? []) === 1, 422);
                $item = $subscription['items']['data'][0]['id'] ?? '';
                abort_unless(str_starts_with($item, 'si_'), 422);
                $updated = $this->stripe->stripe('POST', 'subscriptions/'.$source->stripe_subscription_id,
                    ['items' => [['id' => $item, 'price' => $price['id']]], 'proration_behavior' => 'none'], 'annual-upgrade-subscription-'.$change->id);
                $updatedPrice = $updated['items']['data'][0]['price'] ?? null;
                if (is_array($updatedPrice)) $updatedPrice = $updatedPrice['id'] ?? null;
                abort_unless(($updated['id'] ?? '') === $source->stripe_subscription_id && $updatedPrice === $price['id'], 502);
            }
            $source->update(['plan_id' => $change->plan_id, 'delivery_type' => 'both', 'delivery_address' => $change->delivery_address,
                'amount_minor' => $change->target_amount_minor]);
            $change->update(['status' => 'completed']);
        });
    }
}
