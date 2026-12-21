<?php

namespace Tests\Feature;

use App\Models\FoundersCircleSetting;
use App\Models\RecurringEnrollment;
use App\Models\RecurringPayment;
use App\Models\User;
use App\Services\PrepaidFoundersChangeService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PrepaidFoundersChangeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(\Carbon\Carbon::parse('2026-10-27 12:00:00'));
        Schema::create('users', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('email'); $t->string('password'); $t->softDeletes(); $t->timestamps(); });
        Schema::create('plans', function (Blueprint $t) { $t->id(); });
        (require database_path('migrations/2026_12_14_000002_create_recurring_enrollments_table.php'))->up();
        (require database_path('migrations/2026_12_16_000001_create_founders_circle_settings_table.php'))->up();
        (require database_path('migrations/2026_12_17_000002_create_scheduled_membership_changes_table.php'))->up();
        (require database_path('migrations/2026_12_17_000003_create_prepaid_founders_changes_table.php'))->up();
        (require database_path('migrations/2026_12_17_000005_create_prepaid_magazine_changes_table.php'))->up();
        (require database_path('migrations/2026_12_20_000001_add_options_to_prepaid_membership_changes.php'))->up();
        config(['services.stripe.secret' => 'sk_test']);
    }

    public function test_canceled_monthly_magazine_can_prepaid_monthly_founders(): void
    {
        $user = User::create(['name' => 'Reader', 'email' => 'reader@example.com', 'password' => 'secret']);
        FoundersCircleSetting::create(['monthly_amount_minor' => 1500, 'annual_amount_minor' => 14900, 'is_active' => true]);
        $end = now()->addDays(8);
        $source = RecurringEnrollment::create(['user_id' => $user->id, 'kind' => 'magazine', 'interval' => 'month',
            'delivery_type' => 'both', 'amount_minor' => 2417, 'currency' => 'usd', 'status' => 'active',
            'cancel_requested' => true, 'stripe_subscription_id' => 'sub_source', 'period_ends_at' => $end]);
        RecurringPayment::create(['recurring_enrollment_id' => $source->id, 'stripe_invoice_id' => 'in_source', 'amount_minor' => 2417, 'currency' => 'usd', 'paid_at' => now()]);
        Http::fake(function ($request) {
            if (str_ends_with($request->url(), '/payment_intents/pi_paid')) return Http::response(['status' => 'succeeded', 'amount_received' => 1500, 'currency' => 'usd', 'customer' => 'cus_source', 'payment_method' => 'pm_saved']);
            if (str_ends_with($request->url(), '/prices')) return Http::response(['id' => 'price_monthly']);
            if (str_ends_with($request->url(), '/subscription_schedules')) return Http::response(['id' => 'sub_sched_future', 'status' => 'not_started']);
            return Http::response([], 500);
        });
        $service = app(PrepaidFoundersChangeService::class);
        $change = $service->start($user, $source, 1500, 'month');
        $change->update(['checkout_session_id' => 'cs_paid', 'customer_id' => 'cus_source']);
        $service->confirm(['id' => 'cs_paid', 'mode' => 'payment', 'status' => 'complete', 'payment_status' => 'paid',
            'amount_total' => 1500, 'currency' => 'usd', 'payment_intent' => 'pi_paid', 'invoice' => 'in_new',
            'metadata' => ['change_id' => $change->id, 'purchase_type' => 'prepaid_founders_change', 'user_id' => $user->id, 'source_enrollment_id' => $source->id]]);
        $target = RecurringEnrollment::findOrFail($change->fresh()->target_enrollment_id);
        $this->assertSame('month', $target->interval);
        $this->assertEquals($end->timestamp, $target->starts_at->timestamp);
        $this->assertEquals($end->copy()->addMonthNoOverflow()->timestamp, $target->period_ends_at->timestamp);
        $this->assertFalse($user->activeFoundersEnrollments()->exists());
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/prices') && $request['recurring']['interval'] === 'month');
    }

    public function test_monthly_founders_can_move_to_annual_founders(): void
    {
        $user = User::create(['name' => 'Reader', 'email' => 'reader@example.com', 'password' => 'secret']);
        FoundersCircleSetting::create(['monthly_amount_minor' => 1500, 'annual_amount_minor' => 14900, 'is_active' => true]);
        $source = RecurringEnrollment::create(['user_id' => $user->id, 'kind' => 'founders', 'interval' => 'month',
            'amount_minor' => 1500, 'currency' => 'usd', 'status' => 'active',
            'stripe_subscription_id' => 'sub_source', 'period_ends_at' => now()->addDays(8)]);
        RecurringPayment::create(['recurring_enrollment_id' => $source->id, 'stripe_invoice_id' => 'in_source', 'amount_minor' => 1500, 'currency' => 'usd', 'paid_at' => now()]);
        $change = app(PrepaidFoundersChangeService::class)->start($user, $source, 14900, 'year');
        $this->assertSame('year', $change->target_interval);
        $this->assertNotEmpty($change->stripe_idempotency_token);
    }

    public function test_monthly_founders_renewal_returns_to_the_original_day_after_february(): void
    {
        $user = User::create(['name' => 'Reader', 'email' => 'anchor@example.com', 'password' => 'secret']);
        $start = \Carbon\Carbon::parse('2027-01-31 12:00:00');
        $end = $start->copy()->addMonthNoOverflow();
        $source = RecurringEnrollment::create(['user_id' => $user->id, 'kind' => 'magazine', 'interval' => 'month', 'delivery_type' => 'digital',
            'amount_minor' => 499, 'currency' => 'usd', 'status' => 'active', 'stripe_subscription_id' => 'sub_source',
            'period_ends_at' => $start, 'cancel_requested' => true]);
        $target = RecurringEnrollment::create(['user_id' => $user->id, 'kind' => 'founders', 'interval' => 'month',
            'amount_minor' => 1500, 'currency' => 'usd', 'status' => 'prepaid', 'starts_at' => $start, 'period_ends_at' => $end]);
        $change = \App\Models\PrepaidFoundersChange::create(['user_id' => $user->id, 'source_enrollment_id' => $source->id,
            'target_enrollment_id' => $target->id, 'target_interval' => 'month', 'amount_minor' => 1500, 'currency' => 'usd',
            'status' => 'paid', 'starts_at' => $start, 'ends_at' => $end, 'customer_id' => 'cus_source', 'payment_method_id' => 'pm_saved']);
        Http::fake(function ($request) {
            if (str_ends_with($request->url(), '/prices')) return Http::response(['id' => $request['recurring']['interval'] === 'day' ? 'price_bridge' : 'price_monthly']);
            if (str_ends_with($request->url(), '/subscription_schedules')) return Http::response(['id' => 'sub_sched_future', 'status' => 'not_started']);
            return Http::response([], 500);
        });
        app(PrepaidFoundersChangeService::class)->process($change);
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/prices') && $request['recurring']['interval'] === 'day'
            && $request['recurring']['interval_count'] === 31 && $request['unit_amount'] === 1500);
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/subscription_schedules')
            && $request['start_date'] === $end->timestamp && $request['phases'][0]['items'][0]['price'] === 'price_bridge'
            && $request['phases'][0]['end_date'] === $start->copy()->addMonthsNoOverflow(2)->timestamp
            && $request['phases'][1]['items'][0]['price'] === 'price_monthly');
    }

    public function test_paid_annual_begins_after_monthly_and_renews_only_after_the_prepaid_year(): void
    {
        $user = User::create(['name' => 'Reader', 'email' => 'reader@example.com', 'password' => 'secret']);
        FoundersCircleSetting::create(['monthly_amount_minor' => 1500, 'annual_amount_minor' => 14900, 'is_active' => true]);
        $end = now()->addDays(12);
        $source = RecurringEnrollment::create(['user_id' => $user->id, 'kind' => 'magazine', 'interval' => 'month',
            'delivery_type' => 'digital', 'amount_minor' => 499, 'currency' => 'usd', 'status' => 'active',
            'stripe_subscription_id' => 'sub_source', 'period_ends_at' => $end]);
        RecurringPayment::create(['recurring_enrollment_id' => $source->id, 'stripe_invoice_id' => 'in_source',
            'amount_minor' => 499, 'currency' => 'usd', 'paid_at' => now()]);
        $service = app(PrepaidFoundersChangeService::class);
        $change = $service->start($user, $source, 14900);
        $change->update(['checkout_session_id' => 'cs_paid', 'customer_id' => 'cus_source']);
        $failFirstPrice = true;
        Http::fake(function ($request) use (&$failFirstPrice) {
            if (str_ends_with($request->url(), '/payment_intents/pi_paid')) return Http::response(['status' => 'succeeded', 'amount_received' => 14900, 'currency' => 'usd', 'customer' => 'cus_source', 'payment_method' => 'pm_saved']);
            if (str_ends_with($request->url(), '/prices')) {
                if ($failFirstPrice) { $failFirstPrice = false; return Http::response([], 500); }
                return Http::response(['id' => 'price_annual']);
            }
            if (str_ends_with($request->url(), '/subscription_schedules')) return Http::response(['id' => 'sub_sched_future', 'status' => 'not_started']);
            if (str_ends_with($request->url(), '/subscriptions/sub_source')) return Http::response(['id' => 'sub_source', 'status' => 'active']);
            return Http::response([], 500);
        });
        $session = ['id' => 'cs_paid', 'mode' => 'payment', 'status' => 'complete', 'payment_status' => 'paid',
            'amount_total' => 14900, 'currency' => 'usd', 'payment_intent' => 'pi_paid', 'invoice' => 'in_prepaid',
            'metadata' => ['change_id' => $change->id, 'purchase_type' => 'prepaid_founders_change', 'user_id' => $user->id, 'source_enrollment_id' => $source->id]];
        $tampered = $session; $tampered['amount_total'] = 1;
        try {
            $service->confirm($tampered);
            $this->fail('A mismatched payment must not enable a plan change.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
            $this->assertSame(422, $exception->getStatusCode());
        }
        $this->assertNull($change->fresh()->target_enrollment_id);
        try {
            $service->confirm($session);
            $this->fail('Stripe failure should leave the paid change available for retry.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
            $this->assertSame(502, $exception->getStatusCode());
        }
        $this->assertSame('paid', $change->fresh()->status);
        $this->assertFalse($source->fresh()->cancel_requested);
        $service->process($change->fresh());
        $result = $change->fresh();
        $this->assertSame('scheduled', $result->status);
        $target = RecurringEnrollment::findOrFail($result->target_enrollment_id);
        $this->assertSame($end->timestamp, $target->starts_at->timestamp);
        $this->assertSame($end->copy()->addYearNoOverflow()->timestamp, $target->period_ends_at->timestamp);
        $this->assertTrue($source->fresh()->cancel_requested);
        $this->assertSame(1, RecurringPayment::where('stripe_invoice_id', 'in_prepaid')->count());
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/subscription_schedules') && $r['start_date'] === $target->period_ends_at->timestamp
            && $r['phases'][0]['metadata']['founders_enrollment_id'] === (string) $target->id);
        $service->confirm($session);
        $this->assertSame(1, RecurringPayment::where('stripe_invoice_id', 'in_prepaid')->count());
    }

    public function test_recovery_stops_old_renewal_even_if_the_future_founders_renewal_is_canceled(): void
    {
        $user = User::create(['name' => 'Reader', 'email' => 'reader@example.com', 'password' => 'secret']);
        $end = now()->addDays(12);
        $source = RecurringEnrollment::create(['user_id' => $user->id, 'kind' => 'magazine', 'interval' => 'month',
            'delivery_type' => 'both', 'amount_minor' => 2417, 'currency' => 'usd', 'status' => 'active',
            'stripe_subscription_id' => 'sub_source', 'period_ends_at' => $end]);
        $target = RecurringEnrollment::create(['user_id' => $user->id, 'kind' => 'founders', 'interval' => 'year',
            'amount_minor' => 14900, 'currency' => 'usd', 'status' => 'prepaid', 'starts_at' => $end,
            'period_ends_at' => $end->copy()->addYearNoOverflow()]);
        RecurringPayment::create(['recurring_enrollment_id' => $target->id, 'stripe_invoice_id' => 'in_prepaid',
            'amount_minor' => 14900, 'currency' => 'usd', 'paid_at' => now()]);
        $change = \App\Models\PrepaidFoundersChange::create(['user_id' => $user->id, 'source_enrollment_id' => $source->id,
            'target_enrollment_id' => $target->id, 'amount_minor' => 14900, 'currency' => 'usd', 'status' => 'paid',
            'starts_at' => $end, 'ends_at' => $target->period_ends_at, 'customer_id' => 'cus_source', 'payment_method_id' => 'pm_saved']);
        Http::fake(function ($request) {
            if (str_ends_with($request->url(), '/prices')) return Http::response(['id' => 'price_future']);
            if (str_ends_with($request->url(), '/subscription_schedules')) return Http::response(['id' => 'sub_sched_future', 'status' => 'not_started']);
            if (str_ends_with($request->url(), '/subscription_schedules/sub_sched_future')) return Http::response(['id' => 'sub_sched_future', 'status' => 'not_started']);
            if (str_ends_with($request->url(), '/subscription_schedules/sub_sched_future/cancel')) return Http::response(['id' => 'sub_sched_future', 'status' => 'canceled']);
            return Http::response(['id' => 'sub_source', 'status' => 'active']);
        });
        app(\App\Services\FoundersCircleService::class)->cancel($target);
        app(PrepaidFoundersChangeService::class)->process($change);
        $this->assertTrue($source->fresh()->cancel_requested);
        $this->assertSame('scheduled', $change->fresh()->status);
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/subscription_schedules/sub_sched_future/cancel'));
        $this->assertFalse($user->activeFoundersEnrollments()->exists());
        $this->travel(13)->days();
        $this->assertTrue($user->activeFoundersEnrollments()->exists());
        $this->travel(1)->years();
        $this->assertFalse($user->activeFoundersEnrollments()->exists());
    }

    public function test_abandoned_checkout_can_be_canceled_but_a_completed_payment_cannot(): void
    {
        $user = User::create(['name' => 'Reader', 'email' => 'reader@example.com', 'password' => 'secret']);
        FoundersCircleSetting::create(['monthly_amount_minor' => 1500, 'annual_amount_minor' => 14900, 'is_active' => true]);
        $source = RecurringEnrollment::create(['user_id' => $user->id, 'kind' => 'magazine', 'interval' => 'month',
            'delivery_type' => 'digital', 'amount_minor' => 499, 'currency' => 'usd', 'status' => 'active',
            'stripe_subscription_id' => 'sub_source', 'period_ends_at' => now()->addDays(12)]);
        RecurringPayment::create(['recurring_enrollment_id' => $source->id, 'stripe_invoice_id' => 'in_source',
            'amount_minor' => 499, 'currency' => 'usd', 'paid_at' => now()]);
        $service = app(PrepaidFoundersChangeService::class);
        $change = $service->start($user, $source, 14900);
        $change->update(['checkout_session_id' => 'cs_open']);
        $complete = true;
        Http::fake(function ($request) use (&$complete) {
            if ($request->method() === 'GET') return Http::response(['id' => 'cs_open', 'status' => $complete ? 'complete' : 'open']);
            return Http::response(['id' => 'cs_open', 'status' => 'expired']);
        });
        try {
            $service->cancelPending($user, $change);
            $this->fail('Completed checkout must not be canceled.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
            $this->assertSame(422, $exception->getStatusCode());
        }
        $this->assertSame('pending', $change->fresh()->status);
        $complete = false;
        $service->cancelPending($user, $change);
        $this->assertSame('canceled', $change->fresh()->status);
        $this->assertNull($change->fresh()->checkout_session_id);
        $this->assertSame(2, $change->fresh()->checkout_attempt);
        $again = $service->start($user, $source, 14900);
        $this->assertSame($change->id, $again->id);
        $this->assertSame('pending', $again->status);
    }

    public function test_checkout_collects_full_annual_price_now_and_keeps_payment_method_for_renewal(): void
    {
        $user = User::create(['name' => 'Reader', 'email' => 'reader@example.com', 'password' => 'secret']);
        FoundersCircleSetting::create(['monthly_amount_minor' => 1500, 'annual_amount_minor' => 14900, 'is_active' => true]);
        $source = RecurringEnrollment::create(['user_id' => $user->id, 'kind' => 'magazine', 'interval' => 'month',
            'delivery_type' => 'digital', 'amount_minor' => 499, 'currency' => 'usd', 'status' => 'active',
            'stripe_subscription_id' => 'sub_source', 'period_ends_at' => now()->addDays(12)]);
        RecurringPayment::create(['recurring_enrollment_id' => $source->id, 'stripe_invoice_id' => 'in_source',
            'amount_minor' => 499, 'currency' => 'usd', 'paid_at' => now()]);
        Http::fake(function ($request) {
            if ($request->method() === 'GET') return Http::response(['id' => 'sub_source', 'customer' => 'cus_source']);
            return Http::response(['id' => 'cs_annual', 'url' => 'https://checkout.stripe.com/example']);
        });
        $service = app(PrepaidFoundersChangeService::class);
        $change = $service->start($user, $source, 14900);
        $session = $service->checkout($change);
        $this->assertSame('cs_annual', $session['id']);
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/checkout/sessions')
            && $request['mode'] === 'payment' && $request['customer'] === 'cus_source'
            && $request['payment_intent_data']['setup_future_usage'] === 'off_session'
            && $request['line_items'][0]['price_data']['unit_amount'] === 14900);
    }
}
