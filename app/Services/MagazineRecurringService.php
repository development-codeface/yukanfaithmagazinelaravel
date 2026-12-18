<?php

namespace App\Services;

use App\Models\Plan;
use App\Models\RecurringEnrollment;
use App\Models\RecurringPayment;
use App\Models\User;
use App\Support\RecurringBillingSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Stripe setup and subscription schedules for magazine plans. */
class MagazineRecurringService
{
    public function __construct(private TrialBillingService $stripe) {}

    public function checkout(User $user, Plan $plan, array $address): array
    {
        $interval = match (true) {
            $plan->duration_type === 'months' && (int) $plan->duration === 1 => 'month',
            $plan->duration_type === 'years' && (int) $plan->duration === 1 => 'year',
            $plan->duration_type === 'months' && (int) $plan->duration === 12 => 'year',
            default => null,
        };
        $type = $plan->selected_delivery_type;
        $amount = (int) round((float) $plan->price * 100);
        abort_unless($interval && in_array($type, ['digital', 'both'], true) && $amount > 0, 422, 'This plan is not available for recurring billing.');
        abort_if($type === 'both' && !$address, 422, 'A delivery address is required.');

        $enrollment = DB::transaction(function () use ($user, $plan, $address, $interval, $type, $amount) {
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            abort_if(RecurringEnrollment::where('user_id', $user->id)->where('kind', 'founders')
                ->blockingNewCheckout()
                ->exists(), 422,
                'Cancel your Founders Circle subscription or checkout before choosing another plan.');
            $existing = RecurringEnrollment::where('user_id', $user->id)->where('kind', 'magazine')
                ->blockingNewCheckout()->first();
            if ($existing) {
                abort_unless($existing->status === 'pending' && !$existing->cancel_requested
                    && (int) $existing->plan_id === (int) $plan->id && $existing->delivery_type === $type
                    && $existing->interval === $interval && $existing->amount_minor === $amount
                    && $existing->delivery_address === ($address ?: null), 422,
                    'You already have a magazine checkout or subscription. Cancel it before selecting another plan.');
                return $existing;
            }
            return RecurringEnrollment::create([
                'user_id' => $user->id, 'plan_id' => $plan->id, 'kind' => 'magazine', 'interval' => $interval,
                'delivery_type' => $type, 'delivery_address' => $address ?: null,
                'amount_minor' => $amount, 'currency' => strtolower(config('services.stripe.currency', 'usd')), 'status' => 'pending',
            ]);
        });

        if ($enrollment->stripe_checkout_session_id) {
            $session = $this->stripe->stripe('GET', 'checkout/sessions/'.$enrollment->stripe_checkout_session_id);
            if (($session['status'] ?? null) === 'open') return $session;
            if (($session['status'] ?? null) === 'complete') {
                $this->confirm($session);
                abort(422, 'Your magazine payment setup is already complete.');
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
            return app(ReturningSubscriberCheckout::class)->checkout($enrollment, $user, 'magazine_enrollment_id',
                route('user.subscribe.success').'?session_id={CHECKOUT_SESSION_ID}', route('user.subscribe.cancel'));
        }
        $metadata = ['magazine_enrollment_id' => (string) $enrollment->id, 'user_id' => (string) $user->id];
        $customer = $this->stripe->stripe('POST', 'customers', [
            'email' => $user->email, 'name' => $user->name, 'metadata' => $metadata,
        ], 'magazine-customer-'.$enrollment->id);
        $session = $this->stripe->stripe('POST', 'checkout/sessions', [
            'mode' => 'setup', 'customer' => $customer['id'], 'currency' => $enrollment->currency, 'payment_method_types' => ['card'],
            'success_url' => route('user.subscribe.success').'?session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => route('user.subscribe.cancel'), 'metadata' => $metadata,
        ], 'magazine-setup-'.$enrollment->id.'-'.$enrollment->checkout_attempt);
        $enrollment->update(['stripe_checkout_session_id' => $session['id']]);
        return $session;
    }

    public function confirm(array $session): RecurringEnrollment
    {
        if (($session['mode'] ?? '') === 'subscription') {
            return app(ReturningSubscriberCheckout::class)->confirm($session, 'magazine_enrollment_id', 'magazine');
        }
        abort_unless(($session['mode'] ?? null) === 'setup' && ($session['status'] ?? null) === 'complete', 422, 'Payment setup is incomplete.');
        // Persist the start separately, so a retry cannot move the billing anchor.
        DB::transaction(function () use ($session) {
            $enrollment = $this->lockedForSession($session);
            if (!$enrollment->starts_at) {
                $start = CarbonImmutable::now('UTC');
                $dates = RecurringBillingSchedule::forStart($start, $enrollment->interval);
                $enrollment->update(['starts_at' => $start, 'trial_ends_at' => $dates['trial_end'], 'period_ends_at' => $dates['trial_end']]);
            }
        });
        return DB::transaction(function () use ($session) {
            $enrollment = $this->lockedForSession($session);
            if ($enrollment->stripe_schedule_id) return $enrollment;
            abort_if($enrollment->cancel_requested || $enrollment->status !== 'pending', 422);
            $setupId = is_array($session['setup_intent'] ?? null) ? $session['setup_intent']['id'] : ($session['setup_intent'] ?? '');
            $customerId = is_array($session['customer'] ?? null) ? $session['customer']['id'] : ($session['customer'] ?? '');
            abort_unless(str_starts_with($setupId, 'seti_') && str_starts_with($customerId, 'cus_'), 422);
            $setup = $this->stripe->stripe('GET', 'setup_intents/'.$setupId);
            $paymentMethod = is_array($setup['payment_method'] ?? null) ? $setup['payment_method']['id'] : ($setup['payment_method'] ?? '');
            $setupCustomer = is_array($setup['customer'] ?? null) ? $setup['customer']['id'] : ($setup['customer'] ?? '');
            abort_unless(($setup['status'] ?? null) === 'succeeded' && $setupCustomer === $customerId && str_starts_with($paymentMethod, 'pm_'), 422);
            abort_if($enrollment->trial_ends_at->isPast(), 422, 'Please contact support to complete payment setup.');
            $name = ($enrollment->plan?->name ?? 'Magazine subscription').' - '.($enrollment->delivery_type === 'both' ? 'Print + Digital' : 'Digital');
            $price = $this->stripe->stripe('POST', 'prices', [
                'currency' => $enrollment->currency, 'unit_amount' => $enrollment->amount_minor,
                'recurring' => ['interval' => $enrollment->interval], 'product_data' => ['name' => $name],
            ], 'magazine-price-'.$enrollment->id);
            $item = [['price' => $price['id'], 'quantity' => 1]];
            $metadata = ['magazine_enrollment_id' => (string) $enrollment->id, 'user_id' => (string) $enrollment->user_id];
            $start = CarbonImmutable::instance($enrollment->starts_at)->utc();
            $firstRenewal = RecurringBillingSchedule::forStart($start, $enrollment->interval)['first_renewal'];
            $phases = [
                ['items' => $item, 'end_date' => $enrollment->trial_ends_at->timestamp, 'trial_end' => $enrollment->trial_ends_at->timestamp, 'metadata' => $metadata],
                ['items' => $item, 'end_date' => $firstRenewal->timestamp, 'billing_cycle_anchor' => 'phase_start', 'proration_behavior' => 'none', 'metadata' => $metadata],
            ];
            if ($enrollment->interval === 'month' && $start->day !== $firstRenewal->day) {
                $nextRenewal = $start->addMonthsNoOverflow(2);
                $days = (int) (($nextRenewal->timestamp - $firstRenewal->timestamp) / 86400);
                $bridge = $this->stripe->stripe('POST', 'prices', [
                    'currency' => $enrollment->currency, 'unit_amount' => $enrollment->amount_minor,
                    'recurring' => ['interval' => 'day', 'interval_count' => $days], 'product_data' => ['name' => $name.' - monthly renewal'],
                ], 'magazine-bridge-price-'.$enrollment->id);
                $phases[] = ['items' => [['price' => $bridge['id'], 'quantity' => 1]], 'end_date' => $nextRenewal->timestamp,
                    'billing_cycle_anchor' => 'phase_start', 'proration_behavior' => 'none', 'metadata' => $metadata];
            }
            $phases[] = ['items' => $item, 'iterations' => 1, 'billing_cycle_anchor' => 'phase_start', 'proration_behavior' => 'none', 'metadata' => $metadata];
            $schedule = $this->stripe->stripe('POST', 'subscription_schedules', [
                'customer' => $customerId, 'start_date' => 'now', 'end_behavior' => 'release',
                'default_settings' => ['default_payment_method' => $paymentMethod], 'metadata' => $metadata, 'phases' => $phases,
            ], 'magazine-schedule-'.$enrollment->id);
            $subscriptionId = is_array($schedule['subscription'] ?? null) ? $schedule['subscription']['id'] : ($schedule['subscription'] ?? null);
            abort_unless(str_starts_with($schedule['id'] ?? '', 'sub_sched_') && is_string($subscriptionId) && str_starts_with($subscriptionId, 'sub_'), 502);
            $enrollment->update(['stripe_schedule_id' => $schedule['id'], 'stripe_subscription_id' => $subscriptionId, 'status' => 'trialing']);
            return $enrollment->fresh();
        });
    }

    private function lockedForSession(array $session): RecurringEnrollment
    {
        $enrollment = RecurringEnrollment::lockForUpdate()->findOrFail($session['metadata']['magazine_enrollment_id'] ?? null);
        abort_unless($enrollment->kind === 'magazine' && (int) ($session['metadata']['user_id'] ?? 0) === (int) $enrollment->user_id
            && ($session['id'] ?? null) === $enrollment->stripe_checkout_session_id, 422);
        return $enrollment;
    }

    public function cancel(RecurringEnrollment $enrollment): void
    {
        // If finalization failed after creating a remote schedule, its ID may
        // not yet be saved locally. Recover and cancel that schedule before
        // acknowledging a customer's cancellation.
        if (\Illuminate\Support\Facades\Schema::hasTable('prepaid_magazine_changes')) {
            $change = \App\Models\PrepaidMagazineChange::where('target_enrollment_id', $enrollment->id)->where('status', 'paid')->first();
            if ($change) {
                $handled = DB::transaction(function () use ($enrollment, $change) {
                    RecurringEnrollment::lockForUpdate()->findOrFail($change->source_enrollment_id);
                    $change = \App\Models\PrepaidMagazineChange::lockForUpdate()->findOrFail($change->id);
                    $target = RecurringEnrollment::lockForUpdate()->findOrFail($enrollment->id);
                    if ($change->status !== 'paid') return false;
                    $target->update(['cancel_requested' => true]);
                    app(PrepaidMagazineChangeService::class)->process($change);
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
            if ($enrollment->kind === 'magazine' && $enrollment->status === 'prepaid' && $enrollment->period_ends_at?->isFuture()) {
                if ($enrollment->stripe_schedule_id) {
                    $schedule = $this->stripe->stripe('GET', 'subscription_schedules/'.$enrollment->stripe_schedule_id);
                    abort_unless(($schedule['id'] ?? '') === $enrollment->stripe_schedule_id, 422);
                    if (($schedule['status'] ?? '') === 'not_started') {
                        $this->stripe->stripe('POST', 'subscription_schedules/'.$enrollment->stripe_schedule_id.'/cancel',
                            ['invoice_now' => 'false', 'prorate' => 'false'], 'magazine-prepaid-cancel-'.$enrollment->id);
                    } else abort_unless(($schedule['status'] ?? '') === 'canceled', 422, 'Refresh your account before canceling renewal.');
                }
                $enrollment->update(['cancel_requested' => true]);
                return;
            }
            // A Stripe schedule update may have succeeded even when its response
            // was lost. Reconcile the pending change under the same enrollment
            // lock before deciding which subscription type to cancel.
            if (\Illuminate\Support\Facades\Schema::hasTable('founders_trial_changes')) {
                $change = \App\Models\FoundersTrialChange::where('recurring_enrollment_id', $enrollment->id)
                    ->where('status', 'pending')->first();
                if ($change) {
                    app(FoundersTrialChangeService::class)->process($change);
                    $enrollment->refresh();
                    if ($enrollment->kind === 'founders') {
                        app(FoundersCircleService::class)->cancel($enrollment);
                        return;
                    }
                }
            }
            abort_unless($enrollment->kind === 'magazine', 422);
            if ($enrollment->status === 'pending' && !$enrollment->stripe_subscription_id) {
                if ($enrollment->stripe_checkout_session_id) {
                    $session = $this->stripe->stripe('GET', 'checkout/sessions/'.$enrollment->stripe_checkout_session_id);
                    abort_if(($session['status'] ?? '') === 'complete', 422, 'Payment setup has completed. Refresh the page before canceling.');
                    if (($session['status'] ?? '') === 'open') {
                        $session = $this->stripe->stripe('POST', 'checkout/sessions/'.$enrollment->stripe_checkout_session_id.'/expire', [], 'magazine-expire-'.$enrollment->id.'-'.$enrollment->checkout_attempt);
                    }
                    abort_unless(($session['status'] ?? '') === 'expired', 422, 'Unable to close the pending checkout. Please try again.');
                }
                $enrollment->update(['status' => 'canceled', 'cancel_requested' => true]);
                return;
            }
            abort_unless($enrollment->kind === 'magazine' && $enrollment->stripe_subscription_id, 422);
            if (!$enrollment->stripe_schedule_id) {
                $this->stripe->stripe('POST', 'subscriptions/'.$enrollment->stripe_subscription_id,
                    ['cancel_at_period_end' => 'true'], 'magazine-cancel-paid-'.$enrollment->id);
                $enrollment->update(['cancel_requested' => true]);
                return;
            }
            $schedule = $this->stripe->stripe('GET', 'subscription_schedules/'.$enrollment->stripe_schedule_id);
            $trial = $enrollment->trial_ends_at && $enrollment->trial_ends_at->isFuture();
            if ($trial) {
                if (in_array($schedule['status'] ?? '', ['active', 'not_started'], true)) {
                    $this->stripe->stripe('POST', 'subscription_schedules/'.$enrollment->stripe_schedule_id.'/cancel', ['invoice_now' => 'false', 'prorate' => 'false'], 'magazine-cancel-trial-'.$enrollment->id);
                } elseif (($schedule['status'] ?? '') === 'released') {
                    $this->stripe->stripe('DELETE', 'subscriptions/'.$enrollment->stripe_subscription_id, ['invoice_now' => 'false', 'prorate' => 'false'], 'magazine-cancel-trial-'.$enrollment->id);
                } else abort_unless(($schedule['status'] ?? '') === 'canceled', 422);
                $enrollment->update(['status' => 'canceled', 'cancel_requested' => true]);
                \App\Models\RecurringTrialChange::where('recurring_enrollment_id', $enrollment->id)->where('status', 'pending')->update(['status' => 'failed']);
                return;
            }
            if (in_array($schedule['status'] ?? '', ['active', 'not_started'], true)) {
                $this->stripe->stripe('POST', 'subscription_schedules/'.$enrollment->stripe_schedule_id.'/release', [], 'magazine-release-'.$enrollment->id);
            } else abort_unless(in_array($schedule['status'] ?? '', ['released', 'completed'], true), 422);
            $stripeSubscription = $this->stripe->stripe('GET', 'subscriptions/'.$enrollment->stripe_subscription_id);
            if (($stripeSubscription['status'] ?? '') !== 'canceled') {
                // Set an explicit date: the first Stripe phase may end before its
                // natural one-month interval because the trial is included.
                if ($enrollment->period_ends_at && $enrollment->period_ends_at->isFuture()) {
                    $this->stripe->stripe('POST', 'subscriptions/'.$enrollment->stripe_subscription_id, [
                        'cancel_at' => $enrollment->period_ends_at->timestamp, 'proration_behavior' => 'none',
                    ], 'magazine-cancel-paid-'.$enrollment->id);
                } else {
                    $this->stripe->stripe('DELETE', 'subscriptions/'.$enrollment->stripe_subscription_id,
                        ['invoice_now' => 'false', 'prorate' => 'false'], 'magazine-cancel-unpaid-'.$enrollment->id);
                    $enrollment->status = 'canceled';
                }
            }
            $enrollment->cancel_requested = true;
            $enrollment->save();
        });
    }

    public function sync(array $subscription): ?RecurringEnrollment
    {
        $id = $subscription['metadata']['magazine_enrollment_id'] ?? null;
        if (!$id) return null;
        return DB::transaction(function () use ($id, $subscription) {
            $enrollment = RecurringEnrollment::lockForUpdate()->findOrFail($id);
            if (!$enrollment->stripe_subscription_id && $enrollment->stripe_schedule_id) {
                $schedule = $this->stripe->stripe('GET', 'subscription_schedules/'.$enrollment->stripe_schedule_id);
                $scheduledSubscription = $schedule['subscription'] ?? $schedule['released_subscription'] ?? null;
                if (is_array($scheduledSubscription)) $scheduledSubscription = $scheduledSubscription['id'] ?? null;
                abort_unless(($schedule['id'] ?? '') === $enrollment->stripe_schedule_id
                    && $scheduledSubscription === ($subscription['id'] ?? null)
                    && (int) ($schedule['metadata']['magazine_enrollment_id'] ?? 0) === (int) $enrollment->id
                    && (int) ($schedule['metadata']['user_id'] ?? 0) === (int) $enrollment->user_id, 422);
                $enrollment->update(['stripe_subscription_id' => $subscription['id']]);
            }
            abort_unless($enrollment->kind === 'magazine' && (int) ($subscription['metadata']['user_id'] ?? 0) === (int) $enrollment->user_id
                && $enrollment->stripe_subscription_id === ($subscription['id'] ?? null), 422);
            $status = $subscription['status'] ?? '';
            if (in_array($status, ['canceled', 'unpaid', 'incomplete_expired'], true)) {
                $enrollment->status = $status;
            } elseif ($status === 'trialing' && !$enrollment->cancel_requested) {
                $enrollment->status = 'trialing';
            } elseif ($status === 'past_due' && !$enrollment->cancel_requested) {
                $enrollment->status = 'past_due';
            }
            // Stripe may report active before the invoice is paid; only a paid
            // invoice can grant paid access or extend period_ends_at.
            if (!empty($subscription['cancel_at_period_end'])) $enrollment->cancel_requested = true;
            $enrollment->save();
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
        if (is_array($invoiceSubscription)) $invoiceSubscription = $invoiceSubscription['id'];
        // Historical invoices keep their original price after a plan upgrade.
        // Already recorded invoices have been verified when first processed.
        if (RecurringPayment::where('stripe_invoice_id', $invoice['id'] ?? '')->where('recurring_enrollment_id', $enrollment->id)
            ->where('amount_minor', (int) $invoice['amount_paid'])->where('currency', strtolower($invoice['currency'] ?? ''))->exists()
            && $invoiceSubscription === $enrollment->stripe_subscription_id) return;
        abort_unless($invoiceSubscription === $enrollment->stripe_subscription_id && strtolower($invoice['currency'] ?? '') === $enrollment->currency
            && (int) $invoice['amount_paid'] === $enrollment->amount_minor && str_starts_with($invoice['id'] ?? '', 'in_'), 422, 'Unexpected magazine invoice.');
        $lineStart = null;
        foreach ($invoice['lines']['data'] ?? [] as $line) {
            if (($line['type'] ?? null) === 'subscription' || ($line['parent']['type'] ?? null) === 'subscription_item_details') {
                $lineStart = $line['period']['start'] ?? null;
                if ($lineStart) break;
            }
        }
        // A subscription invoice line is a better cycle marker than the time
        // Stripe happened to create the invoice; the latter can precede the
        // renewal boundary by a few seconds.
        $cycleStart = CarbonImmutable::createFromTimestampUTC($lineStart ?? $invoice['created'] ?? $invoice['status_transitions']['paid_at'] ?? time());
        $start = CarbonImmutable::instance($enrollment->starts_at)->utc();
        // Compute the next signup-date anniversary from the invoice creation
        // date, so retries and out-of-order webhooks cannot shift the anchor.
        $step = 1;
        do {
            $end = $enrollment->interval === 'month' ? $start->addMonthsNoOverflow($step) : $start->addYearsNoOverflow($step);
            $step++;
        } while ($end->lessThanOrEqualTo($cycleStart->addSeconds($lineStart ? 0 : 60)));
        DB::transaction(function () use ($enrollment, $invoice, $subscription, $end) {
            $locked = RecurringEnrollment::lockForUpdate()->findOrFail($enrollment->id);
            RecurringPayment::firstOrCreate(['stripe_invoice_id' => $invoice['id']], [
                'recurring_enrollment_id' => $locked->id, 'amount_minor' => $invoice['amount_paid'],
                'currency' => $locked->currency, 'paid_at' => CarbonImmutable::createFromTimestampUTC($invoice['status_transitions']['paid_at'] ?? time()),
            ]);
            if (!$locked->period_ends_at || $end->greaterThan($locked->period_ends_at)) {
                $locked->period_ends_at = $end->setTimezone(config('app.timezone'));
            }
            if (!$locked->cancel_requested && ($subscription['status'] ?? null) === 'active'
                && !in_array($locked->status, ['canceled', 'incomplete_expired'], true)) $locked->status = 'active';
            $locked->save();
        });
    }
}
