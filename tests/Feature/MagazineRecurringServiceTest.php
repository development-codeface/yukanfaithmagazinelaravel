<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\RecurringEnrollment;
use App\Models\RecurringPayment;
use App\Models\User;
use App\Services\MagazineRecurringService;
use App\Support\PackageSelection;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MagazineRecurringServiceTest extends TestCase
{
    public function test_print_checkout_stores_delivery_details_and_creates_a_setup_session(): void
    {
        $user = User::create(['name' => 'Print reader', 'email' => 'print@example.com', 'password' => 'password']);
        $plan = Plan::create(['name' => 'Print and Digital', 'price' => 24.17, 'duration' => 1, 'duration_type' => 'months']);
        $selected = PackageSelection::selected($plan, 'both', 24.17);
        $address = ['name' => 'Print reader', 'phone' => '12345678', 'line1' => '12 Main St', 'city' => 'Kochi', 'state' => 'Kerala', 'postal_code' => '682001', 'country' => 'India'];
        Http::fake(function ($request) {
            if (str_ends_with($request->url(), '/customers')) return Http::response(['id' => 'cus_print']);
            if (str_ends_with($request->url(), '/checkout/sessions')) return Http::response(['id' => 'cs_test_print', 'url' => 'https://checkout.stripe.com/test']);
            throw new \RuntimeException('Unexpected Stripe request: '.$request->url());
        });
        $session = app(MagazineRecurringService::class)->checkout($user, $selected, $address);
        $enrollment = RecurringEnrollment::firstOrFail();
        $this->assertSame('cs_test_print', $session['id']);
        $this->assertSame(2417, $enrollment->amount_minor);
        $this->assertSame($address, $enrollment->delivery_address);
        $this->assertSame('pending', $enrollment->status);
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/checkout/sessions') && $request['mode'] === 'setup');
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-14 12:00:00', 'UTC'));
        Schema::create('users', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->string('email'); $t->string('password'); $t->softDeletes(); $t->timestamps();
        });
        Schema::create('plans', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->decimal('price', 10, 2); $t->integer('duration'); $t->string('duration_type'); $t->timestamps();
        });
        (require database_path('migrations/2026_12_14_000002_create_recurring_enrollments_table.php'))->up();
        config(['services.stripe.secret' => 'sk_test', 'services.stripe.currency' => 'usd']);
    }

    private function enrollment(string $interval = 'month'): RecurringEnrollment
    {
        $user = User::create(['name' => 'Reader', 'email' => 'reader@example.com', 'password' => 'password']);
        $plan = Plan::create(['name' => 'Reader', 'price' => 4.99, 'duration' => 1, 'duration_type' => $interval === 'month' ? 'months' : 'years']);
        return RecurringEnrollment::create([
            'user_id' => $user->id, 'plan_id' => $plan->id, 'kind' => 'magazine', 'interval' => $interval,
            'delivery_type' => 'digital', 'amount_minor' => 499, 'currency' => 'usd', 'status' => 'trialing',
            'stripe_checkout_session_id' => 'cs_test_reader', 'stripe_schedule_id' => 'sub_sched_reader', 'stripe_subscription_id' => 'sub_reader',
            'starts_at' => \Carbon\CarbonImmutable::now('UTC'), 'trial_ends_at' => \Carbon\CarbonImmutable::now('UTC')->addDays(7), 'period_ends_at' => \Carbon\CarbonImmutable::now('UTC')->addDays(7),
        ]);
    }

    public function test_setup_schedule_has_seven_day_trial_and_renews_on_signup_date(): void
    {
        $enrollment = $this->enrollment();
        $enrollment->update(['status' => 'pending', 'stripe_schedule_id' => null, 'stripe_subscription_id' => null, 'starts_at' => null, 'trial_ends_at' => null, 'period_ends_at' => null]);
        $metadata = ['magazine_enrollment_id' => (string) $enrollment->id, 'user_id' => (string) $enrollment->user_id];
        Http::fake(function ($request) {
            if (str_ends_with($request->url(), '/setup_intents/seti_reader')) return Http::response(['status' => 'succeeded', 'customer' => 'cus_reader', 'payment_method' => 'pm_reader']);
            if (str_ends_with($request->url(), '/prices')) return Http::response(['id' => 'price_reader']);
            if (str_ends_with($request->url(), '/subscription_schedules')) return Http::response(['id' => 'sub_sched_reader', 'subscription' => 'sub_reader']);
            throw new \RuntimeException('Unexpected Stripe request: '.$request->url());
        });
        $session = ['id' => 'cs_test_reader', 'mode' => 'setup', 'status' => 'complete', 'customer' => 'cus_reader', 'setup_intent' => 'seti_reader', 'metadata' => $metadata];
        $service = app(MagazineRecurringService::class);
        $service->confirm($session);
        $service->confirm($session);
        $this->assertSame('trialing', $enrollment->fresh()->status);
        $this->assertSame(Carbon::parse('2026-12-14 12:00:00', 'UTC')->timestamp, $enrollment->fresh()->starts_at->timestamp);
        $this->assertSame('2026-12-21 12:00:00', $enrollment->fresh()->period_ends_at->format('Y-m-d H:i:s'));
        Http::assertSentCount(3);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/subscription_schedules')
            && $r['phases'][0]['trial_end'] === Carbon::parse('2026-12-21 12:00:00', 'UTC')->timestamp
            && $r['phases'][1]['end_date'] === Carbon::parse('2027-01-14 12:00:00', 'UTC')->timestamp);
    }

    public function test_paid_invoices_extend_access_to_original_billing_date_and_are_idempotent(): void
    {
        $e = $this->enrollment();
        $this->assertSame(Carbon::parse('2026-12-14 12:00:00', 'UTC')->timestamp, $e->fresh()->starts_at->timestamp);
        $subscription = ['id' => 'sub_reader', 'status' => 'active', 'metadata' => ['magazine_enrollment_id' => (string) $e->id, 'user_id' => (string) $e->user_id]];
        $service = app(MagazineRecurringService::class);
        $invoice = ['id' => 'in_first', 'subscription' => 'sub_reader', 'status' => 'paid', 'amount_paid' => 499, 'currency' => 'usd', 'created' => Carbon::parse('2026-12-21 12:00:00', 'UTC')->timestamp];
        $service->recordPaidInvoice($invoice, $subscription);
        $service->recordPaidInvoice($invoice, $subscription);
        $this->assertSame(1, RecurringPayment::count());
        $this->assertSame('active', $e->fresh()->status);
        $this->assertSame(Carbon::parse('2027-01-14 12:00:00', 'UTC')->timestamp, $e->fresh()->period_ends_at->timestamp);
        // Stripe can create an invoice just before the period starts; use the
        // subscription line's period rather than the creation timestamp.
        $invoice['id'] = 'in_second';
        $invoice['created'] = Carbon::parse('2027-01-14 11:59:59', 'UTC')->timestamp;
        $invoice['lines'] = ['data' => [['type' => 'subscription', 'period' => ['start' => Carbon::parse('2027-01-14 12:00:00', 'UTC')->timestamp]]]];
        $service->recordPaidInvoice($invoice, $subscription);
        $this->assertSame(2, RecurringPayment::count());
        $this->assertSame(Carbon::parse('2027-02-14 12:00:00', 'UTC')->timestamp, $e->fresh()->period_ends_at->timestamp);
        $service->recordPaidInvoice(['id' => 'in_first', 'subscription' => 'sub_reader', 'status' => 'paid', 'amount_paid' => 499, 'currency' => 'usd', 'created' => Carbon::parse('2026-12-21 12:00:00', 'UTC')->timestamp], $subscription);
        $this->assertSame(Carbon::parse('2027-02-14 12:00:00', 'UTC')->timestamp, $e->fresh()->period_ends_at->timestamp);
    }

    public function test_cancel_trial_immediately_and_paid_plan_at_paid_through_date(): void
    {
        $e = $this->enrollment();
        Http::fake(function ($r) {
            if (str_ends_with($r->url(), '/subscription_schedules/sub_sched_reader')) return Http::response(['status' => 'active']);
            if (str_ends_with($r->url(), '/subscription_schedules/sub_sched_reader/cancel')) return Http::response(['status' => 'canceled']);
            if (str_ends_with($r->url(), '/subscription_schedules/sub_sched_reader/release')) return Http::response(['status' => 'released']);
            if (str_ends_with($r->url(), '/subscriptions/sub_reader')) return Http::response(['id' => 'sub_reader', 'status' => 'active']);
            throw new \RuntimeException('Unexpected Stripe request: '.$r->url());
        });
        app(MagazineRecurringService::class)->cancel($e);
        $this->assertSame('canceled', $e->fresh()->status);
        $this->assertTrue($e->fresh()->cancel_requested);
        $e->update(['status' => 'active', 'cancel_requested' => false, 'trial_ends_at' => now()->subDay(), 'period_ends_at' => now()->addDays(20)]);
        app(MagazineRecurringService::class)->cancel($e->fresh());
        $this->assertSame('active', $e->fresh()->status);
        $this->assertTrue($e->fresh()->cancel_requested);
        Http::assertSent(fn ($r) => $r->method() === 'POST' && str_ends_with($r->url(), '/subscriptions/sub_reader')
            && $r['cancel_at'] === $e->fresh()->period_ends_at->timestamp);
    }

    public function test_canceled_unpaid_trial_can_purchase_a_new_plan_without_another_trial(): void
    {
        $old = $this->enrollment();
        $old->update(['status' => 'canceled', 'cancel_requested' => true]);
        $plan = Plan::create(['name' => 'Annual print', 'price' => 145, 'duration' => 1, 'duration_type' => 'years']);
        $selected = PackageSelection::selected($plan, 'both', 145);
        $address = ['name' => 'Reader', 'line1' => '12 Main St', 'city' => 'Kochi', 'state' => 'Kerala', 'postal_code' => '682001', 'country' => 'India'];
        Http::fake(['api.stripe.com/v1/checkout/sessions' => Http::response(['id' => 'cs_new', 'url' => 'https://checkout.stripe.test/new', 'mode' => 'subscription'])]);

        app(MagazineRecurringService::class)->checkout($old->user, $selected, $address);

        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/checkout/sessions') && $r['mode'] === 'subscription'
            && $r['line_items'][0]['price_data']['unit_amount'] === 14500
            && !isset($r['subscription_data']['trial_period_days']));
        $this->assertDatabaseHas('recurring_enrollments', ['user_id' => $old->user_id, 'plan_id' => $plan->id, 'status' => 'pending']);
    }

    public function test_canceled_paid_period_still_blocks_a_new_checkout(): void
    {
        $old = $this->enrollment();
        $old->update(['status' => 'canceled', 'cancel_requested' => true]);
        RecurringPayment::create(['recurring_enrollment_id' => $old->id, 'stripe_invoice_id' => 'in_paid', 'amount_minor' => 499, 'currency' => 'usd', 'paid_at' => now()]);
        $this->assertTrue(RecurringEnrollment::whereKey($old->id)->blockingNewCheckout()->exists());
    }

    public function test_canceled_founders_trial_does_not_block_paid_magazine_checkout(): void
    {
        $old = $this->enrollment();
        $old->update(['kind' => 'founders', 'plan_id' => null, 'delivery_type' => null,
            'status' => 'canceled', 'cancel_requested' => true]);
        $plan = Plan::create(['name' => 'Annual digital', 'price' => 49, 'duration' => 1, 'duration_type' => 'years']);
        $selected = PackageSelection::selected($plan, 'digital', 49);
        Http::fake(['api.stripe.com/v1/checkout/sessions' => Http::response(['id' => 'cs_digital', 'url' => 'https://checkout.stripe.test/new', 'mode' => 'subscription'])]);
        app(MagazineRecurringService::class)->checkout($old->user, $selected, []);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/checkout/sessions') && $r['mode'] === 'subscription'
            && $r['line_items'][0]['price_data']['unit_amount'] === 4900);
    }

    public function test_annual_invoice_and_failed_renewal_do_not_grant_unpaid_time(): void
    {
        $e = $this->enrollment('year');
        $subscription = ['id' => 'sub_reader', 'status' => 'active', 'metadata' => ['magazine_enrollment_id' => (string) $e->id, 'user_id' => (string) $e->user_id]];
        $service = app(MagazineRecurringService::class);
        $service->recordPaidInvoice(['id' => 'in_annual', 'subscription' => 'sub_reader', 'status' => 'paid', 'amount_paid' => 499, 'currency' => 'usd', 'created' => Carbon::parse('2026-12-21 12:00:00', 'UTC')->timestamp], $subscription);
        $this->assertSame(Carbon::parse('2027-12-14 12:00:00', 'UTC')->timestamp, $e->fresh()->period_ends_at->timestamp);
        $subscription['status'] = 'past_due';
        $service->sync($subscription);
        $this->assertSame('past_due', $e->fresh()->status);
        $this->assertSame(Carbon::parse('2027-12-14 12:00:00', 'UTC')->timestamp, $e->fresh()->period_ends_at->timestamp);
        $service->recordPaidInvoice(['id' => 'in_annual', 'subscription' => 'sub_reader', 'status' => 'paid', 'amount_paid' => 499, 'currency' => 'usd', 'created' => Carbon::parse('2026-12-21 12:00:00', 'UTC')->timestamp], $subscription);
        $this->assertSame('past_due', $e->fresh()->status);
    }

    public function test_month_end_schedule_returns_to_the_original_billing_day(): void
    {
        $this->travelTo(Carbon::parse('2027-01-31 12:00:00', 'UTC'));
        $e = $this->enrollment();
        $e->update(['status' => 'pending', 'stripe_schedule_id' => null, 'stripe_subscription_id' => null, 'starts_at' => null, 'trial_ends_at' => null, 'period_ends_at' => null]);
        $metadata = ['magazine_enrollment_id' => (string) $e->id, 'user_id' => (string) $e->user_id];
        Http::fake(function ($r) {
            if (str_ends_with($r->url(), '/setup_intents/seti_reader')) return Http::response(['status' => 'succeeded', 'customer' => 'cus_reader', 'payment_method' => 'pm_reader']);
            if (str_ends_with($r->url(), '/prices')) return Http::response(['id' => ($r['recurring']['interval'] === 'day' ? 'price_bridge' : 'price_reader')]);
            if (str_ends_with($r->url(), '/subscription_schedules')) return Http::response(['id' => 'sub_sched_reader', 'subscription' => 'sub_reader']);
            throw new \RuntimeException('Unexpected Stripe request: '.$r->url());
        });
        app(MagazineRecurringService::class)->confirm(['id' => 'cs_test_reader', 'mode' => 'setup', 'status' => 'complete', 'customer' => 'cus_reader', 'setup_intent' => 'seti_reader', 'metadata' => $metadata]);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/prices') && $r['recurring']['interval'] === 'day' && $r['recurring']['interval_count'] === 31);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/subscription_schedules') && count($r['phases']) === 4
            && $r['phases'][1]['end_date'] === Carbon::parse('2027-02-28 12:00:00', 'UTC')->timestamp
            && $r['phases'][2]['end_date'] === Carbon::parse('2027-03-31 12:00:00', 'UTC')->timestamp);
    }
}
