<?php

namespace App\Services;

use App\Models\AnnualMagazineUpgrade;
use App\Models\FoundersCircleSetting;
use App\Models\Plan;
use App\Models\RecurringEnrollment;
use App\Models\RecurringPayment;
use App\Models\User;
use App\Support\RecurringUpgradeQuote;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/** Paid annual subscribers pay the unused-period difference immediately. */
class AnnualMagazineUpgradeService
{
    public function __construct(private TrialBillingService $stripe) {}

    public function prepare(User $user, RecurringEnrollment $source, ?Plan $target, int $consentedAmount, array $address, string $kind = 'magazine', string $type = 'both'): AnnualMagazineUpgrade
    {
        return DB::transaction(function () use ($user, $source, $target, $consentedAmount, $address, $kind, $type) {
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $source = RecurringEnrollment::lockForUpdate()->findOrFail($source->id);
            abort_unless((int) $source->user_id === (int) $user->id, 403);
            abort_unless(in_array($kind, ['magazine', 'founders'], true)
                && in_array($type, ['digital', 'both'], true) && ($kind !== 'founders' || $type === 'digital'), 422);
            if ($kind === 'founders') {
                $settings = FoundersCircleSetting::find(1);
                abort_unless($settings?->is_active, 422, 'Founders Circle is unavailable.');
                $targetAmount = $settings->annual_amount_minor;
                $target = null;
            } else {
                abort_unless($target && $target->status && !$target->isTrial()
                    && (($target->duration_type === 'years' && (int) $target->duration === 1)
                    || ($target->duration_type === 'months' && (int) $target->duration === 12)), 422, 'This annual plan is unavailable.');
                $targetAmount = (int) round((float) $target->getAttribute($type.'_price') * 100);
            }
            abort_unless($targetAmount > $source->amount_minor && $targetAmount === $consentedAmount, 422, 'The annual price has changed or is not higher than your current plan.');
            abort_unless(\App\Support\SubscriptionUpgradeRules::allowsAnnualTarget($source, $kind, $type), 422, 'This annual plan change is not an upgrade.');
            abort_unless(in_array($source->kind, ['magazine', 'founders'], true) && $source->interval === 'year'
                && in_array($source->status, ['active', 'canceled', 'prepaid'], true) && ($source->stripe_subscription_id || $source->stripe_schedule_id || ($source->cancel_requested && $this->prepaidCustomer($source)))
                && $source->starts_at && $source->starts_at->lte(now()) && $source->period_ends_at?->gt(now()->addMinutes(35)) && ($type !== 'both' || !empty($address))
                && RecurringPayment::where('recurring_enrollment_id', $source->id)->where('amount_minor', '>', 0)->exists(), 422,
                'A paid annual subscription with time remaining is required.');
            abort_if(\App\Models\ScheduledMembershipChange::where('source_enrollment_id', $source->id)->whereIn('status', ['pending', 'scheduled', 'canceling'])->exists()
                || \App\Models\PrepaidFoundersChange::where('source_enrollment_id', $source->id)->whereIn('status', ['pending', 'paid', 'scheduled'])->exists()
                || \App\Models\PrepaidMagazineChange::where('source_enrollment_id', $source->id)->whereIn('status', ['pending', 'paid', 'scheduled'])->exists(), 422, 'Another plan change is in progress.');
            $existing = AnnualMagazineUpgrade::where('enrollment_id', $source->id)->whereIn('status', ['pending', 'paid'])->first();
            if ($existing) {
                abort_unless((int) $existing->plan_id === (int) ($target?->id ?? 0) && $existing->target_kind === $kind && $existing->target_type === $type && $existing->target_amount_minor === $targetAmount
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
                'plan_id' => $target?->id, 'target_kind' => $kind, 'target_type' => $type, 'idempotency_token' => (string) Str::uuid(), 'delivery_address' => $address, 'amount_minor' => $quote['amount_due_now'],
                'target_amount_minor' => $targetAmount, 'currency' => $source->currency, 'period_end' => $source->period_ends_at]);
        });
    }

