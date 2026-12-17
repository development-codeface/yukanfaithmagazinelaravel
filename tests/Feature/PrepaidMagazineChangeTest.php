<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\RecurringEnrollment;
use App\Models\RecurringPayment;
use App\Models\User;
use App\Services\PrepaidMagazineChangeService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PrepaidMagazineChangeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(\Carbon\Carbon::parse('2026-10-27 12:00:00', 'Asia/Kolkata'));
        Schema::create('users', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('email'); $t->string('password'); $t->softDeletes(); $t->timestamps(); });
        Schema::create('plans', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('offering_key'); $t->string('duration_type'); $t->integer('duration'); $t->decimal('both_price')->nullable(); $t->boolean('status'); $t->boolean('is_trial')->default(false); $t->timestamps(); });
        (require database_path('migrations/2026_12_14_000002_create_recurring_enrollments_table.php'))->up();
        (require database_path('migrations/2026_12_17_000002_create_scheduled_membership_changes_table.php'))->up();
        (require database_path('migrations/2026_12_17_000003_create_prepaid_founders_changes_table.php'))->up();
        (require database_path('migrations/2026_12_17_000005_create_prepaid_magazine_changes_table.php'))->up();
        config(['services.stripe.secret' => 'sk_test']);
    }

    public function test_zero_amount_payment_does_not_qualify_as_a_paid_month(): void
    {
        $user = User::create(['name' => 'Reader', 'email' => 'reader@example.com', 'password' => 'secret']);
        $monthly = Plan::create(['name' => 'Print', 'offering_key' => 'one', 'duration_type' => 'months', 'duration' => 1, 'both_price' => 24.17, 'status' => 1]);
        $annual = Plan::create(['name' => 'Print', 'offering_key' => 'one', 'duration_type' => 'years', 'duration' => 1, 'both_price' => 145, 'status' => 1]);
        $source = RecurringEnrollment::create(['user_id' => $user->id, 'plan_id' => $monthly->id, 'kind' => 'magazine', 'interval' => 'month',
            'delivery_type' => 'both', 'delivery_address' => ['line1' => '1 Main St'], 'amount_minor' => 2417, 'currency' => 'usd', 'status' => 'active',
            'stripe_subscription_id' => 'sub_source', 'period_ends_at' => now()->addDays(12)]);
        RecurringPayment::create(['recurring_enrollment_id' => $source->id, 'stripe_invoice_id' => 'in_zero', 'amount_minor' => 0, 'currency' => 'usd', 'paid_at' => now()]);
        try {
            app(PrepaidMagazineChangeService::class)->start($user, $source, $annual->id, 14500);
            $this->fail('An unpaid month must not qualify for annual prepayment.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
            $this->assertSame(422, $exception->getStatusCode());
        }
        $this->assertDatabaseCount('prepaid_magazine_changes', 0);
    }

    public function test_paid_annual_change_preserves_monthly_access_and_schedules_renewal_after_a_year(): void
    {
        $user = User::create(['name' => 'Reader', 'email' => 'reader@example.com', 'password' => 'secret']);
        $monthly = Plan::create(['name' => 'Print + Digital', 'offering_key' => 'one', 'duration_type' => 'months', 'duration' => 1, 'both_price' => 24.17, 'status' => 1]);
        $annual = Plan::create(['name' => 'Print + Digital', 'offering_key' => 'one', 'duration_type' => 'years', 'duration' => 1, 'both_price' => 145, 'status' => 1]);
        $end = now()->addDays(12);
        $source = RecurringEnrollment::create(['user_id' => $user->id, 'plan_id' => $monthly->id, 'kind' => 'magazine', 'interval' => 'month',
            'delivery_type' => 'both', 'delivery_address' => ['line1' => '1 Main St'], 'amount_minor' => 2417, 'currency' => 'usd', 'status' => 'active',
            'stripe_subscription_id' => 'sub_source', 'period_ends_at' => $end]);
        RecurringPayment::create(['recurring_enrollment_id' => $source->id, 'stripe_invoice_id' => 'in_source',
            'amount_minor' => 2417, 'currency' => 'usd', 'paid_at' => now()]);
        $service = app(PrepaidMagazineChangeService::class);
        $change = $service->start($user, $source, $annual->id, 14500);
        $change->update(['checkout_session_id' => 'cs_paid', 'customer_id' => 'cus_source']);
        Http::fake(function ($request) {
            if (str_ends_with($request->url(), '/payment_intents/pi_paid')) return Http::response(['status' => 'succeeded', 'amount_received' => 14500, 'currency' => 'usd', 'customer' => 'cus_source', 'payment_method' => 'pm_saved']);
            if (str_ends_with($request->url(), '/prices')) return Http::response(['id' => 'price_annual']);
            if (str_ends_with($request->url(), '/subscription_schedules')) return Http::response(['id' => 'sub_sched_future', 'status' => 'not_started']);
            if (str_ends_with($request->url(), '/subscriptions/sub_source')) return Http::response(['id' => 'sub_source', 'status' => 'active']);
            return Http::response([], 500);
        });
        $session = ['id' => 'cs_paid', 'mode' => 'payment', 'status' => 'complete', 'payment_status' => 'paid',
            'amount_total' => 14500, 'currency' => 'usd', 'payment_intent' => 'pi_paid', 'invoice' => 'in_prepaid',
            'metadata' => ['change_id' => $change->id, 'purchase_type' => 'prepaid_magazine_change', 'user_id' => $user->id, 'source_enrollment_id' => $source->id]];
        $service->confirm($session);
        $result = $change->fresh();
        $target = RecurringEnrollment::findOrFail($result->target_enrollment_id);
        $this->assertSame('scheduled', $result->status);
        $this->assertEquals($end->timestamp, $target->starts_at->timestamp);
        $this->assertEquals($end->copy()->addYearNoOverflow()->timestamp, $target->period_ends_at->timestamp);
        $this->assertSame(['line1' => '1 Main St'], $target->delivery_address);
        $this->assertTrue($source->fresh()->cancel_requested);
        $this->assertSame(1, RecurringPayment::where('stripe_invoice_id', 'in_prepaid')->count());
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/subscription_schedules') && $r['start_date'] === $target->period_ends_at->timestamp
            && $r['phases'][0]['metadata']['magazine_enrollment_id'] === (string) $target->id);
        $service->confirm($session);
        $this->assertSame(1, RecurringPayment::where('stripe_invoice_id', 'in_prepaid')->count());
        $this->assertFalse($user->activeMagazineEnrollments()->whereKey($target->id)->exists());
        $this->travel(13)->days();
        $this->assertTrue($user->activeMagazineEnrollments()->whereKey($target->id)->exists());
        $this->travel(1)->years();
        $this->assertFalse($user->activeMagazineEnrollments()->whereKey($target->id)->exists());
    }

    public function test_cancel_prepaid_renewal_keeps_paid_access_and_binding_future_subscription_is_verified(): void
    {
        $user = User::create(['name' => 'Reader', 'email' => 'reader@example.com', 'password' => 'secret']);
        $target = RecurringEnrollment::create(['user_id' => $user->id, 'kind' => 'magazine', 'interval' => 'year',
            'delivery_type' => 'both', 'delivery_address' => ['line1' => '1 Main'], 'amount_minor' => 14500,
            'currency' => 'usd', 'status' => 'prepaid', 'starts_at' => now()->addDay(),
            'period_ends_at' => now()->addYear(), 'stripe_schedule_id' => 'sub_sched_future']);
        $this->travel(2)->days();
        $this->assertFalse($user->activeMagazineEnrollments()->exists());
        RecurringPayment::create(['recurring_enrollment_id' => $target->id, 'stripe_invoice_id' => 'in_prepaid',
            'amount_minor' => 14500, 'currency' => 'usd', 'paid_at' => now()]);
        $this->assertTrue($user->activeMagazineEnrollments()->exists());
        Http::fake(function ($request) {
            if ($request->method() === 'GET') return Http::response(['id' => 'sub_sched_future', 'status' => 'not_started']);
            return Http::response(['id' => 'sub_sched_future', 'status' => 'canceled']);
        });
        app(\App\Services\MagazineRecurringService::class)->cancel($target);
        $this->assertTrue($target->fresh()->cancel_requested);
        $this->assertTrue($user->activeMagazineEnrollments()->exists());
        $this->travel(2)->years();
        $this->assertFalse($user->activeMagazineEnrollments()->exists());
    }

    public function test_change_rejects_unpaid_source_or_a_different_offering(): void
    {
        $user = User::create(['name' => 'Reader', 'email' => 'reader@example.com', 'password' => 'secret']);
        $monthly = Plan::create(['name' => 'Print + Digital', 'offering_key' => 'one', 'duration_type' => 'months', 'duration' => 1, 'both_price' => 24.17, 'status' => 1]);
        $annual = Plan::create(['name' => 'Print + Digital', 'offering_key' => 'one', 'duration_type' => 'years', 'duration' => 1, 'both_price' => 145, 'status' => 1]);
        $source = RecurringEnrollment::create(['user_id' => $user->id, 'plan_id' => $monthly->id, 'kind' => 'magazine', 'interval' => 'month',
            'delivery_type' => 'both', 'delivery_address' => ['line1' => '1 Main'], 'amount_minor' => 2417, 'currency' => 'usd', 'status' => 'active',
            'stripe_subscription_id' => 'sub_source', 'period_ends_at' => now()->addDays(10)]);
        $other = User::create(['name' => 'Other', 'email' => 'other@example.com', 'password' => 'secret']);
        try {
            app(PrepaidMagazineChangeService::class)->start($other, $source, $annual->id, 14500);
            $this->fail('A user may not change another customer’s subscription.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
        try {
            app(PrepaidMagazineChangeService::class)->start($user, $source, $annual->id, 14500);
            $this->fail('A monthly plan without a payment must not use the paid upgrade.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
            $this->assertSame(422, $exception->getStatusCode());
        }
        RecurringPayment::create(['recurring_enrollment_id' => $source->id, 'stripe_invoice_id' => 'in_source',
            'amount_minor' => 2417, 'currency' => 'usd', 'paid_at' => now()]);
        $annual->update(['offering_key' => 'different']);
        try {
            app(PrepaidMagazineChangeService::class)->start($user, $source, $annual->id, 14500);
            $this->fail('A different offering must not use the same-plan upgrade.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
            $this->assertSame(422, $exception->getStatusCode());
        }
    }

    public function test_canceled_prepaid_target_recovers_and_cancels_any_orphaned_schedule(): void
    {
        $user = User::create(['name' => 'Reader', 'email' => 'reader@example.com', 'password' => 'secret']);
        $plan = Plan::create(['name' => 'Print + Digital', 'offering_key' => 'one', 'duration_type' => 'years', 'duration' => 1, 'both_price' => 145, 'status' => 1]);
        $end = now()->addDays(10);
        $source = RecurringEnrollment::create(['user_id' => $user->id, 'kind' => 'magazine', 'interval' => 'month', 'delivery_type' => 'both',
            'amount_minor' => 2417, 'currency' => 'usd', 'status' => 'active', 'stripe_subscription_id' => 'sub_source', 'period_ends_at' => $end]);
        $target = RecurringEnrollment::create(['user_id' => $user->id, 'plan_id' => $plan->id, 'kind' => 'magazine', 'interval' => 'year',
            'delivery_type' => 'both', 'delivery_address' => ['line1' => '1 Main'], 'amount_minor' => 14500, 'currency' => 'usd',
            'status' => 'prepaid', 'starts_at' => $end, 'period_ends_at' => $end->copy()->addYearNoOverflow(), 'cancel_requested' => false]);
        $change = \App\Models\PrepaidMagazineChange::create(['user_id' => $user->id, 'source_enrollment_id' => $source->id,
            'target_enrollment_id' => $target->id, 'target_plan_id' => $plan->id, 'delivery_address' => ['line1' => '1 Main'],
            'amount_minor' => 14500, 'currency' => 'usd', 'status' => 'paid', 'starts_at' => $end,
            'ends_at' => $target->period_ends_at, 'customer_id' => 'cus_source', 'payment_method_id' => 'pm_saved']);
        $failed = true;
        Http::fake(function ($request) use (&$failed) {
            if ($failed) return Http::response([], 500);
            if (str_ends_with($request->url(), '/prices')) return Http::response(['id' => 'price_annual']);
            if (str_ends_with($request->url(), '/subscription_schedules')) return Http::response(['id' => 'sub_sched_future', 'status' => 'not_started']);
            if (str_ends_with($request->url(), '/subscription_schedules/sub_sched_future')) return Http::response(['id' => 'sub_sched_future', 'status' => 'not_started']);
            if (str_ends_with($request->url(), '/subscription_schedules/sub_sched_future/cancel')) return Http::response(['id' => 'sub_sched_future', 'status' => 'canceled']);
            if (str_ends_with($request->url(), '/subscriptions/sub_source')) return Http::response(['id' => 'sub_source', 'status' => 'active']);
            return Http::response([], 500);
        });
        try {
            app(\App\Services\MagazineRecurringService::class)->cancel($target);
            $this->fail('Cancellation must not be acknowledged while the remote schedule cannot be reconciled.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
            $this->assertSame(502, $exception->getStatusCode());
        }
        $this->assertFalse($target->fresh()->cancel_requested);
        $failed = false;
        app(\App\Services\MagazineRecurringService::class)->cancel($target);
        $this->assertTrue($source->fresh()->cancel_requested);
        $this->assertTrue($target->fresh()->cancel_requested);
        $this->assertSame('scheduled', $change->fresh()->status);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/subscription_schedules/sub_sched_future/cancel'));
    }

    public function test_successful_renewal_restores_unpaid_access_and_extends_one_year(): void
    {
        $user = User::create(['name' => 'Reader', 'email' => 'reader@example.com', 'password' => 'secret']);
        $target = RecurringEnrollment::create(['user_id' => $user->id, 'kind' => 'magazine', 'interval' => 'year', 'delivery_type' => 'both',
            'amount_minor' => 14500, 'currency' => 'usd', 'status' => 'unpaid', 'stripe_subscription_id' => 'sub_annual',
            'starts_at' => now()->subYear(), 'period_ends_at' => now()]);
        $subscription = ['id' => 'sub_annual', 'status' => 'active', 'metadata' => ['user_id' => $user->id, 'magazine_enrollment_id' => $target->id]];
        $invoice = ['id' => 'in_renewal', 'status' => 'paid', 'subscription' => 'sub_annual', 'amount_paid' => 14500, 'currency' => 'usd',
            'lines' => ['data' => [['type' => 'subscription', 'period' => ['start' => now()->timestamp]]]]];
        app(\App\Services\MagazineRecurringService::class)->recordPaidInvoice($invoice, $subscription);
        $this->assertSame('active', $target->fresh()->status);
        $this->assertEquals(now()->addYear()->timestamp, $target->fresh()->period_ends_at->timestamp);
        $this->assertTrue($user->activeMagazineEnrollments()->exists());
        $this->assertSame(1, RecurringPayment::where('stripe_invoice_id', 'in_renewal')->count());
    }

    public function test_late_recovery_does_not_claim_transition_succeeded_without_canceling_the_old_renewal(): void
    {
        $user = User::create(['name' => 'Reader', 'email' => 'reader@example.com', 'password' => 'secret']);
        $plan = Plan::create(['name' => 'Print + Digital', 'offering_key' => 'one', 'duration_type' => 'years', 'duration' => 1, 'both_price' => 145, 'status' => 1]);
        $end = now()->subMinute();
        $source = RecurringEnrollment::create(['user_id' => $user->id, 'kind' => 'magazine', 'interval' => 'month', 'delivery_type' => 'both',
            'amount_minor' => 2417, 'currency' => 'usd', 'status' => 'active', 'stripe_subscription_id' => 'sub_source', 'period_ends_at' => $end]);
        $target = RecurringEnrollment::create(['user_id' => $user->id, 'plan_id' => $plan->id, 'kind' => 'magazine', 'interval' => 'year',
            'delivery_type' => 'both', 'amount_minor' => 14500, 'currency' => 'usd', 'status' => 'prepaid', 'starts_at' => $end,
            'period_ends_at' => $end->copy()->addYear()]);
        $change = \App\Models\PrepaidMagazineChange::create(['user_id' => $user->id, 'source_enrollment_id' => $source->id,
            'target_enrollment_id' => $target->id, 'target_plan_id' => $plan->id, 'delivery_address' => ['line1' => '1 Main'],
            'amount_minor' => 14500, 'currency' => 'usd', 'status' => 'paid', 'starts_at' => $end,
            'ends_at' => $target->period_ends_at, 'customer_id' => 'cus_source', 'payment_method_id' => 'pm_saved']);
        Http::fake();
        try {
            app(PrepaidMagazineChangeService::class)->process($change);
            $this->fail('A late transition with unknown renewal status needs reconciliation.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
            $this->assertSame(409, $exception->getStatusCode());
        }
        $this->assertSame('paid', $change->fresh()->status);
        Http::assertNothingSent();
    }
}
