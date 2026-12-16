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
                ->where(fn ($query) => $query->whereIn('status', ['pending', 'trialing', 'active', 'past_due', 'unpaid', 'incomplete'])
                    ->orWhere(fn ($canceled) => $canceled->where('status', 'canceled')->where('cancel_requested', true)->where('period_ends_at', '>', now())))
                ->exists(), 422,
                'Cancel your Founders Circle subscription or checkout before choosing another plan.');
            $existing = RecurringEnrollment::where('user_id', $user->id)->where('kind', 'magazine')
                ->where(function ($query) {
                    $query->whereIn('status', ['pending', 'trialing', 'active', 'past_due', 'unpaid', 'incomplete'])
                        ->orWhere(function ($canceled) {
                            $canceled->where('status', 'canceled')->where(function ($period) {
                                $period->where('trial_ends_at', '>', now())->orWhere('period_ends_at', '>', now());
                            });
                        });
                })->first();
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
        DB::transaction(function () use ($enrollment) {
            $enrollment = RecurringEnrollment::lockForUpdate()->findOrFail($enrollment->id);
            if ($enrollment->cancel_requested) return;
            abort_unless($enrollment->kind === 'magazine', 422);
            if ($enrollment->status === 'pending' && !$enrollment->stripe_schedule_id) {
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
            abort_unless($enrollment->kind === 'magazine' && $enrollment->stripe_schedule_id && $enrollment->stripe_subscription_id, 422);
            $schedule = $this->stripe->stripe('GET', 'subscription_schedules/'.$enrollment->stripe_schedule_id);
            $trial = $enrollment->trial_ends_at && $enrollment->trial_ends_at->isFuture();
            if ($trial) {
                if (in_array($schedule['status'] ?? '', ['active', 'not_started'], true)) {
                    $this->stripe->stripe('POST', 'subscription_schedules/'.$enrollment->stripe_schedule_id.'/cancel', ['invoice_now' => 'false', 'prorate' => 'false'], 'magazine-cancel-trial-'.$enrollment->id);
                } elseif (($schedule['status'] ?? '') === 'released') {
                    $this->stripe->stripe('DELETE', 'subscriptions/'.$enrollment->stripe_subscription_id, ['invoice_now' => 'false', 'prorate' => 'false'], 'magazine-cancel-trial-'.$enrollment->id);
                } else abort_unless(($schedule['status'] ?? '') === 'canceled', 422);
                $enrollment->update(['status' => 'canceled', 'cancel_requested' => true]);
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
            if (!$locked->period_ends_at || $end->greaterThan($locked->period_ends_at)) $locked->period_ends_at = $end;
            if (!$locked->cancel_requested && ($subscription['status'] ?? null) === 'active'
                && !in_array($locked->status, ['canceled', 'unpaid', 'incomplete_expired'], true)) $locked->status = 'active';
            $locked->save();
        });
    }
}
