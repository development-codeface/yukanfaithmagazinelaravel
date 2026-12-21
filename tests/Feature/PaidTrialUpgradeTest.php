<?php

namespace Tests\Feature;

use App\Models\FoundersCircleSetting;
use App\Models\PaidTrialUpgrade;
use App\Models\RecurringEnrollment;
use App\Models\User;
use App\Services\PaidTrialUpgradeService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PaidTrialUpgradeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(\Carbon\Carbon::parse('2026-10-27 12:00:00'));
        Schema::create('users', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('email'); $t->string('password'); $t->softDeletes(); $t->timestamps(); });
        Schema::create('plans', function (Blueprint $t) { $t->id(); $t->string('name'); $t->integer('status')->default(1); $t->boolean('is_trial')->default(false); $t->integer('duration'); $t->string('duration_type'); $t->decimal('digital_price', 10, 2)->nullable(); $t->decimal('both_price', 10, 2)->nullable(); $t->timestamps(); });
        (require database_path('migrations/2026_12_14_000002_create_recurring_enrollments_table.php'))->up();
        (require database_path('migrations/2026_12_16_000001_create_founders_circle_settings_table.php'))->up();
        (require database_path('migrations/2026_12_17_000001_create_recurring_trial_changes_table.php'))->up();
        (require database_path('migrations/2026_12_17_000004_create_founders_trial_changes_table.php'))->up();
        (require database_path('migrations/2026_12_18_000002_create_paid_trial_upgrades_table.php'))->up();
        (require database_path('migrations/2026_12_19_000004_add_stripe_token_to_paid_trial_upgrades.php'))->up();
        config(['services.stripe.secret' => 'sk_test']);
    }

    private function source(): array
    {
        $user = User::create(['name' => 'Reader', 'email' => 'reader@example.com', 'password' => 'secret']);
        FoundersCircleSetting::create(['monthly_amount_minor' => 1500, 'annual_amount_minor' => 14900, 'is_active' => true]);
        $start = now()->subDays(2); $trialEnd = $start->copy()->addDays(7);
        $source = RecurringEnrollment::create(['user_id' => $user->id, 'kind' => 'magazine', 'interval' => 'month',
            'delivery_type' => 'digital', 'amount_minor' => 499, 'currency' => 'usd', 'status' => 'trialing',
            'starts_at' => $start, 'trial_ends_at' => $trialEnd, 'period_ends_at' => $trialEnd,
            'stripe_subscription_id' => 'sub_old', 'stripe_schedule_id' => 'sub_sched_old']);
        return [$user, $source, $start, $trialEnd];
    }

    private function fakeStripe($start, $trialEnd, &$scheduleCanceled, &$sessionStatus, int $paidAmount = 14900): void
    {
        Http::fake(function ($request) use ($start, $trialEnd, &$scheduleCanceled, &$sessionStatus, $paidAmount) {
            $url = $request->url();
            if (str_ends_with($url, '/subscriptions/sub_old')) return Http::response(['id' => 'sub_old', 'customer' => 'cus_123', 'status' => 'trialing']);
            if (str_ends_with($url, '/subscription_schedules/sub_sched_old/cancel')) { $scheduleCanceled = true; return Http::response(['id' => 'sub_sched_old', 'status' => 'canceled']); }
            if (str_ends_with($url, '/subscription_schedules/sub_sched_old')) {
                if ($request->method() === 'POST') return Http::response(['id' => 'sub_sched_old', 'status' => 'active', 'end_behavior' => $request['end_behavior']]);
                return Http::response(['id' => 'sub_sched_old', 'status' => $scheduleCanceled ? 'canceled' : 'active', 'subscription' => 'sub_old',
                    'current_phase' => ['start_date' => $start->timestamp, 'end_date' => $trialEnd->timestamp],
                    'phases' => [['start_date' => $start->timestamp, 'end_date' => $trialEnd->timestamp, 'trial_end' => $trialEnd->timestamp, 'items' => [['price' => 'price_old']]],
                        ['start_date' => $trialEnd->timestamp, 'end_date' => $start->copy()->addMonthNoOverflow()->timestamp, 'items' => [['price' => 'price_old']]]]]);
            }
            if (str_ends_with($url, '/checkout/sessions/cs_new/expire')) { $sessionStatus = 'expired'; return Http::response(['status' => 'expired']); }
            if (str_ends_with($url, '/checkout/sessions/cs_new')) return Http::response(['id' => 'cs_new', 'status' => $sessionStatus]);
            if (str_ends_with($url, '/checkout/sessions')) return Http::response(['id' => 'cs_new', 'url' => 'https://checkout.stripe.test/session']);
            if (str_ends_with($url, '/payment_intents/pi_new')) return Http::response(['status' => 'succeeded', 'amount_received' => $paidAmount, 'currency' => 'usd', 'customer' => 'cus_123', 'payment_method' => 'pm_123']);
            if (str_ends_with($url, '/prices')) return Http::response(['id' => 'price_new']);
            if (str_ends_with($url, '/subscription_schedules')) return Http::response(['id' => 'sub_sched_new', 'status' => 'not_started']);
            return Http::response([], 500);
        });
    }

    public function test_immediate_payment_keeps_trial_start_and_records_one_payment(): void
    {
        [$user, $source, $start, $trialEnd] = $this->source(); $canceled = false; $status = 'open';
        $this->fakeStripe($start, $trialEnd, $canceled, $status);
        $service = app(PaidTrialUpgradeService::class);
        $change = $service->start($user, $source, 'founders', 'year', 14900);
        $service->checkout($change);
        $this->assertNotEmpty($change->stripe_idempotency_token);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/checkout/sessions')
            && $r->header('Idempotency-Key')[0] === 'paid-trial-checkout-'.$change->stripe_idempotency_token);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/subscription_schedules/sub_sched_old') && $r->method() === 'POST'
            && $r['end_behavior'] === 'cancel' && count($r['phases']) === 1);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/checkout/sessions') && $r['mode'] === 'payment'
            && $r['line_items'][0]['price_data']['unit_amount'] === 14900 && $r['expires_at'] <= $trialEnd->timestamp - 3600);
        $session = ['id' => 'cs_new', 'mode' => 'payment', 'status' => 'complete', 'payment_status' => 'paid', 'payment_intent' => 'pi_new', 'invoice' => 'in_new',
            'amount_total' => 14900, 'currency' => 'usd', 'metadata' => ['purchase_type' => 'paid_trial_upgrade', 'change_id' => $change->id,
                'user_id' => $user->id, 'source_enrollment_id' => $source->id]];
        $service->confirm($session); $service->confirm($session);
        $change->refresh(); $target = RecurringEnrollment::findOrFail($change->target_enrollment_id);
        $this->assertSame('completed', $change->status);
        $this->assertTrue($canceled);
        $this->assertSame('canceled', $source->fresh()->status);
        $this->assertFalse($user->activeMagazineEnrollments()->exists());
        $this->assertTrue($user->activeFoundersEnrollments()->exists());
        $this->assertSame('prepaid', $target->status);
        $this->assertSame($start->timestamp, $target->starts_at->timestamp);
        $this->assertSame($start->copy()->addYearNoOverflow()->timestamp, $target->period_ends_at->timestamp);
        $this->assertDatabaseCount('recurring_payments', 1);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/subscription_schedules') && $r['start_date'] === $start->copy()->addYearNoOverflow()->timestamp);
    }

    public function test_legacy_upgrade_scopes_guard_to_schedule_and_preserves_checkout_key(): void
    {
        [$user, $source, $start, $trialEnd] = $this->source(); $canceled = false; $status = 'open';
        $this->fakeStripe($start, $trialEnd, $canceled, $status);
        $service = app(PaidTrialUpgradeService::class);
        $change = $service->start($user, $source, 'founders', 'month', 1500);
        $change->update(['stripe_idempotency_token' => null]);
        $service->checkout($change);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/subscription_schedules/sub_sched_old') && $r->method() === 'POST'
            && $r->header('Idempotency-Key')[0] === 'paid-trial-guard-'.$change->id.'-sub_sched_old');
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/checkout/sessions')
            && $r->header('Idempotency-Key')[0] === 'paid-trial-checkout-'.$change->id);
    }

    public function test_abandoned_checkout_expires_then_restores_original_trial(): void
    {
        [$user, $source, $start, $trialEnd] = $this->source(); $canceled = false; $status = 'open';
        $this->fakeStripe($start, $trialEnd, $canceled, $status);
        $service = app(PaidTrialUpgradeService::class);
        $change = $service->start($user, $source, 'founders', 'month', 1500);
        $service->checkout($change);
        $service->abandon($user, $change);
        $this->assertSame('canceled', $change->fresh()->status);
        $this->assertSame('trialing', $source->fresh()->status);
        $this->assertSame('expired', $status);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/subscription_schedules/sub_sched_old') && $r->method() === 'POST'
            && $r['end_behavior'] === 'release' && count($r['phases']) === 2);
    }

    public function test_annual_digital_trial_can_choose_print_annual_with_original_anniversary(): void
    {
        [$user, $source, $start, $trialEnd] = $this->source(); $source->update(['interval' => 'year']);
        $plan = \App\Models\Plan::create(['name' => 'Print + Digital', 'status' => 1, 'duration' => 1, 'duration_type' => 'years', 'both_price' => 145]);
        $canceled = false; $status = 'open'; $this->fakeStripe($start, $trialEnd, $canceled, $status);
        $service = app(PaidTrialUpgradeService::class);
        $change = $service->start($user, $source, 'magazine', 'year', 14500, $plan, 'both', ['country' => 'US']);
        $this->assertSame($start->copy()->addYearNoOverflow()->timestamp, $change->ends_at->timestamp);
        $this->assertSame('both', $change->delivery_type);
        $this->assertSame(14500, $change->amount_minor);
    }

    public function test_founders_monthly_trial_can_buy_print_monthly_and_activate_it_immediately(): void
    {
        [$user, $source, $start, $trialEnd] = $this->source();
        $source->update(['kind' => 'founders', 'delivery_type' => null, 'amount_minor' => 1500]);
        $plan = \App\Models\Plan::create(['name' => 'Print + Digital', 'status' => 1, 'duration' => 1, 'duration_type' => 'months', 'both_price' => 24.17]);
        $canceled = false; $status = 'open';
        $this->fakeStripe($start, $trialEnd, $canceled, $status, 2417);
        $service = app(PaidTrialUpgradeService::class);
        $change = $service->start($user, $source, 'magazine', 'month', 2417, $plan, 'both', ['country' => 'US']);
        $service->checkout($change);
        $service->confirm(['id' => 'cs_new', 'mode' => 'payment', 'status' => 'complete', 'payment_status' => 'paid',
            'payment_intent' => 'pi_new', 'invoice' => 'in_new', 'amount_total' => 2417, 'currency' => 'usd',
            'metadata' => ['purchase_type' => 'paid_trial_upgrade', 'change_id' => $change->id,
                'user_id' => $user->id, 'source_enrollment_id' => $source->id]]);
        $target = RecurringEnrollment::findOrFail($change->fresh()->target_enrollment_id);
        $this->assertSame('canceled', $source->fresh()->status);
        $this->assertSame('magazine', $target->kind);
        $this->assertSame('both', $target->delivery_type);
        $this->assertSame('prepaid', $target->status);
        $this->assertSame($start->timestamp, $target->starts_at->timestamp);
        $this->assertSame($start->copy()->addMonthNoOverflow()->timestamp, $target->period_ends_at->timestamp);
        $this->assertTrue($user->activeMagazineEnrollments()->exists());
        $this->assertFalse($user->activeFoundersEnrollments()->exists());
    }

    public function test_print_monthly_trial_can_choose_founders_monthly_even_at_a_lower_price(): void
    {
        [$user, $source, $start, $trialEnd] = $this->source();
        $source->update(['delivery_type' => 'both', 'amount_minor' => 2417]);
        $canceled = false; $status = 'open'; $this->fakeStripe($start, $trialEnd, $canceled, $status);
        $change = app(PaidTrialUpgradeService::class)->start($user, $source, 'founders', 'month', 1500);
        $this->assertSame('founders', $change->kind);
        $this->assertSame(1500, $change->amount_minor);
    }

    public function test_annual_trial_can_choose_a_higher_priced_annual_founders_plan(): void
    {
        [$user, $source, $start, $trialEnd] = $this->source();
        $source->update(['interval' => 'year', 'amount_minor' => 4900]);
        $canceled = false; $status = 'open'; $this->fakeStripe($start, $trialEnd, $canceled, $status);
        $change = app(PaidTrialUpgradeService::class)->start($user, $source, 'founders', 'year', 14900);
        $this->assertSame('year', $change->interval);
        $this->assertSame(14900, $change->amount_minor);
    }

    public function test_canceling_founders_trial_expires_pending_upgrade_before_canceling_original(): void
    {
        [$user, $source, $start, $trialEnd] = $this->source();
        $source->update(['kind' => 'founders', 'delivery_type' => null, 'amount_minor' => 1500]);
        $plan = \App\Models\Plan::create(['name' => 'Digital', 'status' => 1, 'duration' => 1, 'duration_type' => 'months', 'digital_price' => 4.99]);
        $canceled = false; $status = 'open'; $this->fakeStripe($start, $trialEnd, $canceled, $status);
        $service = app(PaidTrialUpgradeService::class);
        $change = $service->start($user, $source, 'magazine', 'month', 499, $plan, 'digital');
        $service->checkout($change);
        app(\App\Services\FoundersCircleService::class)->cancel($source->fresh());
        $this->assertSame('expired', $status);
        $this->assertSame('canceled', $change->fresh()->status);
        $this->assertTrue($source->fresh()->cancel_requested);
        $this->assertTrue($canceled);
    }

    public function test_annual_trial_rejects_monthly_or_lower_priced_annual_plan(): void
    {
        [$user, $source] = $this->source();
        $source->update(['kind' => 'founders', 'delivery_type' => null, 'interval' => 'year', 'amount_minor' => 14900]);
        foreach ([['months', 499], ['years', 4900]] as [$durationType, $amount]) {
            $plan = \App\Models\Plan::create(['name' => 'Digital '.$durationType, 'status' => 1, 'duration' => 1,
                'duration_type' => $durationType, 'digital_price' => $amount / 100]);
            try {
                app(PaidTrialUpgradeService::class)->start($user, $source, 'magazine', $durationType === 'months' ? 'month' : 'year', $amount, $plan, 'digital');
                $this->fail('This annual change must be rejected.');
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
                $this->assertSame(422, $e->getStatusCode());
            }
        }
        $this->assertDatabaseCount('paid_trial_upgrades', 0);
    }

    public function test_checkout_with_lost_response_is_replayed_before_restoring_trial(): void
    {
        [$user, $source, $start, $trialEnd] = $this->source();
        $attempt = 0; $keys = []; $expired = false;
        Http::fake(function ($r) use ($start, $trialEnd, &$attempt, &$keys, &$expired) {
            $url = $r->url();
            if (str_ends_with($url, '/subscriptions/sub_old')) return Http::response(['customer' => 'cus_123', 'status' => 'trialing']);
            if (str_ends_with($url, '/subscription_schedules/sub_sched_old')) {
                if ($r->method() === 'POST') return Http::response(['id' => 'sub_sched_old', 'status' => 'active', 'end_behavior' => $r['end_behavior']]);
                return Http::response(['id' => 'sub_sched_old', 'status' => 'active', 'subscription' => 'sub_old',
                    'current_phase' => ['start_date' => $start->timestamp, 'end_date' => $trialEnd->timestamp],
                    'phases' => [['start_date' => $start->timestamp, 'end_date' => $trialEnd->timestamp, 'trial_end' => $trialEnd->timestamp, 'items' => [['price' => 'price_old']]]]]);
            }
            if (str_ends_with($url, '/checkout/sessions/cs_new/expire')) { $expired = true; return Http::response(['status' => 'expired']); }
            if (str_ends_with($url, '/checkout/sessions/cs_new')) return Http::response(['id' => 'cs_new', 'status' => 'open']);
            if (str_ends_with($url, '/checkout/sessions')) {
                $keys[] = [$r->header('Idempotency-Key')[0] ?? null, $r['expires_at']];
                return ++$attempt === 1 ? Http::response([], 500) : Http::response(['id' => 'cs_new', 'url' => 'https://checkout.stripe.test/session']);
            }
            return Http::response([], 500);
        });
        $service = app(PaidTrialUpgradeService::class);
        $change = $service->start($user, $source, 'founders', 'month', 1500);
        try { $service->checkout($change); $this->fail('Expected lost response.'); }
        catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) { $this->assertSame(502, $e->getStatusCode()); }
        $this->assertSame('guarding', $change->fresh()->status);
        $service->abandon($user, $change->fresh());
        $this->assertSame($keys[0], $keys[1]);
        $this->assertTrue($expired);
        $this->assertSame('canceled', $change->fresh()->status);
        $this->assertSame('trialing', $source->fresh()->status);
    }

    public function test_canceling_source_expires_checkout_before_canceling_trial(): void
    {
        [$user, $source, $start, $trialEnd] = $this->source(); $canceled = false; $status = 'open';
        $this->fakeStripe($start, $trialEnd, $canceled, $status);
        $service = app(PaidTrialUpgradeService::class);
        $change = $service->start($user, $source, 'founders', 'month', 1500);
        $service->checkout($change);
        app(\App\Services\MagazineRecurringService::class)->cancel($source);
        $this->assertSame('expired', $status);
        $this->assertSame('canceled', $change->fresh()->status);
        $this->assertSame('canceled', $source->fresh()->status);
        $this->assertTrue($canceled);
    }

    public function test_wrong_payment_amount_does_not_activate_upgrade(): void
    {
        [$user, $source, $start, $trialEnd] = $this->source(); $canceled = false; $status = 'open';
        $this->fakeStripe($start, $trialEnd, $canceled, $status);
        $service = app(PaidTrialUpgradeService::class);
        $change = $service->start($user, $source, 'founders', 'year', 14900);
        $service->checkout($change);
        $session = ['id' => 'cs_new', 'mode' => 'payment', 'status' => 'complete', 'payment_status' => 'paid', 'payment_intent' => 'pi_new', 'invoice' => 'in_new',
            'amount_total' => 100, 'currency' => 'usd', 'metadata' => ['purchase_type' => 'paid_trial_upgrade', 'change_id' => $change->id,
                'user_id' => $user->id, 'source_enrollment_id' => $source->id]];
        try { $service->confirm($session); $this->fail('Expected verification failure.'); }
        catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) { $this->assertSame(422, $e->getStatusCode()); }
        $this->assertSame('pending', $change->fresh()->status);
        $this->assertSame('trialing', $source->fresh()->status);
        $this->assertDatabaseCount('recurring_payments', 0);
        $this->assertFalse($canceled);
    }

    public function test_month_end_renewal_uses_bridge_to_preserve_signup_day(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2027-02-02 12:00:00'));
        [$user, $source, $start, $trialEnd] = $this->source(); $canceled = false; $status = 'open';
        $this->fakeStripe($start, $trialEnd, $canceled, $status, 1500);
        $service = app(PaidTrialUpgradeService::class);
        $change = $service->start($user, $source, 'founders', 'month', 1500);
        $service->checkout($change);
        $session = ['id' => 'cs_new', 'mode' => 'payment', 'status' => 'complete', 'payment_status' => 'paid', 'payment_intent' => 'pi_new', 'invoice' => 'in_new',
            'amount_total' => 1500, 'currency' => 'usd', 'metadata' => ['purchase_type' => 'paid_trial_upgrade', 'change_id' => $change->id,
                'user_id' => $user->id, 'source_enrollment_id' => $source->id]];
        $service->confirm($session);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/prices') && ($r['recurring']['interval'] ?? '') === 'day'
            && $r['recurring']['interval_count'] === 31);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/subscription_schedules')
            && $r['start_date'] === \Carbon\Carbon::parse('2027-02-28 12:00:00')->timestamp
            && $r['phases'][0]['end_date'] === \Carbon\Carbon::parse('2027-03-31 12:00:00')->timestamp);
    }

    public function test_cancel_after_lost_renewal_response_recovers_and_cancels_remote_schedule(): void
    {
        [$user, $source, $start, $trialEnd] = $this->source();
        $target = RecurringEnrollment::create(['user_id' => $user->id, 'kind' => 'founders', 'interval' => 'year', 'amount_minor' => 14900,
            'currency' => 'usd', 'status' => 'prepaid', 'starts_at' => $start, 'period_ends_at' => $start->copy()->addYearNoOverflow()]);
        $change = PaidTrialUpgrade::create(['user_id' => $user->id, 'source_enrollment_id' => $source->id, 'target_enrollment_id' => $target->id,
            'kind' => 'founders', 'interval' => 'year', 'amount_minor' => 14900, 'currency' => 'usd', 'starts_at' => $start,
            'ends_at' => $start->copy()->addYearNoOverflow(), 'trial_ends_at' => $trialEnd, 'original_phases' => [],
            'customer_id' => 'cus_123', 'payment_method_id' => 'pm_123', 'status' => 'paid']);
        $sourceCanceled = false; $renewalCanceled = false; $attempt = 0; $keys = [];
        Http::fake(function ($r) use (&$sourceCanceled, &$renewalCanceled, &$attempt, &$keys) {
            $url = $r->url();
            if (str_ends_with($url, '/subscription_schedules/sub_sched_old/cancel')) { $sourceCanceled = true; return Http::response(['id' => 'sub_sched_old', 'status' => 'canceled']); }
            if (str_ends_with($url, '/subscription_schedules/sub_sched_old')) return Http::response(['id' => 'sub_sched_old', 'status' => $sourceCanceled ? 'canceled' : 'active']);
            if (str_ends_with($url, '/prices')) return Http::response(['id' => 'price_new']);
            if (str_ends_with($url, '/subscription_schedules/sub_sched_new/cancel')) { $renewalCanceled = true; return Http::response(['id' => 'sub_sched_new', 'status' => 'canceled']); }
            if (str_ends_with($url, '/subscription_schedules/sub_sched_new')) return Http::response(['id' => 'sub_sched_new', 'status' => 'not_started']);
            if (str_ends_with($url, '/subscription_schedules')) {
                $keys[] = $r->header('Idempotency-Key')[0] ?? null;
                return ++$attempt === 1 ? Http::response([], 500) : Http::response(['id' => 'sub_sched_new', 'status' => 'not_started']);
            }
            return Http::response([], 500);
        });
        $service = app(PaidTrialUpgradeService::class);
        try { $service->process($change); $this->fail('Expected a lost renewal response.'); }
        catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) { $this->assertSame(502, $e->getStatusCode()); }
        $target->update(['cancel_requested' => true]);
        $service->process($change->fresh());
        $this->assertSame($keys[0], $keys[1]);
        $this->assertTrue($renewalCanceled);
        $this->assertSame('completed', $change->fresh()->status);
        $this->assertTrue($target->fresh()->cancel_requested);
    }
}
