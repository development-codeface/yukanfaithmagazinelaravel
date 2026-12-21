<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\RecurringEnrollment;
use App\Models\RecurringPayment;
use App\Models\User;
use App\Services\AnnualMagazineUpgradeService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AnnualMagazineUpgradeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(\Carbon\Carbon::parse('2026-07-01 12:00:00', 'UTC'));
        Schema::create('users', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('email'); $t->string('password'); $t->softDeletes(); $t->timestamps(); });
        Schema::create('plans', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('duration_type'); $t->integer('duration'); $t->decimal('both_price')->nullable(); $t->decimal('digital_price')->nullable(); $t->boolean('status'); $t->boolean('is_trial')->default(false); $t->timestamps(); });
        (require database_path('migrations/2026_12_14_000002_create_recurring_enrollments_table.php'))->up();
        (require database_path('migrations/2026_12_17_000002_create_scheduled_membership_changes_table.php'))->up();
        (require database_path('migrations/2026_12_17_000003_create_prepaid_founders_changes_table.php'))->up();
        (require database_path('migrations/2026_12_17_000005_create_prepaid_magazine_changes_table.php'))->up();
        (require database_path('migrations/2026_12_18_000001_create_annual_magazine_upgrades_table.php'))->up();
        (require database_path('migrations/2026_12_20_000002_generalize_annual_magazine_upgrades.php'))->up();
        (require database_path('migrations/2026_12_16_000001_create_founders_circle_settings_table.php'))->up();
        config(['services.stripe.secret' => 'sk_test']);
    }

    private function fixture(): array
    {
        $user = User::create(['name' => 'Reader', 'email' => 'reader@example.com', 'password' => 'secret']);
        $plan = Plan::create(['name' => 'Print + Digital', 'duration_type' => 'years', 'duration' => 1, 'both_price' => 145, 'status' => 1]);
        $source = RecurringEnrollment::create(['user_id' => $user->id, 'kind' => 'magazine', 'interval' => 'year', 'delivery_type' => 'digital',
            'amount_minor' => 4900, 'currency' => 'usd', 'status' => 'active', 'stripe_subscription_id' => 'sub_annual',
            'starts_at' => now()->subMonths(6), 'period_ends_at' => now()->addMonths(6)]);
        RecurringPayment::create(['recurring_enrollment_id' => $source->id, 'stripe_invoice_id' => 'in_source', 'amount_minor' => 4900, 'currency' => 'usd', 'paid_at' => now()->subMonths(6)]);
        return [$user, $plan, $source];
    }

    public function test_prorated_upgrade_only_activates_after_verified_payment_and_preserves_period(): void
    {
        [$user, $plan, $source] = $this->fixture();
        $service = app(AnnualMagazineUpgradeService::class);
        $address = ['line1' => '1 Main'];
        $change = $service->prepare($user, $source, $plan, 14500, $address);
        $this->assertGreaterThan(4500, $change->amount_minor);
        $this->assertLessThan(5100, $change->amount_minor);
        $this->assertSame('digital', $source->fresh()->delivery_type);
        $change->update(['checkout_session_id' => 'cs_paid', 'customer_id' => 'cus_source']);
        $amount = $change->amount_minor;
        Http::fake(function ($request) use ($amount, $source) {
            if (str_ends_with($request->url(), '/payment_intents/pi_paid')) return Http::response(['status' => 'succeeded', 'amount_received' => $amount, 'currency' => 'usd', 'customer' => 'cus_source']);
            if (str_ends_with($request->url(), '/prices')) return Http::response(['id' => 'price_new']);
            if (str_ends_with($request->url(), '/subscriptions/sub_annual') && $request->method() === 'GET') return Http::response(['id' => 'sub_annual', 'status' => 'active', 'current_period_end' => $source->period_ends_at->timestamp, 'items' => ['data' => [['id' => 'si_old']]]]);
            if (str_ends_with($request->url(), '/subscriptions/sub_annual')) return Http::response(['id' => 'sub_annual', 'items' => ['data' => [['price' => ['id' => 'price_new']]]]]);
            return Http::response([], 500);
        });
        $session = ['id' => 'cs_paid', 'mode' => 'payment', 'status' => 'complete', 'payment_status' => 'paid',
            'amount_total' => $amount, 'currency' => 'usd', 'payment_intent' => 'pi_paid', 'invoice' => 'in_upgrade',
            'metadata' => ['upgrade_id' => $change->id, 'purchase_type' => 'annual_magazine_upgrade', 'user_id' => $user->id, 'enrollment_id' => $source->id]];
        $bad = $session;
        $bad['payment_status'] = 'unpaid';
        try { $service->confirm($bad); $this->fail('Unpaid checkout must not activate print access.'); }
        catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) { $this->assertSame(422, $e->getStatusCode()); }
        $this->assertSame('digital', $source->fresh()->delivery_type);
        $service->confirm($session);
        $this->assertSame('completed', $change->fresh()->status);
        $this->assertSame('both', $source->fresh()->delivery_type);
        $this->assertSame($address, $source->fresh()->delivery_address);
        $this->assertSame($change->period_end->timestamp, $source->fresh()->period_ends_at->timestamp);
        $this->assertSame(14500, $source->fresh()->amount_minor);
        $this->assertSame(1, RecurringPayment::where('stripe_invoice_id', 'in_upgrade')->count());
        $service->confirm($session);
        $this->assertSame(1, RecurringPayment::where('stripe_invoice_id', 'in_upgrade')->count());
    }

    public function test_cannot_upgrade_another_users_subscription_or_without_a_paid_invoice(): void
    {
        [$user, $plan, $source] = $this->fixture();
        $other = User::create(['name' => 'Other', 'email' => 'other@example.com', 'password' => 'secret']);
        try { app(AnnualMagazineUpgradeService::class)->prepare($other, $source, $plan, 14500, ['line1' => '1 Main']); $this->fail(); }
        catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) { $this->assertSame(403, $e->getStatusCode()); }
        RecurringPayment::query()->delete();
        try { app(AnnualMagazineUpgradeService::class)->prepare($user, $source, $plan, 14500, ['line1' => '1 Main']); $this->fail(); }
        catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) { $this->assertSame(422, $e->getStatusCode()); }
    }

    public function test_active_schedule_keeps_the_existing_end_date_when_price_changes(): void
    {
        [$user, $plan, $source] = $this->fixture();
        $source->update(['stripe_schedule_id' => 'sub_sched_annual']);
        $service = app(AnnualMagazineUpgradeService::class);
        $change = $service->prepare($user, $source, $plan, 14500, ['line1' => 'Main']);
        $change->update(['status' => 'paid']);
        $phase = ['start_date' => now()->subDays(20)->timestamp, 'end_date' => $source->period_ends_at->timestamp];
        Http::fake(function ($request) use ($source, $phase) {
            if (str_ends_with($request->url(), '/prices')) return Http::response(['id' => 'price_new']);
            if ($request->method() === 'GET' && str_ends_with($request->url(), '/subscription_schedules/sub_sched_annual')) return Http::response([
                'id' => 'sub_sched_annual', 'status' => 'active', 'subscription' => 'sub_annual', 'current_phase' => $phase,
                'phases' => [$phase + ['items' => [['price' => 'price_old', 'quantity' => 1]]]],
            ]);
            if ($request->method() === 'POST' && str_ends_with($request->url(), '/subscription_schedules/sub_sched_annual')) return Http::response([
                'id' => 'sub_sched_annual', 'phases' => [$phase + ['items' => [['price' => 'price_new']]]],
            ]);
            return Http::response([], 500);
        });
        $service->process($change);
        Http::assertSent(fn ($r) => $r->method() === 'POST' && str_ends_with($r->url(), '/subscription_schedules/sub_sched_annual')
            && (int) $r['phases'][0]['end_date'] === $phase['end_date'] && $r['proration_behavior'] === 'none');
        $this->assertSame('both', $source->fresh()->delivery_type);
        $this->assertSame($phase['end_date'], $source->fresh()->period_ends_at->timestamp);
    }

    public function test_cancel_resolves_an_unknown_checkout_before_expiring_it(): void
    {
        [$user, $plan, $source] = $this->fixture();
        $service = app(AnnualMagazineUpgradeService::class);
        $change = $service->prepare($user, $source, $plan, 14500, ['line1' => 'Main']);
        $change->update(['customer_id' => 'cus_source', 'checkout_expires_at' => now()->addMinutes(35)]);
        Http::fake(function ($request) {
            if (str_ends_with($request->url(), '/checkout/sessions')) return Http::response(['id' => 'cs_recovered', 'url' => 'https://example.com', 'status' => 'open']);
            if (str_ends_with($request->url(), '/checkout/sessions/cs_recovered/expire')) return Http::response(['id' => 'cs_recovered', 'status' => 'expired']);
            if (str_ends_with($request->url(), '/checkout/sessions/cs_recovered')) return Http::response(['id' => 'cs_recovered', 'status' => 'open']);
            return Http::response([], 500);
        });
        $service->cancelPending($user, $change);
        $this->assertSame('canceled', $change->fresh()->status);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/checkout/sessions/cs_recovered/expire'));
    }

    public function test_annual_founders_upgrade_preserves_a_canceled_renewal(): void
    {
        [$user, $plan, $source] = $this->fixture();
        $source->update(['cancel_requested' => true]);
        $service = app(AnnualMagazineUpgradeService::class);
        $change = $service->prepare($user, $source, null, 14900, [], 'founders', 'digital');
        $change->update(['status' => 'paid']);
        Http::fake(function ($request) use ($source) {
            if (str_ends_with($request->url(), '/prices')) return Http::response(['id' => 'price_founders']);
            if ($request->method() === 'GET' && str_ends_with($request->url(), '/subscriptions/sub_annual')) return Http::response([
                'id' => 'sub_annual', 'status' => 'active', 'cancel_at_period_end' => true,
                'current_period_end' => $source->period_ends_at->timestamp, 'items' => ['data' => [['id' => 'si_old']]],
            ]);
            if ($request->method() === 'POST' && str_ends_with($request->url(), '/subscriptions/sub_annual')) return Http::response([
                'id' => 'sub_annual', 'items' => ['data' => [['price' => 'price_founders']]],
            ]);
            return Http::response([], 500);
        });
        $service->process($change);
        $this->assertSame('founders', $source->fresh()->kind);
        $this->assertTrue($source->fresh()->cancel_requested);
        $this->assertSame(14900, $source->fresh()->amount_minor);
        Http::assertSent(fn ($r) => $r->method() === 'POST' && str_ends_with($r->url(), '/subscriptions/sub_annual')
            && $r['metadata']['founders_enrollment_id'] === (string) $source->id && $r['metadata']['magazine_enrollment_id'] === ''
            && !isset($r['cancel_at_period_end']) && !isset($r['cancel_at']) && $r['proration_behavior'] === 'none');
    }

    public function test_prepaid_annual_upgrade_changes_only_future_renewal_schedule(): void
    {
        [$user, $plan, $source] = $this->fixture();
        $source->update(['kind' => 'founders', 'amount_minor' => 10000, 'status' => 'prepaid',
            'stripe_subscription_id' => null, 'stripe_schedule_id' => 'sub_sched_future']);
        $service = app(AnnualMagazineUpgradeService::class);
        $change = $service->prepare($user, $source, $plan, 14500, ['line1' => 'Main'], 'magazine', 'both');
        $change->update(['status' => 'paid']);
        Http::fake(function ($request) use ($source) {
            if (str_ends_with($request->url(), '/prices')) return Http::response(['id' => 'price_new']);
            if ($request->method() === 'GET' && str_ends_with($request->url(), '/subscription_schedules/sub_sched_future')) return Http::response([
                'id' => 'sub_sched_future', 'status' => 'not_started',
                'phases' => [['start_date' => $source->period_ends_at->timestamp, 'items' => [['price' => 'price_old', 'quantity' => 1]]]],
            ]);
            if ($request->method() === 'POST' && str_ends_with($request->url(), '/subscription_schedules/sub_sched_future')) return Http::response([
                'id' => 'sub_sched_future', 'phases' => [['items' => [['price' => 'price_new']]]],
            ]);
            return Http::response([], 500);
        });
        $service->process($change);
        $this->assertSame('magazine', $source->fresh()->kind);
        $this->assertSame('both', $source->fresh()->delivery_type);
        $this->assertSame('prepaid', $source->fresh()->status);
        Http::assertSent(fn ($r) => $r->method() === 'POST' && str_ends_with($r->url(), '/subscription_schedules/sub_sched_future')
            && (int) $r['phases'][0]['start_date'] === $source->period_ends_at->timestamp
            && $r['metadata']['magazine_enrollment_id'] === (string) $source->id && $r['metadata']['founders_enrollment_id'] === '');
    }

    public function test_annual_upgrade_rejects_cheaper_or_same_price(): void
    {
        [$user, $plan, $source] = $this->fixture();
        $source->update(['kind' => 'founders', 'amount_minor' => 14900]);
        try {
            app(AnnualMagazineUpgradeService::class)->prepare($user, $source, $plan, 14500, ['line1' => 'Main'], 'magazine', 'both');
            $this->fail('A cheaper annual plan is not an upgrade.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(422, $e->getStatusCode());
        }
    }

    public function test_canceled_renewal_with_active_schedule_is_rejected_before_payment(): void
    {
        [$user, $plan, $source] = $this->fixture();
        $source->update(['stripe_schedule_id' => 'sub_sched_annual', 'cancel_requested' => true]);
        $service = app(AnnualMagazineUpgradeService::class);
        $change = $service->prepare($user, $source, $plan, 14500, ['line1' => 'Main']);
        Http::fake(function ($request) use ($source) {
            if (str_ends_with($request->url(), '/subscription_schedules/sub_sched_annual')) return Http::response([
                'id' => 'sub_sched_annual', 'status' => 'active', 'subscription' => 'sub_annual',
                'current_phase' => ['start_date' => now()->subDays(20)->timestamp, 'end_date' => $source->period_ends_at->timestamp],
            ]);
            if (str_ends_with($request->url(), '/subscriptions/sub_annual')) return Http::response([
                'id' => 'sub_annual', 'status' => 'active', 'cancel_at_period_end' => true, 'customer' => 'cus_source',
            ]);
            return Http::response([], 500);
        });
        try { $service->checkout($user, $change); $this->fail('Must not charge until Stripe state is consistent.'); }
        catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) { $this->assertSame(422, $e->getStatusCode()); }
        Http::assertNotSent(fn ($r) => str_ends_with($r->url(), '/checkout/sessions'));
    }

    public function test_checkout_for_canceled_annual_renewal_keeps_cancellation_and_uses_unique_retry_key(): void
    {
        [$user, $plan, $source] = $this->fixture();
        $source->update(['cancel_requested' => true]);
        $service = app(AnnualMagazineUpgradeService::class);
        $change = $service->prepare($user, $source, null, 14900, [], 'founders', 'digital');
        Http::fake(function ($request) use ($source) {
            if ($request->method() === 'GET' && str_ends_with($request->url(), '/subscriptions/sub_annual')) return Http::response([
                'id' => 'sub_annual', 'status' => 'active', 'cancel_at' => $source->period_ends_at->timestamp,
                'customer' => 'cus_source', 'current_period_end' => $source->period_ends_at->timestamp,
                'items' => ['data' => [['id' => 'si_old']]],
            ]);
            if ($request->method() === 'POST' && str_ends_with($request->url(), '/checkout/sessions')) return Http::response([
                'id' => 'cs_test_upgrade', 'url' => 'https://checkout.example/test', 'status' => 'open',
            ]);
            return Http::response([], 500);
        });
        $session = $service->checkout($user, $change);
        $this->assertSame('cs_test_upgrade', $session['id']);
        $this->assertSame('digital', $source->fresh()->delivery_type);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/checkout/sessions')
            && $r->header('Idempotency-Key')[0] === 'annual-upgrade-checkout-'.$change->idempotency_token
            && $r['line_items'][0]['price_data']['unit_amount'] === $change->amount_minor);
    }
}