    public function checkout(User $user, AnnualMagazineUpgrade $change): array
    {
        $state = DB::transaction(function () use ($user, $change) {
            $source = RecurringEnrollment::lockForUpdate()->findOrFail($change->enrollment_id);
            $change = AnnualMagazineUpgrade::lockForUpdate()->findOrFail($change->id);
            abort_unless((int) $change->user_id === (int) $user->id, 403);
            if ($change->status === 'pending' && !$change->checkout_session_id && !$change->checkout_expires_at
                && !$source->period_ends_at?->equalTo($change->period_end)) {
                $change->update(['status' => 'expired']);
                return ['expired' => true];
            }
            abort_unless($change->status === 'pending' && in_array($source->status, ['active', 'canceled', 'prepaid'], true)
                && $source->period_ends_at?->equalTo($change->period_end)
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
                $customer = $this->validateStripeBeforePayment($source, $change);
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
                'unit_amount' => $change->amount_minor, 'product_data' => ['name' => $this->targetName($change).' - prorated annual upgrade']]]],
        ], $this->key($change, 'checkout'));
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
                if (($session['status'] ?? '') === 'open') $session = $this->stripe->stripe('POST', 'checkout/sessions/'.$change->checkout_session_id.'/expire', [], $this->key($change, 'expire'));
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
            abort_unless($change->status === 'paid'
                && $source->period_ends_at?->equalTo($change->period_end) && $change->period_end->isFuture(), 409,
                'Your payment was received; please contact support to complete the upgrade.');
            $price = $this->stripe->stripe('POST', 'prices', ['currency' => $change->currency, 'unit_amount' => $change->target_amount_minor,
                'recurring' => ['interval' => 'year'], 'product_data' => ['name' => $this->targetName($change).' - annual']], $this->key($change, 'price'));
            abort_unless(str_starts_with($price['id'] ?? '', 'price_'), 502);
            $meta = ['magazine_enrollment_id' => $change->target_kind === 'magazine' ? (string) $source->id : '',
                'founders_enrollment_id' => $change->target_kind === 'founders' ? (string) $source->id : '', 'user_id' => (string) $source->user_id];
            $schedule = $source->stripe_schedule_id ? $this->stripe->stripe('GET', 'subscription_schedules/'.$source->stripe_schedule_id) : null;
            if ($schedule && ($schedule['status'] ?? '') === 'not_started' && !$source->stripe_subscription_id) {
                abort_unless(!$source->cancel_requested && ($schedule['id'] ?? '') === $source->stripe_schedule_id
                    && count($schedule['phases'] ?? []) === 1 && ($schedule['phases'][0]['start_date'] ?? null) === $change->period_end->timestamp
                    && count($schedule['phases'][0]['items'] ?? []) === 1, 422, 'This future renewal needs assistance.');
                $phase = $schedule['phases'][0];
                foreach (['discounts', 'coupon', 'add_invoice_items', 'default_tax_rates', 'transfer_data', 'invoice_settings', 'default_payment_method', 'application_fee_percent', 'billing_thresholds'] as $key) abort_if(!empty($phase[$key]), 422, 'This future renewal needs assistance.');
                abort_if(!empty($phase['automatic_tax']['enabled']) || (int) ($phase['items'][0]['quantity'] ?? 1) !== 1, 422, 'This future renewal needs assistance.');
                $updated = $this->stripe->stripe('POST', 'subscription_schedules/'.$source->stripe_schedule_id, [
                    'metadata' => $meta, 'end_behavior' => 'release', 'proration_behavior' => 'none',
                    'phases' => [['start_date' => $change->period_end->timestamp, 'iterations' => 1,
                        'items' => [['price' => $price['id'], 'quantity' => 1]], 'metadata' => $meta]],
                ], $this->key($change, 'schedule'));
                $updatedPrice = $updated['phases'][0]['items'][0]['price'] ?? null;
                if (is_array($updatedPrice)) $updatedPrice = $updatedPrice['id'] ?? null;
                abort_unless(($updated['id'] ?? '') === $source->stripe_schedule_id && $updatedPrice === $price['id'], 502);
            } elseif ((!$schedule || ($schedule['status'] ?? '') === 'canceled') && !$source->stripe_subscription_id && $source->cancel_requested) {
                // The prepaid period is active and its future renewal was canceled.
            } elseif ($schedule && ($schedule['status'] ?? '') === 'active') {
                abort_if($source->cancel_requested, 409, 'Please contact support to complete this canceled subscription upgrade.');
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
                $phases = [['start_date' => $phase['start_date'], 'end_date' => $phase['end_date'],
                    'items' => [['price' => $price['id'], 'quantity' => 1]], 'metadata' => $meta],
                    ['items' => [['price' => $price['id'], 'quantity' => 1]], 'iterations' => 1,
                        'billing_cycle_anchor' => 'phase_start', 'proration_behavior' => 'none', 'metadata' => $meta]];
                $updated = $this->stripe->stripe('POST', 'subscription_schedules/'.$source->stripe_schedule_id,
                    ['end_behavior' => 'release', 'proration_behavior' => 'none', 'phases' => $phases], $this->key($change, 'schedule'));
                $updatedPhase = collect($updated['phases'] ?? [])->first(fn ($p) => ($p['start_date'] ?? null) === ($phase['start_date'] ?? null));
                $updatedPrice = $updatedPhase['items'][0]['price'] ?? null;
                if (is_array($updatedPrice)) $updatedPrice = $updatedPrice['id'] ?? null;
                abort_unless(($updated['id'] ?? '') === $source->stripe_schedule_id && $updatedPrice === $price['id'], 502);
            } else {
                abort_if($schedule && !in_array($schedule['status'] ?? '', $source->cancel_requested ? ['released', 'completed', 'canceled'] : ['released', 'completed'], true), 422, 'This schedule needs assistance.');
                $subscription = $this->stripe->stripe('GET', 'subscriptions/'.$source->stripe_subscription_id);
                $stripePeriodEnd = $subscription['current_period_end'] ?? $subscription['items']['data'][0]['current_period_end'] ?? null;
                abort_unless(($subscription['id'] ?? '') === $source->stripe_subscription_id, 422);
                if (($subscription['status'] ?? '') === 'canceled' && $source->cancel_requested) {
                    // A canceled Stripe subscription has no future charge to change.
                } else {
                    abort_unless(($subscription['status'] ?? '') === 'active' && $stripePeriodEnd === $change->period_end->timestamp
                        && count($subscription['items']['data'] ?? []) === 1, 422);
                    $item = $subscription['items']['data'][0]['id'] ?? '';
                    abort_unless(str_starts_with($item, 'si_'), 422);
                    $updated = $this->stripe->stripe('POST', 'subscriptions/'.$source->stripe_subscription_id,
                        ['items' => [['id' => $item, 'price' => $price['id']]], 'metadata' => $meta, 'proration_behavior' => 'none'], $this->key($change, 'subscription'));
                    $updatedPrice = $updated['items']['data'][0]['price'] ?? null;
                    if (is_array($updatedPrice)) $updatedPrice = $updatedPrice['id'] ?? null;
                    abort_unless(($updated['id'] ?? '') === $source->stripe_subscription_id && $updatedPrice === $price['id'], 502);
                }
            }
            $source->update(['kind' => $change->target_kind, 'plan_id' => $change->plan_id, 'delivery_type' => $change->target_kind === 'founders' ? null : $change->target_type,
                'delivery_address' => $change->target_type === 'both' ? $change->delivery_address : null,
                'amount_minor' => $change->target_amount_minor]);
            $change->update(['status' => 'completed']);
        });
    }

    private function targetName(AnnualMagazineUpgrade $change): string
    {
        return $change->target_kind === 'founders' ? 'Founders Circle' : ($change->target_type === 'both' ? 'Print + Digital' : 'Digital');
    }

    private function prepaidCustomer(RecurringEnrollment $source): ?string
    {
        foreach (['paid_trial_upgrades', 'prepaid_magazine_changes', 'prepaid_founders_changes'] as $table) {
            if (Schema::hasTable($table)) {
                $customer = DB::table($table)->where('target_enrollment_id', $source->id)->value('customer_id');
                if (is_string($customer) && str_starts_with($customer, 'cus_')) return $customer;
            }
        }
        return null;
    }

    /** Check that the existing Stripe arrangement can be updated before collecting payment. */
    private function validateStripeBeforePayment(RecurringEnrollment $source, AnnualMagazineUpgrade $change): string
    {
        $schedule = $source->stripe_schedule_id ? $this->stripe->stripe('GET', 'subscription_schedules/'.$source->stripe_schedule_id) : null;
        $subscription = $source->stripe_subscription_id ? $this->stripe->stripe('GET', 'subscriptions/'.$source->stripe_subscription_id) : null;
        if ($schedule) abort_unless(($schedule['id'] ?? '') === $source->stripe_schedule_id, 422);
        if ($subscription) abort_unless(($subscription['id'] ?? '') === $source->stripe_subscription_id, 422);
        if ($subscription && ($subscription['status'] ?? '') !== 'canceled') {
            $remoteCanceled = !empty($subscription['cancel_at_period_end']) || !empty($subscription['cancel_at']);
            abort_unless($remoteCanceled === (bool) $source->cancel_requested, 422,
                'Your renewal status needs to be refreshed before upgrading.');
            if (!empty($subscription['cancel_at'])) abort_unless((int) $subscription['cancel_at'] === $change->period_end->timestamp, 422,
                'Your renewal date needs assistance before upgrading.');
        }
        $scheduleStatus = $schedule['status'] ?? null;
        if ($scheduleStatus === 'active') {
            $phase = $schedule['current_phase'] ?? [];
            $scheduleSubscription = is_array($schedule['subscription'] ?? null) ? ($schedule['subscription']['id'] ?? '') : ($schedule['subscription'] ?? '');
            abort_unless(!$source->cancel_requested && $scheduleSubscription === $source->stripe_subscription_id
                && ($phase['end_date'] ?? null) === $change->period_end->timestamp && isset($phase['start_date'])
                && collect($schedule['phases'] ?? [])->contains(fn ($p) => ($p['start_date'] ?? null) === $phase['start_date']), 422,
                'Your subscription needs assistance before it can be upgraded.');
            foreach ($schedule['phases'] as $p) $this->validatePhase($p);
        } elseif ($scheduleStatus === 'not_started') {
            abort_unless(!$source->cancel_requested && !$subscription && count($schedule['phases'] ?? []) === 1
                && ($schedule['phases'][0]['start_date'] ?? null) === $change->period_end->timestamp, 422,
                'Your future renewal needs assistance before it can be upgraded.');
            $this->validatePhase($schedule['phases'][0]);
        } elseif ($subscription) {
            abort_unless(!$schedule || in_array($scheduleStatus, $source->cancel_requested ? ['released', 'completed', 'canceled'] : ['released', 'completed'], true), 422);
            if (($subscription['status'] ?? '') !== 'canceled' || !$source->cancel_requested) {
                $periodEnd = $subscription['current_period_end'] ?? $subscription['items']['data'][0]['current_period_end'] ?? null;
                abort_unless(($subscription['status'] ?? '') === 'active' && $periodEnd === $change->period_end->timestamp
                    && count($subscription['items']['data'] ?? []) === 1
                    && str_starts_with($subscription['items']['data'][0]['id'] ?? '', 'si_'), 422,
                    'Your subscription needs assistance before it can be upgraded.');
            }
        } else {
            abort_unless($source->cancel_requested && (!$schedule || $scheduleStatus === 'canceled'), 422);
        }
        $object = $subscription ?: $schedule ?: [];
        $customer = is_array($object['customer'] ?? null) ? ($object['customer']['id'] ?? '') : ($object['customer'] ?? $this->prepaidCustomer($source));
        abort_unless(is_string($customer) && str_starts_with($customer, 'cus_'), 422, 'Unable to find your payment account.');
        return $customer;
    }

    private function validatePhase(array $phase): void
    {
        foreach (['discounts', 'coupon', 'add_invoice_items', 'default_tax_rates', 'transfer_data', 'invoice_settings', 'default_payment_method', 'application_fee_percent', 'billing_thresholds'] as $key) {
            abort_if(!empty($phase[$key]), 422, 'This schedule needs assistance before it can be upgraded.');
        }
        abort_if(!empty($phase['automatic_tax']['enabled']) || count($phase['items'] ?? []) !== 1
            || (int) ($phase['items'][0]['quantity'] ?? 1) !== 1, 422, 'This schedule needs assistance before it can be upgraded.');
    }

    private function key(AnnualMagazineUpgrade $change, string $operation): string
    {
        // Existing pending checkouts must retain their original Stripe keys.
        if (!$change->idempotency_token) {
            return $operation === 'checkout' ? 'annual-magazine-upgrade-checkout-'.$change->id : 'annual-upgrade-'.$operation.'-'.$change->id;
        }
        return 'annual-upgrade-'.$operation.'-'.$change->idempotency_token;
    }
}
