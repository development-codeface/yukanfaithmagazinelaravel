<?php

namespace App\Services;

use App\Models\RecurringEnrollment;
use App\Models\User;
use App\Models\RecurringPayment;
use App\Models\FoundersCircleSetting;
use App\Support\RecurringBillingSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class FoundersCircleService
{
    public function __construct(private TrialBillingService $stripe) {}

    public function checkout(User $user, string $interval, int $consentedAmount): array
    {
        abort_unless(in_array($interval, ['month', 'year'], true), 422);
        $settings = FoundersCircleSetting::find(1);
        abort_unless($settings && $settings->is_active, 422, 'Founders Circle is currently unavailable.');
        $amount = $interval === 'month' ? $settings->monthly_amount_minor : $settings->annual_amount_minor;
        abort_unless($amount === $consentedAmount, 422, 'The Founders Circle price has changed. Please review it before continuing.');
        $enrollment = DB::transaction(function () use ($user, $interval, $amount) {
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            abort_if($user->activeSubscription()->exists() || RecurringEnrollment::where('user_id', $user->id)->where('kind', 'magazine')
                ->blockingNewCheckout()
                ->exists(), 422, 'Cancel your current magazine subscription or checkout before choosing Founders Circle.');
            $existing = RecurringEnrollment::where('user_id', $user->id)->where('kind', 'founders')
                ->blockingNewCheckout()->first();
            if ($existing) {
                abort_unless($existing->status === 'pending' && !$existing->cancel_requested, 422, 'You already have a Founders Circle enrollment.');
                if ($existing->interval !== $interval || $existing->amount_minor !== $amount) {
                    abort_if($existing->starts_at, 422, 'Your previous payment setup is being completed. Please refresh the page.');
                    if ($existing->stripe_checkout_session_id) {
                        $session = $this->stripe->stripe('GET', 'checkout/sessions/'.$existing->stripe_checkout_session_id);
                        abort_if(($session['status'] ?? '') === 'complete', 422, 'Your previous payment setup is complete. Please refresh the page.');
                        if (($session['status'] ?? '') === 'open') $session = $this->stripe->stripe('POST', 'checkout/sessions/'.$existing->stripe_checkout_session_id.'/expire', [], 'founders-expire-'.$existing->id.'-'.$existing->checkout_attempt);
                        abort_unless(($session['status'] ?? '') === 'expired', 422, 'Unable to close the previous checkout. Please try again.');
                    }
                    $existing->update(['interval' => $interval, 'amount_minor' => $amount, 'stripe_checkout_session_id' => null, 'checkout_attempt' => $existing->checkout_attempt + 1]);
                }
                return $existing;
            }
            return RecurringEnrollment::create([
                'user_id' => $user->id, 'kind' => 'founders', 'interval' => $interval,
                'amount_minor' => $amount, 'currency' => 'usd', 'status' => 'pending',
            ]);
        });

        if ($enrollment->stripe_checkout_session_id) {
            $session = $this->stripe->stripe('GET', 'checkout/sessions/'.$enrollment->stripe_checkout_session_id);
            if (($session['status'] ?? null) === 'open') return $session;
            if (($session['status'] ?? null) === 'complete') {
                $this->confirm($session);
                abort(422, 'Your Founders Circle payment setup is already complete.');
            }
            $enrollment = DB::transaction(function () use ($enrollment, $session) {
                $locked = RecurringEnrollment::lockForUpdate()->findOrFail($enrollment->id);
                if ($locked->stripe_checkout_session_id === $session['id']) {
                    $locked->update(['stripe_checkout_session_id' => null, 'checkout_attempt' => $locked->checkout_attempt + 1]);
                }
                return $locked;
            });
        }

        if (app(ReturningSubscriberCheckout::class)->hasUsedTrial($user, $enrollment->id)) {
            return app(ReturningSubscriberCheckout::class)->checkout($enrollment, $user, 'founders_enrollment_id',
                route('user.founders.success').'?session_id={CHECKOUT_SESSION_ID}', route('user.subscriptions').'#founders-month');
        }
        $customer = $this->stripe->stripe('POST', 'customers', [
            'email' => $user->email, 'name' => $user->name,
            'metadata' => ['founders_enrollment_id' => (string) $enrollment->id, 'user_id' => (string) $user->id],
        ], 'founders-customer-'.$enrollment->id);
        $session = $this->stripe->stripe('POST', 'checkout/sessions', [
            'mode' => 'setup', 'customer' => $customer['id'], 'currency' => 'usd', 'payment_method_types' => ['card'],
            'success_url' => route('user.founders.success').'?session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => route('user.subscriptions').'#founders-month',
            'metadata' => ['founders_enrollment_id' => (string) $enrollment->id, 'user_id' => (string) $user->id],
        ], 'founders-setup-'.$enrollment->id.'-'.$enrollment->checkout_attempt);
        $enrollment->update(['stripe_checkout_session_id' => $session['id']]);
        return $session;
    }

    public function confirm(array $session): RecurringEnrollment
    {
        if (($session['mode'] ?? '') === 'subscription') {
            return app(ReturningSubscriberCheckout::class)->confirm($session, 'founders_enrollment_id', 'founders');
        }
        abort_unless(($session['mode'] ?? null) === 'setup' && ($session['status'] ?? null) === 'complete', 422, 'Payment setup is incomplete.');
        DB::transaction(function () use ($session) {
            $enrollment = RecurringEnrollment::lockForUpdate()->findOrFail($session['metadata']['founders_enrollment_id'] ?? null);
            abort_unless($enrollment->kind === 'founders' && (int) ($session['metadata']['user_id'] ?? 0) === (int) $enrollment->user_id
                && ($session['id'] ?? null) === $enrollment->stripe_checkout_session_id, 422);
            if (!$enrollment->starts_at) {
                $start = CarbonImmutable::now('UTC');
                $dates = RecurringBillingSchedule::forStart($start, $enrollment->interval);
                $enrollment->update(['starts_at' => $start, 'trial_ends_at' => $dates['trial_end'], 'period_ends_at' => $dates['trial_end']]);
            }
        });
        return DB::transaction(function () use ($session) {
            $enrollment = RecurringEnrollment::lockForUpdate()->findOrFail($session['metadata']['founders_enrollment_id'] ?? null);
            abort_unless($enrollment->kind === 'founders' && (int) ($session['metadata']['user_id'] ?? 0) === (int) $enrollment->user_id
                && ($session['id'] ?? null) === $enrollment->stripe_checkout_session_id, 422);
            if ($enrollment->stripe_schedule_id) return $enrollment;
            abort_if($enrollment->cancel_requested || $enrollment->status !== 'pending', 422);
            $setupId = is_array($session['setup_intent'] ?? null) ? $session['setup_intent']['id'] : ($session['setup_intent'] ?? '');
            $customerId = is_array($session['customer'] ?? null) ? $session['customer']['id'] : ($session['customer'] ?? '');
            abort_unless(str_starts_with($setupId, 'seti_') && str_starts_with($customerId, 'cus_'), 422);
            $setup = $this->stripe->stripe('GET', 'setup_intents/'.$setupId);
            $paymentMethod = is_array($setup['payment_method'] ?? null) ? $setup['payment_method']['id'] : ($setup['payment_method'] ?? '');
            abort_unless(($setup['status'] ?? null) === 'succeeded' && ($setup['customer'] ?? null) === $customerId && str_starts_with($paymentMethod, 'pm_'), 422);

            abort_if($enrollment->trial_ends_at->isPast(), 422, 'Please contact support to complete payment setup.');
            $price = $this->stripe->stripe('POST', 'prices', [
                'currency' => $enrollment->currency, 'unit_amount' => $enrollment->amount_minor,
                'recurring' => ['interval' => $enrollment->interval], 'product_data' => ['name' => 'Founders Circle'],
            ], 'founders-price-'.$enrollment->id);
            $item = [['price' => $price['id'], 'quantity' => 1]];
            $metadata = ['founders_enrollment_id' => (string) $enrollment->id, 'user_id' => (string) $enrollment->user_id];
            $start = CarbonImmutable::instance($enrollment->starts_at)->utc();
            $firstRenewal = RecurringBillingSchedule::forStart($start, $enrollment->interval)['first_renewal'];
            $phases = [
                ['items' => $item, 'end_date' => $enrollment->trial_ends_at->timestamp, 'trial_end' => $enrollment->trial_ends_at->timestamp, 'metadata' => $metadata],
                ['items' => $item, 'end_date' => $firstRenewal->timestamp, 'billing_cycle_anchor' => 'phase_start', 'proration_behavior' => 'none', 'metadata' => $metadata],
            ];
            if ($enrollment->interval === 'month' && $start->day !== $firstRenewal->day) {
                // The first renewal fell in a short month. Bridge to the original
                // day in the next month before resuming monthly billing.
                $nextRenewal = $start->addMonthsNoOverflow(2);
                $days = (int) (($nextRenewal->timestamp - $firstRenewal->timestamp) / 86400);
                $bridge = $this->stripe->stripe('POST', 'prices', [
                    'currency' => $enrollment->currency, 'unit_amount' => $enrollment->amount_minor,
                    'recurring' => ['interval' => 'day', 'interval_count' => $days],
                    'product_data' => ['name' => 'Founders Circle - monthly renewal'],
                ], 'founders-bridge-price-'.$enrollment->id);
                $phases[] = ['items' => [['price' => $bridge['id'], 'quantity' => 1]], 'end_date' => $nextRenewal->timestamp,
                    'billing_cycle_anchor' => 'phase_start', 'proration_behavior' => 'none', 'metadata' => $metadata];
            }
            $phases[] = ['items' => $item, 'iterations' => 1, 'billing_cycle_anchor' => 'phase_start', 'proration_behavior' => 'none', 'metadata' => $metadata];
            $schedule = $this->stripe->stripe('POST', 'subscription_schedules', [
                'customer' => $customerId, 'start_date' => 'now', 'end_behavior' => 'release',
                'default_settings' => ['default_payment_method' => $paymentMethod], 'metadata' => $metadata,
                'phases' => $phases,
            ], 'founders-schedule-'.$enrollment->id);
            $subscriptionId = is_array($schedule['subscription'] ?? null) ? $schedule['subscription']['id'] : ($schedule['subscription'] ?? null);
            abort_unless(str_starts_with($schedule['id'] ?? '', 'sub_sched_') && is_string($subscriptionId) && str_starts_with($subscriptionId, 'sub_'), 502);
            $enrollment->update(['stripe_schedule_id' => $schedule['id'], 'stripe_subscription_id' => $subscriptionId, 'status' => 'trialing']);
            return $enrollment->fresh();
        });
    }

    public function cancel(RecurringEnrollment $enrollment): void
    {
        // Reconcile an interrupted paid change before confirming cancellation:
        // Stripe may have created a future renewal even if its response was lost.
        if (\Illuminate\Support\Facades\Schema::hasTable('prepaid_founders_changes')) {
            $change = \App\Models\PrepaidFoundersChange::where('target_enrollment_id', $enrollment->id)->where('status', 'paid')->first();
            if ($change) {
                $handled = DB::transaction(function () use ($enrollment, $change) {
                    RecurringEnrollment::lockForUpdate()->findOrFail($change->source_enrollment_id);
                    $change = \App\Models\PrepaidFoundersChange::lockForUpdate()->findOrFail($change->id);
                    $target = RecurringEnrollment::lockForUpdate()->findOrFail($enrollment->id);
                    if ($change->status !== 'paid') return false;
                    $target->update(['cancel_requested' => true]);
                    app(PrepaidFoundersChangeService::class)->process($change);
                    return true;
                });
                if ($handled) return;
            }
        }
        DB::transaction(function () use ($enrollment) {
            $enrollment = RecurringEnrollment::lockForUpdate()->findOrFail($enrollment->id);
            if ($enrollment->cancel_requested) return;
            if (\Illuminate\Support\Facades\Schema::hasTable('paid_trial_upgrades')) {
                $change = \App\Models\PaidTrialUpgrade::where('source_enrollment_id', $enrollment->id)->whereIn('status', ['guarding', 'pending', 'paid'])->first();
                if ($change) {
                    abort_if($change->status === 'paid', 422, 'Your paid upgrade is being processed. Cancel the new plan after it is active.');
                    app(PaidTrialUpgradeService::class)->abandon($enrollment->user, $change);
                }
            }
            if (\Illuminate\Support\Facades\Schema::hasTable('annual_magazine_upgrades')) {
                $upgrade = \App\Models\AnnualMagazineUpgrade::where('enrollment_id', $enrollment->id)->whereIn('status', ['pending', 'paid'])->first();
                if ($upgrade && $upgrade->status === 'pending') app(AnnualMagazineUpgradeService::class)->cancelPending($enrollment->user, $upgrade);
                elseif ($upgrade) abort(422, 'Your upgrade payment is being processed. Please try canceling after the upgrade completes.');
            }
            if (\Illuminate\Support\Facades\Schema::hasTable('prepaid_magazine_changes')) {
                $pending = \App\Models\PrepaidMagazineChange::where('source_enrollment_id', $enrollment->id)->where('status', 'pending')->first();
                if ($pending) app(PrepaidMagazineChangeService::class)->cancelPending($enrollment->user, $pending);
            }
            if (\Illuminate\Support\Facades\Schema::hasTable('prepaid_founders_changes')) {
                $pending = \App\Models\PrepaidFoundersChange::where('source_enrollment_id', $enrollment->id)->where('status', 'pending')->first();
                if ($pending) app(PrepaidFoundersChangeService::class)->cancelPending($enrollment->user, $pending);
            }
            if ($enrollment->kind === 'founders' && $enrollment->status === 'prepaid' && $enrollment->period_ends_at?->isFuture()) {
                if ($enrollment->stripe_schedule_id) {
                    $schedule = $this->stripe->stripe('GET', 'subscription_schedules/'.$enrollment->stripe_schedule_id);
                    abort_unless(($schedule['id'] ?? '') === $enrollment->stripe_schedule_id, 422);
                    if (($schedule['status'] ?? '') === 'not_started') {
                        $this->stripe->stripe('POST', 'subscription_schedules/'.$enrollment->stripe_schedule_id.'/cancel',
                            ['invoice_now' => 'false', 'prorate' => 'false'], 'founders-prepaid-cancel-'.$enrollment->id);
                    } else abort_unless(($schedule['status'] ?? '') === 'canceled', 422, 'Refresh your account before canceling renewal.');
                }
                $enrollment->update(['cancel_requested' => true]);
                return;
            }
            if ($enrollment->kind === 'founders' && $enrollment->status === 'pending' && !$enrollment->stripe_subscription_id) {
                abort_if($enrollment->stripe_schedule_id, 422, 'Cancel the scheduled plan change from your account.');
                if ($enrollment->stripe_checkout_session_id) {
                    $session = $this->stripe->stripe('GET', 'checkout/sessions/'.$enrollment->stripe_checkout_session_id);
                    abort_if(($session['status'] ?? '') === 'complete', 422, 'Payment setup is complete. Refresh before canceling.');
                    if (($session['status'] ?? '') === 'open') $session = $this->stripe->stripe('POST', 'checkout/sessions/'.$enrollment->stripe_checkout_session_id.'/expire', [], 'founders-cancel-pending-'.$enrollment->id.'-'.$enrollment->checkout_attempt);
                    abort_unless(($session['status'] ?? '') === 'expired', 422, 'Unable to close the pending checkout. Please try again.');
                }
                $enrollment->update(['status' => 'canceled', 'cancel_requested' => true]);
                return;
            }
            abort_unless($enrollment->kind === 'founders' && $enrollment->stripe_subscription_id, 422);
            if (!$enrollment->stripe_schedule_id) {
                $this->stripe->stripe('POST', 'subscriptions/'.$enrollment->stripe_subscription_id,
                    ['cancel_at_period_end' => 'true'], 'founders-cancel-paid-'.$enrollment->id);
                $enrollment->update(['cancel_requested' => true]);
                return;
            }
            $schedule = $this->stripe->stripe('GET', 'subscription_schedules/'.$enrollment->stripe_schedule_id);
            if (!$enrollment->trial_ends_at || !$enrollment->trial_ends_at->isFuture()) {
                if (in_array($schedule['status'] ?? '', ['active', 'not_started'], true)) {
                    $this->stripe->stripe('POST', 'subscription_schedules/'.$enrollment->stripe_schedule_id.'/release', [], 'founders-release-'.$enrollment->id);
                } else abort_unless(in_array($schedule['status'] ?? '', ['released', 'completed'], true), 422);
                $subscription = $this->stripe->stripe('GET', 'subscriptions/'.$enrollment->stripe_subscription_id);
                if (($subscription['status'] ?? '') !== 'canceled') {
                    if ($enrollment->period_ends_at && $enrollment->period_ends_at->isFuture()) {
                        $this->stripe->stripe('POST', 'subscriptions/'.$enrollment->stripe_subscription_id, ['cancel_at' => $enrollment->period_ends_at->timestamp, 'proration_behavior' => 'none'], 'founders-cancel-paid-'.$enrollment->id);
                    } else {
                        $this->stripe->stripe('DELETE', 'subscriptions/'.$enrollment->stripe_subscription_id, ['invoice_now' => 'false', 'prorate' => 'false'], 'founders-cancel-unpaid-'.$enrollment->id);
                        $enrollment->status = 'canceled';
                    }
                }
                $enrollment->cancel_requested = true;
                $enrollment->save();
                return;
            }
            if (in_array($schedule['status'] ?? '', ['active', 'not_started'], true)) {
                $this->stripe->stripe('POST', 'subscription_schedules/'.$enrollment->stripe_schedule_id.'/cancel', ['invoice_now' => 'false', 'prorate' => 'false'], 'founders-cancel-'.$enrollment->id);
            } elseif (($schedule['status'] ?? '') === 'released') {
                $subscription = $this->stripe->stripe('GET', 'subscriptions/'.$enrollment->stripe_subscription_id);
                if (($subscription['status'] ?? '') !== 'canceled') {
                    $this->stripe->stripe('DELETE', 'subscriptions/'.$enrollment->stripe_subscription_id, ['invoice_now' => 'false', 'prorate' => 'false'], 'founders-cancel-'.$enrollment->id);
                }
            } else {
                abort_unless(in_array($schedule['status'] ?? '', ['canceled', 'completed'], true), 422);
            }
            $enrollment->update(['status' => 'canceled', 'cancel_requested' => true]);
        });
    }

    public function sync(array $subscription): ?RecurringEnrollment
    {
        $id = $subscription['metadata']['founders_enrollment_id'] ?? null;
        if (!$id) return null;
        return DB::transaction(function () use ($id, $subscription) {
            $enrollment = RecurringEnrollment::lockForUpdate()->findOrFail($id);
            // A future schedule has no subscription ID until Stripe starts it.
            // Bind it only after verifying the schedule belongs to this enrollment.
            if (!$enrollment->stripe_subscription_id && $enrollment->stripe_schedule_id) {
                $schedule = $this->stripe->stripe('GET', 'subscription_schedules/'.$enrollment->stripe_schedule_id);
                $scheduledSubscription = $schedule['subscription'] ?? $schedule['released_subscription'] ?? null;
                if (is_array($scheduledSubscription)) $scheduledSubscription = $scheduledSubscription['id'] ?? null;
                abort_unless(($schedule['id'] ?? '') === $enrollment->stripe_schedule_id
                    && $scheduledSubscription === ($subscription['id'] ?? null)
                    && (int) ($schedule['metadata']['founders_enrollment_id'] ?? 0) === (int) $enrollment->id
                    && (int) ($schedule['metadata']['user_id'] ?? 0) === (int) $enrollment->user_id, 422);
                $enrollment->stripe_subscription_id = $subscription['id'];
                $enrollment->save();
            }
            abort_unless($enrollment->kind === 'founders' && (int) ($subscription['metadata']['user_id'] ?? 0) === (int) $enrollment->user_id
                && $enrollment->stripe_subscription_id === ($subscription['id'] ?? null), 422);
            if ($enrollment->cancel_requested) {
                if (($subscription['status'] ?? '') === 'canceled') $enrollment->update(['status' => 'canceled']);
                return $enrollment->fresh();
            }
            $updates = [];
            if (in_array($subscription['status'] ?? '', ['trialing', 'past_due', 'canceled', 'unpaid', 'incomplete_expired'], true)) $updates['status'] = $subscription['status'];
            if (!empty($subscription['cancel_at_period_end'])) $updates['cancel_requested'] = true;
            $enrollment->update($updates);
            return $enrollment->fresh();
        });
    }

    public function reconcile(RecurringEnrollment $enrollment): void
    {
        if (!$enrollment->stripe_subscription_id && $enrollment->stripe_checkout_session_id) {
            $session = $this->stripe->stripe('GET', 'checkout/sessions/'.$enrollment->stripe_checkout_session_id);
            if (($session['status'] ?? '') === 'complete') $enrollment = $this->confirm($session);
        }
        if (!$enrollment->stripe_subscription_id && $enrollment->stripe_schedule_id) {
            $schedule = $this->stripe->stripe('GET', 'subscription_schedules/'.$enrollment->stripe_schedule_id);
            $id = $schedule['subscription'] ?? $schedule['released_subscription'] ?? null;
            if (is_array($id)) $id = $id['id'] ?? null;
            if ($id) $enrollment = $this->sync($this->stripe->stripe('GET', 'subscriptions/'.$id));
        }
        if (!$enrollment->stripe_subscription_id) return;
        $subscription = $this->stripe->stripe('GET', 'subscriptions/'.$enrollment->stripe_subscription_id);
        $this->sync($subscription);
        $params = ['subscription' => $enrollment->stripe_subscription_id, 'status' => 'paid', 'limit' => 100];
        do {
            $invoices = $this->stripe->stripe('GET', 'invoices', $params);
            foreach ($invoices['data'] ?? [] as $invoice) $this->recordPaidInvoice($invoice, $subscription);
            $last = end($invoices['data']);
            if (!empty($invoices['has_more'])) {
                abort_unless($last && !empty($last['id']) && ($params['starting_after'] ?? null) !== $last['id'], 502);
                $params['starting_after'] = $last['id'];
            }
        } while (!empty($invoices['has_more']));
    }

    public function recordPaidInvoice(array $invoice, array $subscription): void
    {
        $enrollment = $this->sync($subscription);
        if (!$enrollment || ($invoice['status'] ?? null) !== 'paid' || (int) ($invoice['amount_paid'] ?? 0) === 0) return;
        $invoiceSubscription = $invoice['subscription'] ?? $invoice['parent']['subscription_details']['subscription'] ?? null;
        if (is_array($invoiceSubscription)) $invoiceSubscription = $invoiceSubscription['id'] ?? null;
        // Prior invoices were already verified before an annual plan change.
        // Their amount can differ from the new renewal price.
        if (RecurringPayment::where('stripe_invoice_id', $invoice['id'] ?? '')->where('recurring_enrollment_id', $enrollment->id)
            ->where('amount_minor', (int) $invoice['amount_paid'])->where('currency', strtolower($invoice['currency'] ?? ''))->exists()
            && $invoiceSubscription === $enrollment->stripe_subscription_id) return;
        abort_unless($invoiceSubscription === $enrollment->stripe_subscription_id && strtolower($invoice['currency'] ?? '') === $enrollment->currency
            && (int) $invoice['amount_paid'] === $enrollment->amount_minor && str_starts_with($invoice['id'] ?? '', 'in_'), 422, 'Unexpected Founders Circle invoice.');
        $lineStart = null;
        foreach ($invoice['lines']['data'] ?? [] as $line) {
            if (($line['type'] ?? null) === 'subscription' || ($line['parent']['type'] ?? null) === 'subscription_item_details') { $lineStart = $line['period']['start'] ?? null; if ($lineStart) break; }
        }
        $cycleStart = CarbonImmutable::createFromTimestampUTC($lineStart ?? $invoice['created'] ?? $invoice['status_transitions']['paid_at'] ?? time());
        $start = CarbonImmutable::instance($enrollment->starts_at)->utc();
        $step = 1;
        do { $end = $enrollment->interval === 'month' ? $start->addMonthsNoOverflow($step++) : $start->addYearsNoOverflow($step++); }
        while ($end->lessThanOrEqualTo($cycleStart->addSeconds($lineStart ? 0 : 60)));
        DB::transaction(function () use ($enrollment, $invoice, $subscription, $end) {
            $locked = RecurringEnrollment::lockForUpdate()->findOrFail($enrollment->id);
            RecurringPayment::firstOrCreate(['stripe_invoice_id' => $invoice['id']], [
                'recurring_enrollment_id' => $locked->id, 'amount_minor' => $invoice['amount_paid'],
                'currency' => $locked->currency, 'paid_at' => CarbonImmutable::createFromTimestampUTC($invoice['status_transitions']['paid_at'] ?? time()),
            ]);
            if (!$locked->period_ends_at || $end->greaterThan($locked->period_ends_at)) $locked->period_ends_at = $end;
            if (!$locked->cancel_requested && ($subscription['status'] ?? '') === 'active' && !in_array($locked->status, ['canceled', 'incomplete_expired'], true)) $locked->status = 'active';
            $locked->save();
            \App\Models\ScheduledMembershipChange::where('target_enrollment_id', $locked->id)->where('status', 'scheduled')->update(['status' => 'completed']);
        });
    }
}
