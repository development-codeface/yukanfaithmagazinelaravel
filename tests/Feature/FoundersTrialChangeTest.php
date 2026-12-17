<?php

namespace Tests\Feature;

use App\Models\FoundersCircleSetting;
use App\Models\FoundersTrialChange;
use App\Models\RecurringEnrollment;
use App\Models\User;
use App\Services\FoundersTrialChangeService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class FoundersTrialChangeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(\Carbon\Carbon::parse('2026-10-27 12:00:00'));
        Schema::create('users', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('email'); $t->string('password'); $t->softDeletes(); $t->timestamps(); });
        Schema::create('plans', function (Blueprint $t) { $t->id(); });
        (require database_path('migrations/2026_12_14_000002_create_recurring_enrollments_table.php'))->up();
        (require database_path('migrations/2026_12_16_000001_create_founders_circle_settings_table.php'))->up();
        (require database_path('migrations/2026_12_17_000001_create_recurring_trial_changes_table.php'))->up();
        (require database_path('migrations/2026_12_17_000004_create_founders_trial_changes_table.php'))->up();
        config(['services.stripe.secret' => 'sk_test']);
    }

    public function test_original_checkout_return_accepts_only_its_owner_after_conversion(): void
    {
        $user = User::create(['name' => 'Reader', 'email' => 'reader@example.com', 'password' => 'secret']);
        $other = User::create(['name' => 'Other', 'email' => 'other@example.com', 'password' => 'secret']);
        $enrollment = RecurringEnrollment::create(['user_id' => $user->id, 'kind' => 'founders', 'interval' => 'month',
            'amount_minor' => 1500, 'currency' => 'usd', 'status' => 'trialing', 'stripe_checkout_session_id' => 'cs_trial_original']);
        FoundersTrialChange::create(['recurring_enrollment_id' => $enrollment->id, 'interval' => 'month', 'amount_minor' => 1500, 'status' => 'completed']);
        Http::fake(['*' => Http::response(['id' => 'cs_trial_original', 'metadata' => ['user_id' => (string) $user->id]])]);
        $controller = app(\App\Http\Controllers\MagazineRecurringController::class);
        $request = \Illuminate\Http\Request::create('/user/magazine-subscription/success', 'GET', ['session_id' => 'cs_trial_original']);
        $request->setUserResolver(fn () => $user);
        $response = $controller->success($request, app(\App\Services\TrialBillingService::class), app(\App\Services\MagazineRecurringService::class));
        $this->assertSame(route('user.subscriptions'), $response->getTargetUrl());
        $request->setUserResolver(fn () => $other);
        try {
            $controller->success($request, app(\App\Services\TrialBillingService::class), app(\App\Services\MagazineRecurringService::class));
            $this->fail('Another user must not access the checkout return.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
    }

    public function test_trial_switch_preserves_trial_and_recovers_after_stripe_response_is_lost(): void
    {
        $user = User::create(['name' => 'Reader', 'email' => 'reader@example.com', 'password' => 'secret']);
        FoundersCircleSetting::create(['monthly_amount_minor' => 1500, 'annual_amount_minor' => 14900, 'is_active' => true]);
        $start = now()->subDays(2); $trialEnd = $start->copy()->addDays(7);
        $source = RecurringEnrollment::create(['user_id' => $user->id, 'kind' => 'magazine', 'interval' => 'month',
            'delivery_type' => 'both', 'amount_minor' => 2417, 'currency' => 'usd', 'status' => 'trialing',
            'starts_at' => $start, 'trial_ends_at' => $trialEnd, 'period_ends_at' => $trialEnd,
            'stripe_subscription_id' => 'sub_source', 'stripe_schedule_id' => 'sub_sched_source']);
        $updated = false;
        Http::fake(function ($request) use (&$updated, $start, $trialEnd) {
            if (str_ends_with($request->url(), '/prices')) return Http::response(['id' => 'price_founders']);
            if ($request->method() === 'GET') return Http::response(['id' => 'sub_sched_source', 'status' => 'active', 'subscription' => 'sub_source',
                'current_phase' => ['start_date' => $start->timestamp, 'end_date' => $trialEnd->timestamp],
                'phases' => [['start_date' => $start->timestamp, 'items' => [['price' => $updated ? 'price_founders' : 'price_old']]]]]);
            $updated = true;
            return Http::response([], 500); // Stripe accepted the update but the response was lost.
        });
        $service = app(FoundersTrialChangeService::class);
        try { $service->start($user, $source, 'year', 14900); $this->fail('Expected a Stripe failure.'); }
        catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) { $this->assertSame(502, $exception->getStatusCode()); }
        $change = FoundersTrialChange::firstOrFail();
        $this->assertSame('pending', $change->status);
        $this->assertSame('magazine', $source->fresh()->kind);
        $service->process($change);
        $source->refresh();
        $this->assertSame('completed', $change->fresh()->status);
        $this->assertSame('founders', $source->kind);
        $this->assertSame('year', $source->interval);
        $this->assertSame(14900, $source->amount_minor);
        $this->assertSame($trialEnd->timestamp, $source->trial_ends_at->timestamp);
        $this->assertTrue($user->activeFoundersEnrollments()->exists());
        Http::assertSent(function ($request) use ($start, $trialEnd, $source) {
            if ($request->method() !== 'POST' || !str_ends_with($request->url(), '/subscription_schedules/sub_sched_source')) return false;
            $phases = $request['phases'];
            return $phases[0]['trial_end'] === $trialEnd->timestamp
                && $phases[1]['end_date'] === $start->copy()->addYearNoOverflow()->timestamp
                && $phases[0]['metadata']['magazine_enrollment_id'] === ''
                && $phases[0]['metadata']['founders_enrollment_id'] === (string) $source->id;
        });
    }

    public function test_trial_switch_rejects_another_user_and_stale_price_before_contacting_stripe(): void
    {
        $user = User::create(['name' => 'Reader', 'email' => 'reader@example.com', 'password' => 'secret']);
        $other = User::create(['name' => 'Other', 'email' => 'other@example.com', 'password' => 'secret']);
        FoundersCircleSetting::create(['monthly_amount_minor' => 1500, 'annual_amount_minor' => 14900, 'is_active' => true]);
        $source = RecurringEnrollment::create(['user_id' => $user->id, 'kind' => 'magazine', 'interval' => 'month',
            'delivery_type' => 'digital', 'amount_minor' => 499, 'currency' => 'usd', 'status' => 'trialing',
            'starts_at' => now(), 'trial_ends_at' => now()->addDays(7), 'stripe_subscription_id' => 'sub_source',
            'stripe_schedule_id' => 'sub_sched_source']);
        Http::fake();
        $service = app(FoundersTrialChangeService::class);
        foreach ([[$other, 1500, 403], [$user, 1400, 422]] as [$actor, $amount, $status]) {
            try {
                $service->start($actor, $source, 'month', $amount);
                $this->fail('Expected the change to be rejected.');
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
                $this->assertSame($status, $exception->getStatusCode());
            }
        }
        Http::assertNothingSent();
        $this->assertSame('magazine', $source->fresh()->kind);
    }

    public function test_trial_cancellation_recovers_a_lost_change_response_then_cancels_founders_schedule(): void
    {
        $user = User::create(['name' => 'Reader', 'email' => 'reader@example.com', 'password' => 'secret']);
        FoundersCircleSetting::create(['monthly_amount_minor' => 1500, 'annual_amount_minor' => 14900, 'is_active' => true]);
        $start = now()->subDays(2); $trialEnd = $start->copy()->addDays(7);
        $source = RecurringEnrollment::create(['user_id' => $user->id, 'kind' => 'magazine', 'interval' => 'month',
            'delivery_type' => 'digital', 'amount_minor' => 499, 'currency' => 'usd', 'status' => 'trialing',
            'starts_at' => $start, 'trial_ends_at' => $trialEnd, 'period_ends_at' => $trialEnd,
            'stripe_subscription_id' => 'sub_source', 'stripe_schedule_id' => 'sub_sched_source']);
        $updated = false;
        Http::fake(function ($request) use (&$updated, $start, $trialEnd) {
            if (str_ends_with($request->url(), '/prices')) return Http::response(['id' => 'price_founders']);
            if (str_ends_with($request->url(), '/subscription_schedules/sub_sched_source/cancel')) return Http::response(['id' => 'sub_sched_source', 'status' => 'canceled']);
            if ($request->method() === 'GET') return Http::response(['id' => 'sub_sched_source', 'status' => 'active', 'subscription' => 'sub_source',
                'current_phase' => ['start_date' => $start->timestamp, 'end_date' => $trialEnd->timestamp],
                'phases' => [['start_date' => $start->timestamp, 'items' => [['price' => $updated ? 'price_founders' : 'price_old']]]]]);
            $updated = true;
            return Http::response([], 500);
        });
        try { app(FoundersTrialChangeService::class)->start($user, $source, 'month', 1500); $this->fail('Expected a Stripe failure.'); }
        catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) { $this->assertSame(502, $exception->getStatusCode()); }
        app(\App\Services\MagazineRecurringService::class)->cancel($source);
        $this->assertSame('completed', FoundersTrialChange::firstOrFail()->status);
        $this->assertSame('founders', $source->fresh()->kind);
        $this->assertSame('canceled', $source->fresh()->status);
        $this->assertTrue($source->fresh()->cancel_requested);
        Http::assertSent(fn ($request) => $request->method() === 'POST' && str_ends_with($request->url(), '/subscription_schedules/sub_sched_source/cancel'));
    }
}
