<?php

namespace Tests\Feature;

use App\Models\{Article, MagazineIssue, MagazinePurchase, Plan, Subscription, User};
use App\Support\{PackageSelection, RegistrationTrial};
use GuzzleHttp\{Client, HandlerStack};
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Schema};
use Tests\TestCase;

class MembershipFlowTest extends TestCase
{
    public function test_founders_monthly_trial_displays_other_plan_upgrade_options(): void
    {
        (require database_path('migrations/2026_12_14_000002_create_recurring_enrollments_table.php'))->up();
        $user = $this->user();
        $monthly = $this->plan();
        $monthly->update(['offering_key' => 'digital-options', 'digital_price' => 4.99, 'both_price' => 24.17]);
        $annual = Plan::create(['name' => 'Annual', 'offering_key' => 'annual-options', 'duration' => 1,
            'duration_type' => 'years', 'price' => 49, 'digital_price' => 49, 'both_price' => 145, 'status' => 1]);
        $source = \App\Models\RecurringEnrollment::create(['user_id' => $user->id, 'kind' => 'founders', 'interval' => 'month',
            'amount_minor' => 1500, 'currency' => 'usd', 'status' => 'trialing', 'stripe_subscription_id' => 'sub_founders_trial',
            'stripe_schedule_id' => 'sub_sched_founders_trial', 'starts_at' => now()->subDay(),
            'trial_ends_at' => now()->addDays(6), 'period_ends_at' => now()->addDays(6)]);
        $html = $this->actingAs($user)->get(route('user.subscriptions'))->assertOk()->getContent();
        $this->assertStringContainsString(route('user.recurring-upgrade.trial', $source), $html);
        $this->assertStringContainsString(route('user.founders.trial-change', $source), $html);
        $this->assertStringContainsString('Upgrade Plan', $html);
    }

    public function test_canceled_paid_annual_founders_only_offers_higher_annual_targets(): void
    {
        (require database_path('migrations/2026_12_14_000002_create_recurring_enrollments_table.php'))->up();
        $user = $this->user();
        $monthly = $this->plan();
        $monthly->update(['offering_key' => 'monthly-choice', 'digital_price' => 4.99, 'both_price' => 24.17]);
        $annual = Plan::create(['name' => 'Annual', 'offering_key' => 'annual-choice', 'duration' => 1,
            'duration_type' => 'years', 'price' => 49, 'digital_price' => 49, 'both_price' => 200, 'status' => 1]);
        $source = \App\Models\RecurringEnrollment::create(['user_id' => $user->id, 'kind' => 'founders', 'interval' => 'year',
            'amount_minor' => 14900, 'currency' => 'usd', 'status' => 'active', 'cancel_requested' => true,
            'stripe_subscription_id' => 'sub_founders_paid', 'starts_at' => now()->subDays(10), 'period_ends_at' => now()->addDays(355)]);
        \App\Models\RecurringPayment::create(['recurring_enrollment_id' => $source->id, 'stripe_invoice_id' => 'in_founders_paid',
            'amount_minor' => 14900, 'currency' => 'usd', 'paid_at' => now()->subDays(10)]);
        $html = $this->actingAs($user)->get(route('user.subscriptions'))->assertOk()->getContent();
        $this->assertSame(1, substr_count($html, route('user.magazine.annual-upgrade.prepare', $source)));
        $this->assertStringNotContainsString(route('user.magazine.prepaid.start', $source), $html);
        $this->assertStringContainsString('Renewal canceled', $html);
    }

    public function test_canceled_digital_trial_offers_paid_magazine_and_founders_checkout(): void
    {
        (require database_path('migrations/2026_12_14_000002_create_recurring_enrollments_table.php'))->up();
        $user = $this->user();
        $plan = $this->plan();
        $plan->update(['offering_key' => 'canceled-trial', 'digital_price' => 4.99, 'status' => 1]);
        $old = \App\Models\RecurringEnrollment::create(['user_id' => $user->id, 'plan_id' => $plan->id,
            'kind' => 'magazine', 'interval' => 'month', 'delivery_type' => 'digital', 'amount_minor' => 499,
            'currency' => 'usd', 'status' => 'canceled', 'cancel_requested' => true, 'stripe_subscription_id' => 'sub_canceled',
            'trial_ends_at' => now()->addDays(5), 'period_ends_at' => now()->addDays(5)]);
        foreach (['month', 'year'] as $interval) {
            $old->update(['interval' => $interval]);
            $response = $this->actingAs($user)->get(route('user.subscriptions'))->assertOk()
                ->assertViewHas('magazineEnrollment', null)->assertViewHas('trialEligible', false);
            $response->assertSee('Get monthly')->assertSee(route('user.founders.checkout'), false)
                ->assertSee('I agree to pay');
        }

        \Illuminate\Support\Facades\Http::fake(['api.stripe.com/v1/checkout/sessions' => \Illuminate\Support\Facades\Http::response([
            'id' => 'cs_founders_new', 'url' => 'https://checkout.stripe.test/new', 'mode' => 'subscription',
        ])]);
        app(\App\Services\FoundersCircleService::class)->checkout($user, 'year', 14900);
        \Illuminate\Support\Facades\Http::assertSent(fn ($r) => str_ends_with($r->url(), '/checkout/sessions')
            && $r['mode'] === 'subscription' && $r['line_items'][0]['price_data']['unit_amount'] === 14900);
    }

    public function test_guest_plan_choices_offer_signup_and_show_trial_badge(): void
    {
        $plan = $this->plan();
        $plan->update(['offering_key' => 'signup-test', 'digital_price' => 4.99, 'status' => 1]);
        $html = $this->get(route('user.subscriptions'))->assertOk()->getContent();
        $this->assertStringContainsString('href="'.route('register').'">Sign up</a>', $html);
        $this->assertStringContainsString('7-day trial</span>', $html);
    }

    public function test_paid_monthly_print_dashboard_offers_annual_upgrade_and_shows_scheduled_change(): void
    {
        (require database_path('migrations/2026_12_14_000002_create_recurring_enrollments_table.php'))->up();
        (require database_path('migrations/2026_12_17_000005_create_prepaid_magazine_changes_table.php'))->up();
        $user = $this->user();
        $monthly = $this->plan();
        $monthly->update(['offering_key' => 'print-offering']);
        $annual = Plan::create(['name' => 'Print + Digital', 'offering_key' => 'print-offering', 'duration' => 1,
            'duration_type' => 'years', 'price' => 145, 'both_price' => 145, 'status' => 1]);
        $end = now()->addDays(12);
        $source = \App\Models\RecurringEnrollment::create(['user_id' => $user->id, 'plan_id' => $monthly->id,
            'kind' => 'magazine', 'interval' => 'month', 'delivery_type' => 'both', 'amount_minor' => 2417,
            'currency' => 'usd', 'status' => 'active', 'stripe_subscription_id' => 'sub_month_ui',
            'starts_at' => now()->subDays(18), 'trial_ends_at' => now()->subDays(11), 'period_ends_at' => $end]);
        \App\Models\RecurringPayment::create(['recurring_enrollment_id' => $source->id, 'stripe_invoice_id' => 'in_month_ui',
            'amount_minor' => 2417, 'currency' => 'usd', 'paid_at' => now()->subDays(11)]);
        config(['services.stripe.secret' => null]);
        $response = $this->actingAs($user)->get(route('user.subscriptions'))->assertOk()->assertViewHas('canPrepayAnnualMagazine', true);
        $html = $response->getContent();
        $this->assertStringContainsString(route('user.magazine.prepaid.start', $source), $html);
        $this->assertStringContainsString('Upgrade plan', $html);
        $this->assertStringContainsString('name="consented_amount" value="14500"', $html);
        $this->assertStringContainsString('Pay the full annual price now', $html);

        $change = \App\Models\PrepaidMagazineChange::create(['user_id' => $user->id, 'source_enrollment_id' => $source->id,
            'target_plan_id' => $annual->id, 'delivery_address' => ['name' => 'Reader', 'line1' => '123 Main Street'], 'amount_minor' => 14500, 'currency' => 'usd', 'starts_at' => $end,
            'ends_at' => $end->copy()->addYear(), 'status' => 'pending']);
        $html = $this->get(route('user.subscriptions'))->assertOk()->assertViewHas('canPrepayAnnualMagazine', false)->getContent();
        $this->assertStringContainsString('Continue checkout', $html);
        $this->assertStringContainsString(route('user.magazine.prepaid.cancel', $change), $html);

        $source->update(['cancel_requested' => true]);
        $target = \App\Models\RecurringEnrollment::create(['user_id' => $user->id, 'plan_id' => $annual->id,
            'kind' => 'magazine', 'interval' => 'year', 'delivery_type' => 'both', 'amount_minor' => 14500,
            'currency' => 'usd', 'status' => 'prepaid', 'starts_at' => $end, 'period_ends_at' => $end->copy()->addYear(),
            'stripe_schedule_id' => 'sub_sched_annual_ui']);
        $change->update(['status' => 'scheduled', 'target_enrollment_id' => $target->id]);
        $response = $this->get(route('user.subscriptions'))->assertOk()->assertViewHas('magazineEnrollment', fn ($current) => $current->id === $source->id);
        $html = $response->getContent();
        $this->assertStringContainsString('Your new plan is paid and begins', $html);
        $this->assertStringContainsString(route('user.magazine-subscription.cancel', $target), $html);

        $this->travelTo($end->copy()->addMinute());
        $response = $this->get(route('user.subscriptions'))->assertOk()->assertViewHas('magazineEnrollment', fn ($current) => $current->id === $target->id);
        $this->assertStringContainsString('Print + Digital', $response->getContent());
        $this->assertStringContainsString(route('user.magazine-subscription.cancel', $target), $response->getContent());
    }

    public function test_monthly_print_trial_can_change_to_either_founders_period(): void
    {
        (require database_path('migrations/2026_12_14_000002_create_recurring_enrollments_table.php'))->up();
        (require database_path('migrations/2026_12_17_000004_create_founders_trial_changes_table.php'))->up();
        $user = $this->user();
        $plan = $this->plan();
        $plan->update(['offering_key' => 'trial-print']);
        $source = \App\Models\RecurringEnrollment::create(['user_id' => $user->id, 'plan_id' => $plan->id,
            'kind' => 'magazine', 'interval' => 'month', 'delivery_type' => 'both', 'amount_minor' => 2417,
            'currency' => 'usd', 'status' => 'trialing', 'stripe_subscription_id' => 'sub_trial_ui',
            'stripe_schedule_id' => 'sub_sched_trial_ui', 'starts_at' => now()->subDays(2),
            'trial_ends_at' => now()->addDays(5), 'period_ends_at' => now()->addDays(5)]);
        config(['services.stripe.secret' => null]);
        $html = $this->actingAs($user)->get(route('user.subscriptions'))->assertOk()->getContent();
        $this->assertStringContainsString('Upgrade Plan', $html);
        $this->assertSame(2, substr_count($html, route('user.founders.trial-change', $source)));
        $this->assertStringContainsString('name="consented_amount" value="1500"', $html);
        $this->assertStringContainsString('name="consented_amount" value="14900"', $html);
        $this->assertStringContainsString('Pay the full Founders Circle price now', $html);
        $source->update(['interval' => 'year']);
        $html = $this->get(route('user.subscriptions'))->assertOk()->getContent();
        $this->assertSame(1, substr_count($html, route('user.founders.trial-change', $source)));
    }

    public function test_paid_monthly_dashboard_offers_founders_changes_and_displays_scheduled_status(): void
    {
        (require database_path('migrations/2026_12_14_000002_create_recurring_enrollments_table.php'))->up();
        (require database_path('migrations/2026_12_17_000002_create_scheduled_membership_changes_table.php'))->up();
        (require database_path('migrations/2026_12_17_000003_create_prepaid_founders_changes_table.php'))->up();
        $user = $this->user();
        $plan = $this->plan();
        $plan->update(['offering_key' => 'monthly-digital']);
        $end = now()->addDays(12);
        $source = \App\Models\RecurringEnrollment::create(['user_id' => $user->id, 'plan_id' => $plan->id,
            'kind' => 'magazine', 'interval' => 'month', 'delivery_type' => 'both', 'amount_minor' => 2417,
            'currency' => 'usd', 'status' => 'active', 'stripe_subscription_id' => 'sub_ui',
            'starts_at' => now()->subDays(18), 'trial_ends_at' => now()->subDays(11), 'period_ends_at' => $end]);
        \App\Models\RecurringPayment::create(['recurring_enrollment_id' => $source->id, 'stripe_invoice_id' => 'in_ui',
            'amount_minor' => 2417, 'currency' => 'usd', 'paid_at' => now()->subDays(11)]);
        config(['services.stripe.secret' => null]);
        $response = $this->actingAs($user)->get(route('user.subscriptions'))->assertOk()->assertViewHas('canScheduleFoundersChange', true);
        $html = $response->getContent();
        $this->assertStringContainsString(route('user.founders.prepaid.start', $source), $html);
        $this->assertStringContainsString('Upgrade plan', $html);
        $this->assertStringContainsString('name="consented_amount" value="1500"', $html);
        $this->assertStringContainsString('name="consented_amount" value="14900"', $html);

        $source->update(['cancel_requested' => true]);
        $target = \App\Models\RecurringEnrollment::create(['user_id' => $user->id, 'kind' => 'founders', 'interval' => 'month',
            'amount_minor' => 1500, 'currency' => 'usd', 'status' => 'pending', 'starts_at' => $end, 'stripe_schedule_id' => 'sub_sched_ui']);
        $change = \App\Models\ScheduledMembershipChange::create(['source_enrollment_id' => $source->id,
            'target_enrollment_id' => $target->id, 'status' => 'scheduled', 'starts_at' => $end]);
        $response = $this->get(route('user.subscriptions'))->assertOk()->assertViewHas('canScheduleFoundersChange', false);
        $this->assertStringContainsString(route('user.membership.founders-upgrade.cancel', $change), $response->getContent());
        $this->assertStringContainsString('scheduled to start', $response->getContent());
        $this->assertStringNotContainsString('Schedule Founders Circle</button>', $response->getContent());
        $change->update(['status' => 'canceling']);
        $html = $this->get(route('user.subscriptions'))->assertOk()->getContent();
        $this->assertStringContainsString('Cancellation of your scheduled Founders Circle change is pending', $html);
        $this->assertStringNotContainsString(route('user.membership.founders-upgrade.cancel', $change), $html);

        $change->update(['status' => 'canceled']);
        $target->update(['status' => 'canceled', 'cancel_requested' => true]);
        $prepaid = \App\Models\PrepaidFoundersChange::create(['user_id' => $user->id, 'source_enrollment_id' => $source->id,
            'amount_minor' => 14900, 'currency' => 'usd', 'starts_at' => $end, 'ends_at' => $end->copy()->addYear(), 'status' => 'pending']);
        $html = $this->get(route('user.subscriptions'))->assertOk()->getContent();
        $this->assertStringContainsString('Continue checkout', $html);
        $this->assertStringContainsString(route('user.founders.prepaid.cancel', $prepaid), $html);
        $annualTarget = \App\Models\RecurringEnrollment::create(['user_id' => $user->id, 'kind' => 'founders', 'interval' => 'year',
            'amount_minor' => 14900, 'currency' => 'usd', 'status' => 'prepaid', 'starts_at' => $end, 'period_ends_at' => $end->copy()->addYear()]);
        $prepaid->update(['status' => 'paid', 'target_enrollment_id' => $annualTarget->id]);
        $html = $this->get(route('user.subscriptions'))->assertOk()->getContent();
        $this->assertStringContainsString('change for', $html);
        $this->assertStringContainsString('is being finalized', $html);
        $prepaid->update(['status' => 'scheduled']);
        $html = $this->get(route('user.subscriptions'))->assertOk()->getContent();
        $this->assertStringContainsString('Founders Circle is paid and begins', $html);
        $this->assertStringContainsString(route('user.founders.cancel', $annualTarget), $html);
    }

    private function scheduledFoundersFixture(): array
    {
        (require database_path('migrations/2026_12_14_000002_create_recurring_enrollments_table.php'))->up();
        (require database_path('migrations/2026_12_17_000002_create_scheduled_membership_changes_table.php'))->up();
        (require database_path('migrations/2026_12_17_000003_create_prepaid_founders_changes_table.php'))->up();
        $user = $this->user(); $plan = $this->plan(); $end = now()->addDays(12);
        $source = \App\Models\RecurringEnrollment::create(['user_id' => $user->id, 'plan_id' => $plan->id, 'kind' => 'magazine',
            'interval' => 'month', 'delivery_type' => 'both', 'amount_minor' => 2417, 'currency' => 'usd', 'status' => 'active',
            'stripe_subscription_id' => 'sub_paid_source', 'starts_at' => now()->subDays(18), 'period_ends_at' => $end]);
        \App\Models\RecurringPayment::create(['recurring_enrollment_id' => $source->id, 'stripe_invoice_id' => 'in_source',
            'amount_minor' => 2417, 'currency' => 'usd', 'paid_at' => now()->subDays(18)]);
        return [$user, $source, $end];
    }

    public function test_scheduled_founders_monthly_keeps_paid_access_and_starts_only_after_paid_invoice(): void
    {
        [$user, $source, $end] = $this->scheduledFoundersFixture();
        \Illuminate\Support\Facades\Http::fake(function ($request) {
            if (str_ends_with($request->url(), '/subscriptions/sub_paid_source')) return \Illuminate\Support\Facades\Http::response(['id' => 'sub_paid_source', 'customer' => 'cus_saved', 'default_payment_method' => 'pm_saved', 'status' => 'active']);
            if (str_ends_with($request->url(), '/subscriptions/sub_new_founders')) return \Illuminate\Support\Facades\Http::response(['id' => 'sub_new_founders', 'status' => 'active']);
            if (str_ends_with($request->url(), '/prices')) return \Illuminate\Support\Facades\Http::response(['id' => 'price_founders']);
            if ($request->method() === 'GET' && str_ends_with($request->url(), '/subscription_schedules/sub_sched_founders')) {
                $target = \App\Models\ScheduledMembershipChange::firstOrFail()->target;
                return \Illuminate\Support\Facades\Http::response(['id' => 'sub_sched_founders', 'status' => 'active', 'subscription' => 'sub_new_founders',
                    'metadata' => ['founders_enrollment_id' => (string) $target->id, 'user_id' => (string) $target->user_id]]);
            }
            return \Illuminate\Support\Facades\Http::response(['id' => 'sub_sched_founders', 'status' => 'not_started']);
        });
        $this->actingAs($user)->post(route('user.membership.founders-upgrade'), ['enrollment_id' => $source->id, 'interval' => 'month', 'consent' => 1, 'consented_amount' => 1500])->assertRedirect();
        $change = \App\Models\ScheduledMembershipChange::firstOrFail(); $target = $change->target;
        $this->assertSame('scheduled', $change->status);
        $this->assertTrue($source->fresh()->cancel_requested);
        $this->assertTrue($user->activeMagazineEnrollments()->exists());
        $this->assertFalse($user->activeFoundersEnrollments()->exists());
        \Illuminate\Support\Facades\Http::assertSent(fn ($request) => str_ends_with($request->url(), '/subscription_schedules') && (int) $request['start_date'] === $end->timestamp);
        $this->travelTo($end->copy()->addSecond());
        $stripeSubscription = ['id' => 'sub_new_founders', 'status' => 'active', 'metadata' => ['founders_enrollment_id' => (string) $target->id, 'user_id' => (string) $user->id]];
        app(\App\Services\FoundersCircleService::class)->sync($stripeSubscription);
        $this->assertFalse($user->activeFoundersEnrollments()->exists());
        $failedSubscription = $stripeSubscription; $failedSubscription['status'] = 'past_due';
        app(\App\Services\FoundersCircleService::class)->sync($failedSubscription);
        $this->assertFalse($user->activeFoundersEnrollments()->exists());
        app(\App\Services\FoundersCircleService::class)->recordPaidInvoice(['id' => 'in_founders', 'subscription' => 'sub_new_founders', 'status' => 'paid',
            'amount_paid' => 1500, 'currency' => 'usd', 'lines' => ['data' => [['type' => 'subscription', 'period' => ['start' => $end->timestamp]]]]], $stripeSubscription);
        $this->assertTrue($user->activeFoundersEnrollments()->exists());
        $this->assertSame('completed', $change->fresh()->status);
        app(\App\Services\FoundersCircleService::class)->cancel($target->fresh());
        $this->assertTrue($target->fresh()->cancel_requested);
        $this->assertTrue($user->activeFoundersEnrollments()->exists());
        $this->travelTo($end->copy()->addMonthNoOverflow()->addSecond());
        $this->assertFalse($user->activeFoundersEnrollments()->exists());
    }

    public function test_scheduled_founders_upgrade_rejects_wrong_owner_price_and_no_consent(): void
    {
        [$user, $source] = $this->scheduledFoundersFixture();
        \Illuminate\Support\Facades\Http::fake();
        $body = ['enrollment_id' => $source->id, 'interval' => 'month', 'consent' => 1, 'consented_amount' => 1501];
        $this->actingAs($user)->post(route('user.membership.founders-upgrade'), $body)->assertStatus(422);
        $body['consented_amount'] = 1500; unset($body['consent']);
        $this->post(route('user.membership.founders-upgrade'), $body)->assertSessionHasErrors('consent');
        $other = User::create(['name' => 'Other', 'email' => 'other@example.com', 'password' => 'secret']);
        $body['consent'] = 1;
        $this->actingAs($other)->post(route('user.membership.founders-upgrade'), $body)->assertStatus(403);
        \Illuminate\Support\Facades\Http::assertNothingSent();
    }

    public function test_scheduled_founders_upgrade_recovers_after_provider_failure(): void
    {
        [$user, $source] = $this->scheduledFoundersFixture(); $fail = true;
        \Illuminate\Support\Facades\Http::fake(function ($request) use (&$fail) {
            if (str_ends_with($request->url(), '/subscriptions/sub_paid_source')) return \Illuminate\Support\Facades\Http::response(['id' => 'sub_paid_source', 'customer' => 'cus_saved', 'default_payment_method' => 'pm_saved', 'status' => 'active']);
            if (str_ends_with($request->url(), '/prices')) {
                if ($fail) { $fail = false; return \Illuminate\Support\Facades\Http::response(['error' => 'unavailable'], 500); }
                return \Illuminate\Support\Facades\Http::response(['id' => 'price_founders']);
            }
            return \Illuminate\Support\Facades\Http::response(['id' => 'sub_sched_founders', 'status' => 'not_started']);
        });
        $service = app(\App\Services\ScheduledFoundersUpgradeService::class);
        try { $service->start($user, $source, 1500); $this->fail('Expected a provider failure.'); }
        catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) { $this->assertSame(502, $exception->getStatusCode()); }
        $change = \App\Models\ScheduledMembershipChange::firstOrFail();
        $this->assertSame('pending', $change->status);
        $service->process($change);
        $this->assertSame('scheduled', $change->fresh()->status);
        $this->assertSame(1, \App\Models\ScheduledMembershipChange::count());
    }

    public function test_scheduled_founders_cancellation_recovers_lost_schedule_response(): void
    {
        [$user, $source] = $this->scheduledFoundersFixture(); $first = true;
        \Illuminate\Support\Facades\Http::fake(function ($request) use (&$first) {
            if (str_ends_with($request->url(), '/subscriptions/sub_paid_source')) return \Illuminate\Support\Facades\Http::response(['id' => 'sub_paid_source', 'customer' => 'cus_saved', 'default_payment_method' => 'pm_saved', 'status' => 'active']);
            if (str_ends_with($request->url(), '/prices')) return \Illuminate\Support\Facades\Http::response(['id' => 'price_founders']);
            if (str_ends_with($request->url(), '/subscription_schedules') && $first) { $first = false; return \Illuminate\Support\Facades\Http::response(['error' => 'lost'], 500); }
            if (str_ends_with($request->url(), '/cancel')) return \Illuminate\Support\Facades\Http::response(['id' => 'sub_sched_founders', 'status' => 'canceled']);
            return \Illuminate\Support\Facades\Http::response(['id' => 'sub_sched_founders', 'status' => 'not_started']);
        });
        $service = app(\App\Services\ScheduledFoundersUpgradeService::class);
        try { $service->start($user, $source, 1500); $this->fail('Expected lost response.'); }
        catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) { $this->assertSame(502, $exception->getStatusCode()); }
        $change = \App\Models\ScheduledMembershipChange::firstOrFail();
        $service->cancel($user, $change);
        $this->assertSame('canceled', $change->fresh()->status);
        $this->assertTrue($source->fresh()->cancel_requested);
        $this->assertTrue($user->activeMagazineEnrollments()->exists());
    }

    public function test_scheduled_founders_upgrade_can_be_canceled_without_shortening_paid_access(): void
    {
        [$user, $source] = $this->scheduledFoundersFixture();
        \Illuminate\Support\Facades\Http::fake(function ($request) {
            if (str_ends_with($request->url(), '/subscriptions/sub_paid_source')) return \Illuminate\Support\Facades\Http::response(['id' => 'sub_paid_source', 'customer' => 'cus_saved', 'default_payment_method' => 'pm_saved', 'status' => 'active']);
            if (str_ends_with($request->url(), '/prices')) return \Illuminate\Support\Facades\Http::response(['id' => 'price_founders']);
            if (str_ends_with($request->url(), '/cancel')) return \Illuminate\Support\Facades\Http::response(['id' => 'sub_sched_founders', 'status' => 'canceled']);
            return \Illuminate\Support\Facades\Http::response(['id' => 'sub_sched_founders', 'status' => 'not_started']);
        });
        $service = app(\App\Services\ScheduledFoundersUpgradeService::class);
        $change = $service->start($user, $source, 1500);
        $other = User::create(['name' => 'Other', 'email' => 'other@example.com', 'password' => 'secret']);
        $this->actingAs($other)->post(route('user.membership.founders-upgrade.cancel', $change))->assertStatus(403);
        $this->actingAs($user)->post(route('user.membership.founders-upgrade.cancel', $change))->assertRedirect();
        $this->assertSame('canceled', $change->fresh()->status);
        $this->assertSame('canceled', $change->target->fresh()->status);
        $this->assertTrue($source->fresh()->cancel_requested);
        $this->assertTrue($user->activeMagazineEnrollments()->exists());
    }

    public function test_scheduled_founders_cancellation_racing_paid_start_preserves_access(): void
    {
        [$user, $source, $end] = $this->scheduledFoundersFixture(); $started = false;
        \Illuminate\Support\Facades\Http::fake(function ($request) use (&$started, $user, $end) {
            if (str_ends_with($request->url(), '/subscriptions/sub_paid_source')) return \Illuminate\Support\Facades\Http::response(['id' => 'sub_paid_source', 'customer' => 'cus_saved', 'default_payment_method' => 'pm_saved', 'status' => 'active']);
            if (str_ends_with($request->url(), '/prices')) return \Illuminate\Support\Facades\Http::response(['id' => 'price_founders']);
            $target = \App\Models\ScheduledMembershipChange::first()?->target;
            $metadata = ['founders_enrollment_id' => (string) $target?->id, 'user_id' => (string) $user->id];
            if (str_ends_with($request->url(), '/subscriptions/sub_new_founders')) return \Illuminate\Support\Facades\Http::response(['id' => 'sub_new_founders', 'status' => 'active', 'metadata' => $metadata]);
            if (str_contains($request->url(), '/invoices?') || str_ends_with($request->url(), '/invoices')) return \Illuminate\Support\Facades\Http::response(['data' => [['id' => 'in_founders_race', 'subscription' => 'sub_new_founders', 'status' => 'paid', 'amount_paid' => 1500, 'currency' => 'usd', 'lines' => ['data' => [['type' => 'subscription', 'period' => ['start' => $end->timestamp]]]]]], 'has_more' => false]);
            return \Illuminate\Support\Facades\Http::response(['id' => 'sub_sched_founders', 'status' => $started ? 'active' : 'not_started', 'subscription' => $started ? 'sub_new_founders' : null, 'metadata' => $metadata]);
        });
        $service = app(\App\Services\ScheduledFoundersUpgradeService::class);
        $change = $service->start($user, $source, 1500);
        $this->travelTo($end->copy()->addSecond()); $started = true;
        $service->cancel($user, $change);
        $this->assertSame('canceled', $change->fresh()->status);
        $this->assertTrue($change->target->fresh()->cancel_requested);
        $this->assertTrue($user->activeFoundersEnrollments()->exists());
    }

    public function test_canceling_paid_print_subscription_preserves_access_until_period_end(): void
    {
        (require database_path('migrations/2026_12_14_000002_create_recurring_enrollments_table.php'))->up();
        $user = $this->user(); $plan = $this->plan();
        $end = now()->addDays(12);
        $enrollment = \App\Models\RecurringEnrollment::create(['user_id' => $user->id, 'plan_id' => $plan->id,
            'kind' => 'magazine', 'interval' => 'month', 'delivery_type' => 'both', 'amount_minor' => 2417,
            'currency' => 'usd', 'status' => 'active', 'stripe_subscription_id' => 'sub_paid_print',
            'stripe_schedule_id' => 'sub_sched_paid_print', 'starts_at' => now()->subDays(18),
            'trial_ends_at' => now()->subDays(11), 'period_ends_at' => $end]);
        \Illuminate\Support\Facades\Http::fake(function ($request) {
            if (str_ends_with($request->url(), '/subscription_schedules/sub_sched_paid_print')) return \Illuminate\Support\Facades\Http::response(['id' => 'sub_sched_paid_print', 'status' => 'active']);
            if (str_ends_with($request->url(), '/subscriptions/sub_paid_print')) return \Illuminate\Support\Facades\Http::response(['id' => 'sub_paid_print', 'status' => 'active']);
            return \Illuminate\Support\Facades\Http::response(['id' => 'sub_sched_paid_print', 'status' => 'released']);
        });
        $this->actingAs($user)->post(route('user.magazine-subscription.cancel', $enrollment))->assertRedirect();
        $this->assertTrue($enrollment->fresh()->cancel_requested);
        $this->assertTrue($user->activeMagazineEnrollments()->whereKey($enrollment->id)->exists());
        \Illuminate\Support\Facades\Http::assertSent(fn ($request) => $request->method() === 'POST'
            && str_ends_with($request->url(), '/subscriptions/sub_paid_print')
            && (int) $request['cancel_at'] === $end->timestamp);
        $this->travel(13)->days();
        $this->assertFalse($user->activeMagazineEnrollments()->whereKey($enrollment->id)->exists());
    }

    private function fakePaidTrialCheckout($start, $trialEnd): void
    {
        \Illuminate\Support\Facades\Http::fake(function ($request) use ($start, $trialEnd) {
            $url = $request->url();
            if (str_ends_with($url, '/subscriptions/sub_upgrade')) {
                return \Illuminate\Support\Facades\Http::response(['id' => 'sub_upgrade', 'customer' => 'cus_123', 'status' => 'trialing']);
            }
            if (str_ends_with($url, '/subscription_schedules/sub_sched_upgrade')) {
                if ($request->method() === 'POST') return \Illuminate\Support\Facades\Http::response(['id' => 'sub_sched_upgrade', 'status' => 'active', 'end_behavior' => $request['end_behavior']]);
                return \Illuminate\Support\Facades\Http::response(['id' => 'sub_sched_upgrade', 'status' => 'active', 'subscription' => 'sub_upgrade',
                    'current_phase' => ['start_date' => $start->timestamp, 'end_date' => $trialEnd->timestamp],
                    'phases' => [['start_date' => $start->timestamp, 'end_date' => $trialEnd->timestamp, 'trial_end' => $trialEnd->timestamp, 'items' => [['price' => 'price_old']]]]]);
            }
            if (str_ends_with($url, '/checkout/sessions')) return \Illuminate\Support\Facades\Http::response(['id' => 'cs_new', 'url' => 'https://checkout.stripe.test/session']);
            return \Illuminate\Support\Facades\Http::response([], 500);
        });
    }

    public function test_digital_monthly_trial_starts_paid_checkout_for_print_monthly(): void
    {
        (require database_path('migrations/2026_12_14_000002_create_recurring_enrollments_table.php'))->up();
        (require database_path('migrations/2026_12_17_000001_create_recurring_trial_changes_table.php'))->up();
        (require database_path('migrations/2026_12_17_000004_create_founders_trial_changes_table.php'))->up();
        (require database_path('migrations/2026_12_18_000002_create_paid_trial_upgrades_table.php'))->up();
        (require database_path('migrations/2026_12_19_000004_add_stripe_token_to_paid_trial_upgrades.php'))->up();
        $user = $this->user(); $current = $this->plan();
        $target = Plan::create(['name' => 'Monthly Print', 'duration' => 1, 'duration_type' => 'months', 'price' => 200, 'both_price' => 200, 'status' => 1]);
        $start = now()->subDays(2); $end = $start->copy()->addDays(7);
        $enrollment = \App\Models\RecurringEnrollment::create(['user_id' => $user->id, 'plan_id' => $current->id, 'kind' => 'magazine',
            'interval' => 'month', 'delivery_type' => 'digital', 'amount_minor' => 10000, 'currency' => 'usd', 'status' => 'trialing',
            'stripe_subscription_id' => 'sub_upgrade', 'stripe_schedule_id' => 'sub_sched_upgrade', 'starts_at' => $start, 'trial_ends_at' => $end]);
        $this->fakePaidTrialCheckout($start, $end);
        $body = ['plan_id' => $target->id, 'delivery_type' => 'both', 'delivery_address' => $this->address(), 'expected_amount_minor' => 20000, 'accept_recurring_billing' => 1];
        $this->actingAs($user)->post(route('user.recurring-upgrade.trial', $enrollment), $body)->assertRedirect('https://checkout.stripe.test/session');
        $this->assertSame('digital', $enrollment->fresh()->delivery_type);
        $this->assertSame('month', $enrollment->fresh()->interval);
        $this->assertSame('pending', \App\Models\PaidTrialUpgrade::firstOrFail()->status);
        \Illuminate\Support\Facades\Http::assertSent(fn ($request) => str_ends_with($request->url(), '/checkout/sessions') && $request['mode'] === 'payment' && $request['line_items'][0]['price_data']['unit_amount'] === 20000);
        $enrollment->update(['interval' => 'year', 'delivery_type' => 'digital', 'amount_minor' => 10000]);
        $this->post(route('user.recurring-upgrade.trial', $enrollment), $body)->assertStatus(422);
    }

    public function test_annual_digital_trial_upgrade_charges_full_print_price(): void
    {
        (require database_path('migrations/2026_12_14_000002_create_recurring_enrollments_table.php'))->up();
        (require database_path('migrations/2026_12_17_000001_create_recurring_trial_changes_table.php'))->up();
        (require database_path('migrations/2026_12_17_000004_create_founders_trial_changes_table.php'))->up();
        (require database_path('migrations/2026_12_18_000002_create_paid_trial_upgrades_table.php'))->up();
        (require database_path('migrations/2026_12_19_000004_add_stripe_token_to_paid_trial_upgrades.php'))->up();
        $user = $this->user();
        $current = $this->plan();
        $target = Plan::create(['name' => 'Annual Print', 'duration' => 1, 'duration_type' => 'years', 'price' => 145, 'both_price' => 145, 'status' => 1]);
        $start = now()->subDay();
        $trialEnd = $start->copy()->addDays(7);
        $enrollment = \App\Models\RecurringEnrollment::create(['user_id' => $user->id, 'plan_id' => $current->id, 'kind' => 'magazine', 'interval' => 'year', 'delivery_type' => 'digital', 'amount_minor' => 4900, 'currency' => 'usd', 'status' => 'trialing', 'stripe_subscription_id' => 'sub_upgrade', 'stripe_schedule_id' => 'sub_sched_upgrade', 'starts_at' => $start, 'trial_ends_at' => $trialEnd]);
        $this->fakePaidTrialCheckout($start, $trialEnd);
        $address = array_merge($this->address(), ['city' => 'New York', 'state' => 'NY', 'postal_code' => '10001', 'country' => 'US']);
        $this->actingAs($user)->post(route('user.recurring-upgrade.trial', $enrollment), ['plan_id' => $target->id, 'delivery_type' => 'both', 'delivery_address' => $address, 'expected_amount_minor' => 14500, 'accept_recurring_billing' => 1])->assertRedirect('https://checkout.stripe.test/session');
        \Illuminate\Support\Facades\Http::assertSent(fn ($request) => str_ends_with($request->url(), '/checkout/sessions') && $request['line_items'][0]['price_data']['unit_amount'] === 14500);
        $this->assertSame(14500, \App\Models\PaidTrialUpgrade::firstOrFail()->amount_minor);
    }

    public function test_trial_upgrade_guards_old_schedule_and_anchors_annual_renewal_to_original_start(): void
    {
        (require database_path('migrations/2026_12_14_000002_create_recurring_enrollments_table.php'))->up();
        (require database_path('migrations/2026_12_17_000001_create_recurring_trial_changes_table.php'))->up();
        (require database_path('migrations/2026_12_17_000004_create_founders_trial_changes_table.php'))->up();
        (require database_path('migrations/2026_12_18_000002_create_paid_trial_upgrades_table.php'))->up();
        (require database_path('migrations/2026_12_19_000004_add_stripe_token_to_paid_trial_upgrades.php'))->up();
        $user = $this->user(); $current = $this->plan();
        $target = Plan::create(['name' => 'Annual Print', 'duration' => 1, 'duration_type' => 'years', 'price' => 500, 'both_price' => 500, 'status' => 1]);
        $start = now()->subDays(2); $trialEnd = $start->copy()->addDays(7);
        $enrollment = \App\Models\RecurringEnrollment::create(['user_id' => $user->id, 'plan_id' => $current->id, 'kind' => 'magazine',
            'interval' => 'month', 'delivery_type' => 'digital', 'amount_minor' => 10000, 'currency' => 'usd', 'status' => 'trialing',
            'stripe_subscription_id' => 'sub_upgrade', 'stripe_schedule_id' => 'sub_sched_upgrade', 'starts_at' => $start,
            'trial_ends_at' => $trialEnd, 'period_ends_at' => $trialEnd]);
        $this->fakePaidTrialCheckout($start, $trialEnd);
        $this->actingAs($user)->post(route('user.recurring-upgrade.trial', $enrollment), [
            'plan_id' => $target->id, 'delivery_type' => 'both', 'delivery_address' => $this->address(),
            'expected_amount_minor' => 50000, 'accept_recurring_billing' => 1,
        ])->assertRedirect('https://checkout.stripe.test/session');
        \Illuminate\Support\Facades\Http::assertSent(function ($request) use ($trialEnd) {
            if ($request->method() !== 'POST' || !str_ends_with($request->url(), '/subscription_schedules/sub_sched_upgrade')) return false;
            return $request['end_behavior'] === 'cancel' && count($request['phases']) === 1
                && $request['phases'][0]['trial_end'] === $trialEnd->timestamp;
        });
        $this->assertSame('month', $enrollment->fresh()->interval);
        $this->assertSame(10000, $enrollment->fresh()->amount_minor);
        $this->assertSame($trialEnd->timestamp, $enrollment->fresh()->trial_ends_at->timestamp);
        $change = \App\Models\PaidTrialUpgrade::firstOrFail();
        $this->assertSame('pending', $change->status);
        $this->assertSame(50000, (int) $change->amount_minor);
        $this->assertSame($start->copy()->addYearNoOverflow()->timestamp, $change->ends_at->timestamp);
    }

    public function test_print_monthly_trial_reuses_address_for_paid_annual_checkout(): void
    {
        (require database_path('migrations/2026_12_14_000002_create_recurring_enrollments_table.php'))->up();
        (require database_path('migrations/2026_12_17_000001_create_recurring_trial_changes_table.php'))->up();
        (require database_path('migrations/2026_12_17_000004_create_founders_trial_changes_table.php'))->up();
        (require database_path('migrations/2026_12_18_000002_create_paid_trial_upgrades_table.php'))->up();
        (require database_path('migrations/2026_12_19_000004_add_stripe_token_to_paid_trial_upgrades.php'))->up();
        $user = $this->user(); $current = $this->plan();
        $target = Plan::create(['name' => 'Annual Print', 'duration' => 1, 'duration_type' => 'years', 'price' => 145, 'both_price' => 145, 'status' => 1]);
        $start = now()->subDays(2); $trialEnd = $start->copy()->addDays(7);
        $enrollment = \App\Models\RecurringEnrollment::create(['user_id' => $user->id, 'plan_id' => $current->id, 'kind' => 'magazine',
            'interval' => 'month', 'delivery_type' => 'both', 'delivery_address' => $this->address(), 'amount_minor' => 2417, 'currency' => 'usd', 'status' => 'trialing',
            'stripe_subscription_id' => 'sub_upgrade', 'stripe_schedule_id' => 'sub_sched_upgrade', 'starts_at' => $start, 'trial_ends_at' => $trialEnd]);
        $this->fakePaidTrialCheckout($start, $trialEnd);
        $body = ['plan_id' => $target->id, 'delivery_type' => 'both', 'expected_amount_minor' => 14500, 'accept_recurring_billing' => 1];
        $this->actingAs($user)->post(route('user.recurring-upgrade.trial', $enrollment), $body)->assertRedirect('https://checkout.stripe.test/session');
        $updated = $enrollment->fresh();
        $this->assertSame('month', $updated->interval);
        $this->assertSame(2417, $updated->amount_minor);
        $this->assertEquals($this->address(), $updated->delivery_address);
        $this->assertSame($trialEnd->timestamp, $updated->trial_ends_at->timestamp);
        $change = \App\Models\PaidTrialUpgrade::firstOrFail();
        $this->assertEquals($this->address(), $change->delivery_address);
        $this->assertSame('year', $change->interval);
        \Illuminate\Support\Facades\Http::assertSent(fn ($request) => str_ends_with($request->url(), '/checkout/sessions')
            && $request['mode'] === 'payment' && $request['line_items'][0]['price_data']['unit_amount'] === 14500);
    }

    public function test_print_trial_upgrade_rejects_a_previously_charged_enrollment(): void
    {
        (require database_path('migrations/2026_12_14_000002_create_recurring_enrollments_table.php'))->up();
        (require database_path('migrations/2026_12_17_000001_create_recurring_trial_changes_table.php'))->up();
        $user = $this->user(); $current = $this->plan();
        $target = Plan::create(['name' => 'Annual Print', 'duration' => 1, 'duration_type' => 'years', 'price' => 145, 'both_price' => 145, 'status' => 1]);
        $enrollment = \App\Models\RecurringEnrollment::create(['user_id' => $user->id, 'plan_id' => $current->id, 'kind' => 'magazine', 'interval' => 'month',
            'delivery_type' => 'both', 'delivery_address' => $this->address(), 'amount_minor' => 2417, 'currency' => 'usd', 'status' => 'trialing',
            'stripe_subscription_id' => 'sub_upgrade', 'stripe_schedule_id' => 'sub_sched_upgrade', 'starts_at' => now()->subDay(), 'trial_ends_at' => now()->addDays(6)]);
        \App\Models\RecurringPayment::create(['recurring_enrollment_id' => $enrollment->id, 'stripe_invoice_id' => 'in_paid', 'amount_minor' => 2417, 'currency' => 'usd', 'paid_at' => now()]);
        \Illuminate\Support\Facades\Http::fake();
        $this->actingAs($user)->post(route('user.recurring-upgrade.trial', $enrollment), ['plan_id' => $target->id, 'delivery_type' => 'both',
            'expected_amount_minor' => 14500, 'accept_recurring_billing' => 1])->assertStatus(422);
        \Illuminate\Support\Facades\Http::assertNothingSent();
    }

    public function test_trial_upgrade_requires_consent_and_matching_price_before_contacting_stripe(): void
    {
        (require database_path('migrations/2026_12_14_000002_create_recurring_enrollments_table.php'))->up();
        (require database_path('migrations/2026_12_17_000001_create_recurring_trial_changes_table.php'))->up();
        $user = $this->user(); $plan = $this->plan();
        $enrollment = \App\Models\RecurringEnrollment::create(['user_id' => $user->id, 'plan_id' => $plan->id, 'kind' => 'magazine',
            'interval' => 'month', 'delivery_type' => 'digital', 'amount_minor' => 10000, 'currency' => 'usd', 'status' => 'trialing',
            'stripe_subscription_id' => 'sub_upgrade', 'stripe_schedule_id' => 'sub_sched_upgrade', 'starts_at' => now()->subDay(), 'trial_ends_at' => now()->addDays(6)]);
        \Illuminate\Support\Facades\Http::fake();
        $body = ['plan_id' => $plan->id, 'delivery_type' => 'both', 'delivery_address' => $this->address(), 'expected_amount_minor' => 19999, 'accept_recurring_billing' => 1];
        $this->actingAs($user)->post(route('user.recurring-upgrade.trial', $enrollment), $body)->assertStatus(422);
        unset($body['accept_recurring_billing']);
        $this->post(route('user.recurring-upgrade.trial', $enrollment), $body)->assertSessionHasErrors('accept_recurring_billing');
        \Illuminate\Support\Facades\Http::assertNothingSent();
    }

    public function test_trial_cancellation_remains_available_when_plan_change_is_pending(): void
    {
        (require database_path('migrations/2026_12_14_000002_create_recurring_enrollments_table.php'))->up();
        (require database_path('migrations/2026_12_17_000001_create_recurring_trial_changes_table.php'))->up();
        $user = $this->user(); $plan = $this->plan();
        $enrollment = \App\Models\RecurringEnrollment::create(['user_id' => $user->id, 'plan_id' => $plan->id, 'kind' => 'magazine',
            'interval' => 'month', 'delivery_type' => 'digital', 'amount_minor' => 10000, 'currency' => 'usd', 'status' => 'trialing',
            'stripe_subscription_id' => 'sub_upgrade', 'stripe_schedule_id' => 'sub_sched_upgrade', 'starts_at' => now()->subDay(), 'trial_ends_at' => now()->addDays(6)]);
        $change = \App\Models\RecurringTrialChange::create(['recurring_enrollment_id' => $enrollment->id, 'plan_id' => $plan->id,
            'plan_name' => $plan->name, 'interval' => 'year', 'delivery_type' => 'digital', 'amount_minor' => 20000]);
        \Illuminate\Support\Facades\Http::fake(fn ($request) => \Illuminate\Support\Facades\Http::response(['id' => 'sub_sched_upgrade', 'status' => 'active']));
        $this->actingAs($user)->post(route('user.magazine-subscription.cancel', $enrollment))->assertRedirect();
        $this->assertTrue($enrollment->fresh()->cancel_requested);
        $this->assertSame('failed', $change->fresh()->status);
        \Illuminate\Support\Facades\Http::assertSent(fn ($request) => $request->method() === 'POST' && str_ends_with($request->url(), '/subscription_schedules/sub_sched_upgrade/cancel'));
    }

    public function test_magazine_trial_shows_upgrade_actions_only_for_eligible_plans(): void
    {
        (require database_path('migrations/2026_12_14_000002_create_recurring_enrollments_table.php'))->up();
        $user = $this->user();
        $plan = $this->plan();
        $plan->update(['offering_key' => 'monthly-digital']);
        $annual = Plan::create(['name' => 'Annual Digital', 'offering_key' => 'annual-digital', 'duration' => 1,
            'duration_type' => 'years', 'price' => 200, 'digital_price' => 200, 'status' => 1]);
        $enrollment = \App\Models\RecurringEnrollment::create([
            'user_id' => $user->id, 'plan_id' => $plan->id, 'kind' => 'magazine', 'interval' => 'month',
            'delivery_type' => 'digital', 'amount_minor' => 10000, 'currency' => 'usd', 'status' => 'trialing',
            'starts_at' => now(), 'trial_ends_at' => now()->addDays(7), 'period_ends_at' => now()->addDays(7),
            'stripe_subscription_id' => 'sub_trial', 'stripe_schedule_id' => 'sub_sched_trial',
        ]);
        config(['services.stripe.secret' => null]);
        $response = $this->actingAs($user)->get(route('user.subscriptions'));
        $response->assertOk()->assertSee('Upgrade Plan')->assertSee('Upgrade plan')
            ->assertSee(route('user.recurring-upgrade.trial', $enrollment), false)
            ->assertSee('name="plan_id" value="'.$annual->id.'"', false)
            ->assertSee('name="expected_amount_minor" value="20000"', false)
            ->assertSee('Pay the full new plan price now')->assertSee('Current package');
        $enrollment->update(['cancel_requested' => true]);
        $this->get(route('user.subscriptions'))->assertOk()->assertDontSee('Upgrade Plan')
            ->assertDontSee(route('user.recurring-upgrade.trial', $enrollment), false);
        $enrollment->update(['cancel_requested' => false, 'delivery_type' => 'both', 'amount_minor' => 15000]);
        $this->get(route('user.subscriptions'))->assertOk()->assertDontSee('Upgrade Plan')
            ->assertDontSee(route('user.recurring-upgrade.trial', $enrollment), false);
    }

    public function test_print_trial_shows_annual_print_upgrade_and_reuses_its_delivery_address(): void
    {
        (require database_path('migrations/2026_12_14_000002_create_recurring_enrollments_table.php'))->up();
        $user = $this->user();
        $plan = $this->plan();
        $plan->update(['offering_key' => 'monthly-print']);
        $annual = Plan::create(['name' => 'Annual Print', 'offering_key' => 'annual-print', 'duration' => 1,
            'duration_type' => 'years', 'price' => 145, 'both_price' => 145, 'status' => 1]);
        $enrollment = \App\Models\RecurringEnrollment::create(['user_id' => $user->id, 'plan_id' => $plan->id,
            'kind' => 'magazine', 'interval' => 'month', 'delivery_type' => 'both', 'delivery_address' => $this->address(),
            'amount_minor' => 2417, 'currency' => 'usd', 'status' => 'trialing', 'starts_at' => now(), 'trial_ends_at' => now()->addDays(7),
            'period_ends_at' => now()->addDays(7), 'stripe_subscription_id' => 'sub_trial', 'stripe_schedule_id' => 'sub_sched_trial']);
        config(['services.stripe.secret' => null]);
        $this->actingAs($user)->get(route('user.subscriptions'))->assertOk()->assertSee('Upgrade Plan')
            ->assertSee(route('user.recurring-upgrade.trial', $enrollment), false)
            ->assertSee('name="plan_id" value="'.$annual->id.'"', false)
            ->assertSee('Pay the full new plan price now');
    }

    public function test_annual_digital_trial_can_review_annual_print_upgrade(): void
    {
        (require database_path('migrations/2026_12_14_000002_create_recurring_enrollments_table.php'))->up();
        $user = $this->user();
        $plan = $this->plan();
        $plan->update(['offering_key' => 'annual-digital', 'duration' => 1, 'duration_type' => 'years', 'digital_price' => 49]);
        $target = Plan::create(['name' => 'Annual Print', 'offering_key' => 'annual-print', 'duration' => 1,
            'duration_type' => 'years', 'price' => 145, 'both_price' => 145, 'status' => 1]);
        $enrollment = \App\Models\RecurringEnrollment::create(['user_id' => $user->id, 'plan_id' => $plan->id,
            'kind' => 'magazine', 'interval' => 'year', 'delivery_type' => 'digital', 'amount_minor' => 4900,
            'currency' => 'usd', 'status' => 'trialing', 'starts_at' => now()->subDay(), 'trial_ends_at' => now()->addDays(6),
            'period_ends_at' => now()->addDays(6), 'stripe_subscription_id' => 'sub_annual_trial', 'stripe_schedule_id' => 'sub_sched_annual_trial']);
        config(['services.stripe.secret' => null]);
        $this->actingAs($user)->get(route('user.subscriptions'))->assertOk()->assertSee('Upgrade Plan')
            ->assertSee(route('user.recurring-upgrade.trial', $enrollment), false)
            ->assertSee('name="plan_id" value="'.$target->id.'"', false)
            ->assertSee('Pay the full new plan price now')->assertSee('I agree to pay USD 145.00 now')
            ->assertSee('automatic renewal on '.$enrollment->starts_at->copy()->addYearNoOverflow()->format('d M Y'))
            ->assertSee('onsubmit="return openDeliveryDialog(this)"', false);
    }

    public function test_annual_upgrade_quote_preserves_local_subscription_end_and_expires_stale_quote(): void
    {
        foreach (['2026_12_14_000002_create_recurring_enrollments_table', '2026_12_17_000002_create_scheduled_membership_changes_table', '2026_12_17_000003_create_prepaid_founders_changes_table', '2026_12_17_000005_create_prepaid_magazine_changes_table', '2026_12_18_000001_create_annual_magazine_upgrades_table', '2026_12_20_000002_generalize_annual_magazine_upgrades'] as $migration) {
            (require database_path('migrations/'.$migration.'.php'))->up();
        }
        $user = $this->user();
        $plan = $this->plan();
        $enrollment = \App\Models\RecurringEnrollment::create(['user_id' => $user->id, 'plan_id' => $plan->id, 'kind' => 'magazine', 'interval' => 'year', 'delivery_type' => 'both', 'amount_minor' => 14500, 'currency' => 'usd', 'status' => 'active', 'starts_at' => now()->subMonth(), 'period_ends_at' => now()->addMonths(11)->startOfSecond(), 'stripe_subscription_id' => 'sub_timezone']);
        \App\Models\RecurringPayment::create(['recurring_enrollment_id' => $enrollment->id, 'stripe_invoice_id' => 'in_timezone', 'amount_minor' => 14500, 'currency' => 'usd', 'paid_at' => now()]);
        $service = app(\App\Services\AnnualMagazineUpgradeService::class);
        $upgrade = $service->prepare($user, $enrollment, null, 14900, [], 'founders', 'digital');
        $this->assertTrue($upgrade->fresh()->period_end->equalTo($enrollment->fresh()->period_ends_at));
        $upgrade->update(['period_end' => $enrollment->period_ends_at->copy()->subHours(2)]);
        $this->assertSame(['expired' => true], $service->checkout($user, $upgrade));
        $this->assertSame('expired', $upgrade->fresh()->status);
    }

    public function test_annual_upgrade_review_opens_confirmation_on_subscription_page(): void
    {
        (require database_path('migrations/2026_12_14_000002_create_recurring_enrollments_table.php'))->up();
        (require database_path('migrations/2026_12_18_000001_create_annual_magazine_upgrades_table.php'))->up();
        $user = $this->user();
        $plan = $this->plan();
        $enrollment = \App\Models\RecurringEnrollment::create(['user_id' => $user->id, 'plan_id' => $plan->id, 'kind' => 'magazine', 'interval' => 'year', 'delivery_type' => 'digital', 'amount_minor' => 4900, 'currency' => 'usd', 'status' => 'active', 'starts_at' => now()->subMonth(), 'period_ends_at' => now()->addMonths(11), 'stripe_subscription_id' => 'sub_popup']);
        $upgrade = \App\Models\AnnualMagazineUpgrade::create(['user_id' => $user->id, 'enrollment_id' => $enrollment->id, 'target_kind' => 'founders', 'target_type' => 'digital', 'amount_minor' => 392, 'target_amount_minor' => 14900, 'currency' => 'usd', 'period_end' => $enrollment->period_ends_at, 'status' => 'pending']);
        $url = route('user.subscriptions', ['annual_upgrade' => $upgrade->id]);
        $this->actingAs($user)->get(route('user.magazine.annual-upgrade.review', $upgrade))->assertRedirect($url);
        $this->get($url)->assertOk()->assertSee('annual-upgrade-dialog', false)->assertSee('USD 3.92')->assertSee('USD 149.00')->assertSee('name="accept_upgrade"', false)->assertSee('data-confirmed-upgrade', false);
    }

    public function test_paid_annual_digital_shows_print_upgrade_review_and_delivery_dialog(): void
    {
        (require database_path('migrations/2026_12_14_000002_create_recurring_enrollments_table.php'))->up();
        (require database_path('migrations/2026_12_18_000001_create_annual_magazine_upgrades_table.php'))->up();
        $user = $this->user();
        $plan = $this->plan();
        $plan->update(['offering_key' => 'annual-digital', 'duration' => 1, 'duration_type' => 'years', 'digital_price' => 49]);
        $target = Plan::create(['name' => 'Annual Print', 'offering_key' => 'annual-print', 'duration' => 1,
            'duration_type' => 'years', 'price' => 145, 'both_price' => 145, 'status' => 1]);
        $enrollment = \App\Models\RecurringEnrollment::create(['user_id' => $user->id, 'plan_id' => $plan->id,
            'kind' => 'magazine', 'interval' => 'year', 'delivery_type' => 'digital', 'amount_minor' => 4900,
            'currency' => 'usd', 'status' => 'active', 'starts_at' => now()->subMonth(), 'trial_ends_at' => now()->subWeeks(3),
            'period_ends_at' => now()->addMonths(11), 'stripe_subscription_id' => 'sub_annual_paid']);
        \App\Models\RecurringPayment::create(['recurring_enrollment_id' => $enrollment->id, 'stripe_invoice_id' => 'in_annual_ui',
            'amount_minor' => 4900, 'currency' => 'usd', 'paid_at' => now()->subWeeks(3)]);
        config(['services.stripe.secret' => null]);
        $this->actingAs($user)->get(route('user.subscriptions'))->assertOk()->assertSee('Upgrade Plan')
            ->assertSee(route('user.magazine.annual-upgrade.prepare', $enrollment), false)
            ->assertSee('name="target_plan_id" value="'.$target->id.'"', false)
            ->assertSee('name="consented_amount" value="14500"', false)
            ->assertSee('The prorated difference for your remaining period will be shown before payment')
            ->assertSee('onsubmit="return openDeliveryDialog(this)"', false)
            ->assertSee('Print delivery address');
        $upgrade = \App\Models\AnnualMagazineUpgrade::create(['user_id' => $user->id, 'enrollment_id' => $enrollment->id,
            'plan_id' => $target->id, 'delivery_address' => $this->address(), 'amount_minor' => 8800,
            'target_amount_minor' => 14500, 'currency' => 'usd', 'period_end' => $enrollment->period_ends_at, 'status' => 'pending']);
        $this->get(route('user.subscriptions'))->assertOk()->assertSee('awaiting confirmation or payment')
            ->assertSee('USD 88.00')->assertSee(route('user.magazine.annual-upgrade.cancel', $upgrade), false);
        $upgrade->update(['status' => 'paid']);
        $this->get(route('user.subscriptions'))->assertOk()->assertSee('upgrade payment was received')
            ->assertDontSee(route('user.magazine.annual-upgrade.cancel', $upgrade), false);
        $upgrade->update(['status' => 'canceled']);
        $enrollment->update(['cancel_requested' => true]);
        $this->get(route('user.subscriptions'))->assertOk()
            ->assertDontSee(route('user.magazine.annual-upgrade.prepare', $enrollment), false);
    }

    public function test_trial_upgrade_dashboard_allows_resume_or_abandon_and_shows_paid_processing(): void
    {
        (require database_path('migrations/2026_12_14_000002_create_recurring_enrollments_table.php'))->up();
        (require database_path('migrations/2026_12_18_000002_create_paid_trial_upgrades_table.php'))->up();
        (require database_path('migrations/2026_12_19_000004_add_stripe_token_to_paid_trial_upgrades.php'))->up();
        $user = $this->user();
        $plan = $this->plan();
        $plan->update(['offering_key' => 'monthly-digital']);
        $enrollment = \App\Models\RecurringEnrollment::create(['user_id' => $user->id, 'plan_id' => $plan->id,
            'kind' => 'magazine', 'interval' => 'month', 'delivery_type' => 'digital', 'amount_minor' => 499,
            'currency' => 'usd', 'status' => 'trialing', 'starts_at' => now()->subDay(), 'trial_ends_at' => now()->addDays(6),
            'period_ends_at' => now()->addDays(6), 'stripe_subscription_id' => 'sub_trial_pending', 'stripe_schedule_id' => 'sched_trial_pending']);
        $change = \App\Models\PaidTrialUpgrade::create(['user_id' => $user->id, 'source_enrollment_id' => $enrollment->id,
            'kind' => 'founders', 'interval' => 'month', 'amount_minor' => 1500, 'currency' => 'usd',
            'starts_at' => now()->subDay(), 'ends_at' => now()->addMonth(), 'trial_ends_at' => now()->addDays(6),
            'original_phases' => [], 'customer_id' => 'cus_trial_ui', 'status' => 'pending']);
        config(['services.stripe.secret' => null]);
        $this->actingAs($user)->get(route('user.subscriptions'))->assertOk()
            ->assertSee('Your upgrade checkout is pending for USD 15.00 / month')
            ->assertSee(route('user.paid-trial.resume', $change), false)
            ->assertSee(route('user.paid-trial.abandon', $change), false)
            ->assertDontSee(route('user.magazine-subscription.cancel', $enrollment), false);
        $change->update(['status' => 'paid']);
        $this->get(route('user.subscriptions'))->assertOk()->assertSee('Your upgrade payment was received')
            ->assertDontSee(route('user.paid-trial.abandon', $change), false);
        $target = \App\Models\RecurringEnrollment::create(['user_id' => $user->id, 'kind' => 'founders', 'interval' => 'month',
            'amount_minor' => 1500, 'currency' => 'usd', 'status' => 'active', 'starts_at' => now()->subDay(),
            'period_ends_at' => now()->addMonth(), 'stripe_subscription_id' => 'sub_founders_target']);
        $enrollment->update(['status' => 'canceled', 'cancel_requested' => true, 'period_ends_at' => now()->subSecond()]);
        $change->update(['target_enrollment_id' => $target->id]);
        $this->get(route('user.subscriptions'))->assertOk()->assertSee('Your upgrade payment was received')
            ->assertDontSee(route('user.founders.cancel', $target), false);
    }

    public function test_saved_cards_use_the_customer_on_the_owned_recurring_subscription(): void
    {
        (require database_path('migrations/2026_12_14_000002_create_recurring_enrollments_table.php'))->up();
        $user = $this->user();
        $enrollment = \App\Models\RecurringEnrollment::create(['user_id' => $user->id, 'kind' => 'magazine', 'interval' => 'month',
            'delivery_type' => 'digital', 'amount_minor' => 499, 'currency' => 'usd', 'status' => 'active', 'stripe_subscription_id' => 'sub_card']);
        \Illuminate\Support\Facades\Http::fake(function ($request) use ($enrollment, $user) {
            if (str_ends_with($request->url(), '/subscriptions/sub_card')) return \Illuminate\Support\Facades\Http::response([
                'id' => 'sub_card', 'customer' => 'cus_plan', 'default_payment_method' => 'pm_plan',
                'metadata' => ['magazine_enrollment_id' => (string) $enrollment->id, 'user_id' => (string) $user->id]]);
            if (str_ends_with($request->url(), '/customers/cus_plan')) return \Illuminate\Support\Facades\Http::response(['id' => 'cus_plan', 'invoice_settings' => []]);
            return \Illuminate\Support\Facades\Http::response(['data' => [
                ['id' => 'pm_plan', 'customer' => 'cus_plan', 'card' => ['brand' => 'visa', 'last4' => '4242', 'exp_month' => 12, 'exp_year' => 2030]],
                ['id' => 'pm_other', 'customer' => 'cus_other', 'card' => ['brand' => 'visa', 'last4' => '9999']],
            ], 'has_more' => false]);
        });
        $cards = app(\App\Services\SavedPaymentMethodsService::class)->forUser($user, $enrollment);
        $this->assertCount(1, $cards);
        $this->assertSame('4242', $cards[0]['last4']);
        $this->assertTrue($cards[0]['subscription_default']);
        $this->assertArrayNotHasKey('id', $cards[0]);
        $enrollment->update(['period_ends_at' => now()->addDays(20)]);
        $this->actingAs($user)->get(route('user.subscriptions'))->assertOk()
            ->assertDontSee('Saved cards')->assertDontSee('ending in 4242')->assertDontSee('ending in 9999');
    }

    public function test_saved_cards_reject_another_users_subscription(): void
    {
        (require database_path('migrations/2026_12_14_000002_create_recurring_enrollments_table.php'))->up();
        $user = $this->user();
        $other = User::create(['name' => 'Other', 'email' => 'other-card@example.com', 'password' => 'password']);
        $enrollment = \App\Models\RecurringEnrollment::create(['user_id' => $other->id, 'kind' => 'founders', 'interval' => 'month',
            'amount_minor' => 1500, 'currency' => 'usd', 'status' => 'active', 'stripe_subscription_id' => 'sub_other']);
        \Illuminate\Support\Facades\Http::fake();
        try { app(\App\Services\SavedPaymentMethodsService::class)->forUser($user, $enrollment); $this->fail('Another user’s cards were requested.'); }
        catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) { $this->assertSame(403, $exception->getStatusCode()); }
        \Illuminate\Support\Facades\Http::assertNothingSent();
    }

    public function test_returning_subscriber_requires_paid_checkout_before_access_and_records_payment(): void
    {
        (require database_path('migrations/2026_12_14_000002_create_recurring_enrollments_table.php'))->up();
        $user = $this->user(); $plan = $this->plan();
        $enrollment = \App\Models\RecurringEnrollment::create(['user_id' => $user->id, 'plan_id' => $plan->id,
            'kind' => 'magazine', 'interval' => 'month', 'delivery_type' => 'digital', 'amount_minor' => 10000,
            'currency' => 'usd', 'status' => 'pending', 'stripe_checkout_session_id' => 'cs_returning']);
        $metadata = ['magazine_enrollment_id' => (string) $enrollment->id, 'user_id' => (string) $user->id];
        $session = ['id' => 'cs_returning', 'mode' => 'subscription', 'status' => 'complete',
            'payment_status' => 'unpaid', 'subscription' => 'sub_returning', 'metadata' => $metadata];
        $service = app(\App\Services\MagazineRecurringService::class);
        try { $service->confirm($session); $this->fail('Unpaid checkout granted access.'); }
        catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) { $this->assertSame(422, $exception->getStatusCode()); }
        $this->assertNull($enrollment->fresh()->stripe_subscription_id);
        $timestamp = now()->timestamp;
        \Illuminate\Support\Facades\Http::fake(function ($request) use ($metadata, $timestamp) {
            if (str_ends_with($request->url(), '/subscriptions/sub_returning')) return \Illuminate\Support\Facades\Http::response([
                'id' => 'sub_returning', 'status' => 'active', 'metadata' => $metadata,
                'current_period_start' => $timestamp, 'latest_invoice' => 'in_returning',
            ]);
            return \Illuminate\Support\Facades\Http::response(['id' => 'in_returning', 'status' => 'paid', 'subscription' => 'sub_returning',
                'amount_paid' => 10000, 'currency' => 'usd', 'created' => $timestamp,
                'lines' => ['data' => [['type' => 'subscription', 'period' => ['start' => $timestamp]]]]]);
        });
        $session['payment_status'] = 'paid';
        $service->confirm($session); $service->confirm($session);
        $this->assertSame('active', $enrollment->fresh()->status);
        $this->assertTrue($enrollment->fresh()->period_ends_at->isFuture());
        $this->assertSame(1, \App\Models\RecurringPayment::where('recurring_enrollment_id', $enrollment->id)->count());
    }

    public function test_returning_subscriber_can_cancel_renewal_without_losing_paid_access(): void
    {
        (require database_path('migrations/2026_12_14_000002_create_recurring_enrollments_table.php'))->up();
        $user = $this->user(); $plan = $this->plan();
        $enrollment = \App\Models\RecurringEnrollment::create(['user_id' => $user->id, 'plan_id' => $plan->id,
            'kind' => 'magazine', 'interval' => 'month', 'delivery_type' => 'digital', 'amount_minor' => 10000,
            'currency' => 'usd', 'status' => 'active', 'stripe_subscription_id' => 'sub_returning',
            'starts_at' => now()->subDay(), 'period_ends_at' => now()->addDays(29)]);
        \Illuminate\Support\Facades\Http::fake(['https://api.stripe.com/v1/subscriptions/sub_returning' => \Illuminate\Support\Facades\Http::response(['id' => 'sub_returning'])]);
        $this->actingAs($user)->post(route('user.magazine-subscription.cancel', $enrollment))->assertRedirect();
        \Illuminate\Support\Facades\Http::assertSent(fn ($request) => $request['cancel_at_period_end'] === 'true');
        $this->assertTrue($enrollment->fresh()->cancel_requested);
        $this->assertTrue($user->activeMagazineEnrollments()->whereKey($enrollment->id)->exists());
    }

    public function test_canceled_magazine_can_be_purchased_again_after_access_ends_even_if_stripe_status_is_stale(): void
    {
        (require database_path('migrations/2026_12_14_000002_create_recurring_enrollments_table.php'))->up();
        $user = $this->user(); $plan = $this->plan();
        $plan->update(['offering_key' => '0d1dfbf2-c8bd-412a-8e49-52a02c9ba675']);
        $old = \App\Models\RecurringEnrollment::create(['user_id' => $user->id, 'plan_id' => $plan->id, 'kind' => 'magazine', 'interval' => 'month', 'delivery_type' => 'digital', 'amount_minor' => 10000, 'currency' => 'usd', 'status' => 'active', 'cancel_requested' => true, 'trial_ends_at' => now()->subDays(20), 'period_ends_at' => now()->addDay(), 'stripe_subscription_id' => 'sub_old', 'stripe_schedule_id' => 'sub_sched_old']);
        \Illuminate\Support\Facades\Http::fake(fn ($request) => str_ends_with($request->url(), '/customers')
            ? \Illuminate\Support\Facades\Http::response(['id' => 'cus_new'])
            : \Illuminate\Support\Facades\Http::response(['id' => 'cs_test_new', 'url' => 'https://checkout.stripe.com/new']));
        $body = ['delivery_type' => 'digital', 'accept_recurring_billing' => '1'];
        $this->actingAs($user)->post(route('user.subscribe', $plan), $body)->assertSessionHasErrors('plan');
        \Illuminate\Support\Facades\Http::assertNothingSent();
        $this->travel(2)->days();
        $this->get(route('user.subscriptions'))->assertOk()->assertSee('Get monthly')->assertDontSee('You can choose another plan when your current subscription ends.');
        $this->post(route('user.subscribe', $plan), $body)->assertRedirect('https://checkout.stripe.com/new');
        $this->assertSame(2, \App\Models\RecurringEnrollment::where('user_id', $user->id)->count());
        $this->assertSame('active', $old->fresh()->status);
        \Illuminate\Support\Facades\Http::assertSent(fn ($r) => str_ends_with($r->url(), '/checkout/sessions') && $r['mode'] === 'subscription');
    }

    public function test_canceled_founders_can_be_purchased_again_after_access_ends_even_if_stripe_status_is_stale(): void
    {
        (require database_path('migrations/2026_12_14_000002_create_recurring_enrollments_table.php'))->up();
        $user = $this->user();
        \App\Models\RecurringEnrollment::create(['user_id' => $user->id, 'kind' => 'founders', 'interval' => 'month', 'amount_minor' => 1500, 'currency' => 'usd', 'status' => 'active', 'cancel_requested' => true, 'trial_ends_at' => now()->subDays(20), 'period_ends_at' => now()->subDay(), 'stripe_subscription_id' => 'sub_founders_old', 'stripe_schedule_id' => 'sub_sched_founders_old']);
        \Illuminate\Support\Facades\Http::fake(fn ($request) => str_ends_with($request->url(), '/customers')
            ? \Illuminate\Support\Facades\Http::response(['id' => 'cus_founders_new'])
            : \Illuminate\Support\Facades\Http::response(['id' => 'cs_test_founders_new', 'url' => 'https://checkout.stripe.com/new']));
        $this->actingAs($user)->post(route('user.founders.checkout'), ['interval' => 'month', 'accept_recurring' => '1', 'monthly_amount_minor' => 1500, 'annual_amount_minor' => 14900])->assertRedirect('https://checkout.stripe.com/new');
        $this->assertSame(2, \App\Models\RecurringEnrollment::where('user_id', $user->id)->count());
        \Illuminate\Support\Facades\Http::assertSent(fn ($r) => str_ends_with($r->url(), '/checkout/sessions') && $r['mode'] === 'subscription');
    }

    public function test_article_reading_progress_is_saved_per_user_and_never_moves_backwards(): void
    {
        (require database_path('migrations/2026_12_16_000002_add_progress_to_reading_histories_table.php'))->up();
        $user = $this->user(); RegistrationTrial::grant($user);
        $article = Article::create(['title' => 'Progress story', 'issue_id' => $this->issue()->id, 'status' => 'published']);
        $this->actingAs($user)->get(route('user.article', $article))->assertOk();
        $this->get(route('user.subscriptions'))->assertOk()->assertSee('0% read')
            ->assertSee('aria-valuenow="0"', false)->assertSee('.library-progress-track span', false);
        $this->postJson(route('user.article.reading-progress', $article), ['progress_percent' => 65, 'reading_seconds' => 15])->assertNoContent();
        $this->postJson(route('user.article.reading-progress', $article), ['progress_percent' => 30, 'reading_seconds' => 15])->assertNoContent();
        $history = \App\Models\ReadingHistory::where('user_id', $user->id)->firstOrFail();
        $this->assertSame(65, $history->progress_percent);
        $this->assertSame(30, $history->reading_seconds);
        $this->get(route('user.subscriptions'))->assertOk()->assertSee('65% read')->assertSee('aria-valuenow="65"', false)->assertDontSee('Reading time:')->assertDontSee('Progress unavailable in the magazine reader.');
        $this->postJson(route('user.article.reading-progress', $article), ['progress_percent' => 101, 'reading_seconds' => 21])->assertUnprocessable();
        $other = User::create(['name' => 'Other reader', 'email' => 'other-progress@example.com', 'password' => 'password']);
        $this->actingAs($other)->postJson(route('user.article.reading-progress', $article), ['progress_percent' => 100, 'reading_seconds' => 10])->assertForbidden();
        $this->assertSame(65, $history->fresh()->progress_percent);
    }

    public function test_founders_access_requires_verified_trial_or_paid_period(): void
    {
        (require database_path('migrations/2026_12_14_000002_create_recurring_enrollments_table.php'))->up();
        $user = $this->user();
        $e = \App\Models\RecurringEnrollment::create(['user_id' => $user->id, 'kind' => 'founders', 'interval' => 'month', 'amount_minor' => 1500, 'currency' => 'usd', 'status' => 'trialing', 'starts_at' => now(), 'trial_ends_at' => now()->addDays(7), 'period_ends_at' => now()->addDays(7), 'stripe_subscription_id' => 'sub_founders']);
        $this->assertTrue($user->hasActiveDigitalSubscription());
        $this->assertTrue($user->hasActiveSubscription());
        $this->assertTrue($user->canReadMagazine($this->issue()));
        $this->travel(8)->days();
        $this->assertFalse($user->hasActiveDigitalSubscription());
        $e->update(['status' => 'active', 'period_ends_at' => now()->addDays(10)]);
        $this->assertFalse($user->hasActiveDigitalSubscription());
        \App\Models\RecurringPayment::create(['recurring_enrollment_id' => $e->id, 'stripe_invoice_id' => 'in_verified', 'amount_minor' => 1500, 'currency' => 'usd', 'paid_at' => now()]);
        $this->assertTrue($user->hasActiveDigitalSubscription());
        $e->update(['status' => 'past_due']);
        $this->assertTrue($user->hasActiveDigitalSubscription());
        $this->travel(11)->days();
        $this->assertFalse($user->hasActiveDigitalSubscription());
    }

    public function test_admin_plan_list_includes_active_founders_circle_and_its_settings_link(): void
    {
        \Illuminate\Support\Facades\View::share('errors', new \Illuminate\Support\ViewErrorBag());
        $this->withoutMiddleware()->get(route('admin.plans.index'))
            ->assertOk()->assertSee('Founders Circle')->assertSee('USD 15.00')->assertSee('USD 149.00')
            ->assertSee(route('admin.founders-circle.edit'));

        \App\Models\FoundersCircleSetting::findOrFail(1)->update(['is_active' => false]);
        $this->withoutMiddleware()->get(route('admin.plans.index'))
            ->assertOk()->assertSee('Founders Circle settings')->assertDontSee('USD 149.00');
    }

    public function test_admin_can_change_founders_prices_without_changing_existing_enrollment(): void
    {
        (require database_path('migrations/2026_12_14_000002_create_recurring_enrollments_table.php'))->up();
        $user = $this->user();
        $e = \App\Models\RecurringEnrollment::create(['user_id' => $user->id, 'kind' => 'founders', 'interval' => 'month', 'amount_minor' => 1500, 'currency' => 'usd', 'status' => 'active']);
        $this->withoutMiddleware()->put(route('admin.founders-circle.update'), ['monthly_price' => '20.50', 'annual_price' => '199.00', 'is_active' => '1'])->assertRedirect(route('admin.founders-circle.edit'));
        $this->assertSame(2050, \App\Models\FoundersCircleSetting::findOrFail(1)->monthly_amount_minor);
        $this->assertSame(1500, $e->fresh()->amount_minor);
    }

    public function test_founders_checkout_uses_current_admin_price_and_rejects_stale_consent(): void
    {
        (require database_path('migrations/2026_12_14_000002_create_recurring_enrollments_table.php'))->up();
        $user = $this->user();
        \App\Models\FoundersCircleSetting::findOrFail(1)->update(['monthly_amount_minor' => 2050]);
        \Illuminate\Support\Facades\Http::fake(fn ($request) => str_ends_with($request->url(), '/customers')
            ? \Illuminate\Support\Facades\Http::response(['id' => 'cus_price'])
            : \Illuminate\Support\Facades\Http::response(['id' => 'cs_test_price', 'url' => 'https://checkout.stripe.com/test']));
        $this->actingAs($user)->from(route('user.subscriptions'))->post(route('user.founders.checkout'), ['interval' => 'month', 'accept_recurring' => '1', 'monthly_amount_minor' => 1500, 'annual_amount_minor' => 14900])->assertRedirect(route('user.subscriptions'))->assertSessionHas('error');
        \Illuminate\Support\Facades\Http::assertNothingSent();
        $this->post(route('user.founders.checkout'), ['interval' => 'month', 'accept_recurring' => '1', 'monthly_amount_minor' => 2050, 'annual_amount_minor' => 14900])->assertRedirect('https://checkout.stripe.com/test');
        $this->assertSame(2050, \App\Models\RecurringEnrollment::firstOrFail()->amount_minor);
    }

    public function test_recurring_magazine_access_is_limited_to_verified_trial_or_paid_period(): void
    {
        (require database_path('migrations/2026_12_14_000002_create_recurring_enrollments_table.php'))->up();
        $user = $this->user(); $plan = $this->plan();
        $enrollment = \App\Models\RecurringEnrollment::create([
            'user_id' => $user->id, 'plan_id' => $plan->id, 'kind' => 'magazine', 'interval' => 'month',
            'delivery_type' => 'both', 'amount_minor' => 20000, 'currency' => 'usd',
            'status' => 'pending', 'trial_ends_at' => now()->addDays(7), 'period_ends_at' => now()->addDays(7),
        ]);
        $this->assertFalse($user->hasActiveDigitalSubscription());
        $enrollment->update(['status' => 'trialing', 'stripe_subscription_id' => 'sub_trial']);
        $this->assertTrue($user->hasActiveSubscription());
        $this->assertTrue($user->hasActiveDigitalSubscription());
        $this->assertTrue($user->hasCurrentPackage($plan->id, 'both'));
        $enrollment->update(['status' => 'canceled', 'cancel_requested' => true]);
        $this->assertTrue($user->hasActiveDigitalSubscription());
        $this->travel(8)->days();
        $this->assertFalse($user->hasActiveDigitalSubscription());
        $enrollment->update(['status' => 'active', 'cancel_requested' => false, 'period_ends_at' => now()->addDays(20)]);
        $this->assertTrue($user->hasActiveDigitalSubscription());
        $enrollment->update(['status' => 'past_due']);
        $this->assertTrue($user->hasActiveDigitalSubscription());
        $this->travel(21)->days();
        $this->assertFalse($user->hasActiveDigitalSubscription());
    }

    public function test_founders_setup_creates_one_schedule_records_paid_invoice_and_cancels(): void
    {
        (require database_path('migrations/2026_12_14_000002_create_recurring_enrollments_table.php'))->up();
        $this->withoutMiddleware(\App\Http\Middleware\ApiTokenAuth::class);
        $user = $this->user();
        $metadata = ['founders_enrollment_id' => '1', 'user_id' => (string) $user->id];
        \Illuminate\Support\Facades\Http::fake(function ($request) use ($metadata) {
            $url = $request->url();
            if (str_ends_with($url, '/customers')) return \Illuminate\Support\Facades\Http::response(['id' => 'cus_founders']);
            if (str_ends_with($url, '/checkout/sessions') && $request->method() === 'POST') return \Illuminate\Support\Facades\Http::response(['id' => 'cs_test_founders', 'url' => 'https://checkout.stripe.com/test']);
            if (str_ends_with($url, '/checkout/sessions/cs_test_founders')) return \Illuminate\Support\Facades\Http::response(['id' => 'cs_test_founders', 'mode' => 'setup', 'status' => 'complete', 'customer' => 'cus_founders', 'setup_intent' => 'seti_founders', 'metadata' => $metadata]);
            if (str_ends_with($url, '/setup_intents/seti_founders')) return \Illuminate\Support\Facades\Http::response(['status' => 'succeeded', 'customer' => 'cus_founders', 'payment_method' => 'pm_founders']);
            if (str_ends_with($url, '/prices')) return \Illuminate\Support\Facades\Http::response(['id' => 'price_founders']);
            if (str_ends_with($url, '/subscription_schedules') && $request->method() === 'POST') return \Illuminate\Support\Facades\Http::response(['id' => 'sub_sched_founders', 'subscription' => 'sub_founders']);
            if (str_ends_with($url, '/subscription_schedules/sub_sched_founders/cancel')) return \Illuminate\Support\Facades\Http::response(['status' => 'canceled']);
            if (str_ends_with($url, '/subscription_schedules/sub_sched_founders')) return \Illuminate\Support\Facades\Http::response(['status' => 'active']);
            throw new \RuntimeException('Unexpected Stripe request: '.$url);
        });
        $this->actingAs($user)->post(route('user.founders.checkout'), ['interval' => 'month', 'accept_recurring' => '1', 'monthly_amount_minor' => 1500, 'annual_amount_minor' => 14900])->assertRedirect('https://checkout.stripe.com/test');
        $this->get(route('user.founders.success', ['session_id' => 'cs_test_founders']))->assertRedirect(route('user.subscriptions'));
        $this->get(route('user.founders.success', ['session_id' => 'cs_test_founders']))->assertRedirect();
        $enrollment = \App\Models\RecurringEnrollment::firstOrFail();
        $this->assertSame('trialing', $enrollment->status);
        \Illuminate\Support\Facades\Http::assertSentCount(7);
        \Illuminate\Support\Facades\Http::assertSent(function ($request) use ($enrollment) {
            return str_ends_with($request->url(), '/subscription_schedules') && $request['phases'][0]['trial_end'] === $enrollment->starts_at->copy()->addDays(7)->timestamp
                && $request['phases'][1]['end_date'] === $enrollment->starts_at->copy()->addMonthNoOverflow()->timestamp;
        });
        $service = app(\App\Services\FoundersCircleService::class);
        $subscription = ['id' => 'sub_founders', 'status' => 'active', 'metadata' => $metadata];
        $invoice = ['id' => 'in_founders', 'subscription' => 'sub_founders', 'status' => 'paid', 'amount_paid' => 1500, 'currency' => 'usd'];
        $service->recordPaidInvoice($invoice, $subscription);
        $service->recordPaidInvoice($invoice, $subscription);
        $this->assertSame(1, \App\Models\RecurringPayment::count());
        $this->post(route('user.founders.cancel', $enrollment))->assertRedirect(route('user.subscriptions'));
        $this->assertTrue($enrollment->fresh()->cancel_requested);
    }

    public function test_founders_checkout_requires_consent_and_cancellation_checks_owner(): void
    {
        (require database_path('migrations/2026_12_14_000002_create_recurring_enrollments_table.php'))->up();
        $this->withoutMiddleware(\App\Http\Middleware\ApiTokenAuth::class);
        $owner = $this->user();
        $other = User::create(['name' => 'Other', 'email' => 'other-founders@example.com', 'password' => 'password']);
        $enrollment = \App\Models\RecurringEnrollment::create(['user_id' => $owner->id, 'kind' => 'founders', 'interval' => 'year', 'amount_minor' => 14900, 'currency' => 'usd', 'status' => 'trialing', 'stripe_schedule_id' => 'sub_sched_owner', 'stripe_subscription_id' => 'sub_owner']);
        \Illuminate\Support\Facades\Http::fake();
        $this->actingAs($other)->post(route('user.founders.checkout'), ['interval' => 'month'])->assertSessionHasErrors('accept_recurring');
        $this->post(route('user.founders.cancel', $enrollment))->assertForbidden();
        $this->assertFalse($enrollment->fresh()->cancel_requested);
        \Illuminate\Support\Facades\Http::assertNothingSent();
    }

    public function test_founders_checkout_is_visible_even_when_no_magazine_plans_exist(): void
    {
        (require database_path('migrations/2026_12_14_000002_create_recurring_enrollments_table.php'))->up();
        $this->actingAs($this->user())->get(route('user.subscriptions'))->assertOk()->assertSee('value="founders"', false)
            ->assertSee('Founders Circle')->assertSee('USD 15.00 / month')->assertSee('USD 149.00 / year')
            ->assertSee('Start 7-day trial')->assertDontSee('No subscription packages are available yet.');
    }

    public function test_founders_plan_cannot_overlap_an_existing_magazine_subscription(): void
    {
        (require database_path('migrations/2026_12_14_000002_create_recurring_enrollments_table.php'))->up();
        $user = $this->user(); $plan = $this->plan();
        \App\Models\RecurringEnrollment::create(['user_id' => $user->id, 'plan_id' => $plan->id, 'kind' => 'magazine', 'interval' => 'month', 'delivery_type' => 'digital', 'amount_minor' => 10000, 'currency' => 'usd', 'status' => 'trialing', 'starts_at' => now(), 'trial_ends_at' => now()->addDays(7), 'period_ends_at' => now()->addDays(7), 'stripe_subscription_id' => 'sub_existing']);
        \Illuminate\Support\Facades\Http::fake();
        $this->actingAs($user)->post(route('user.founders.checkout'), ['interval' => 'month', 'accept_recurring' => '1', 'monthly_amount_minor' => 1500, 'annual_amount_minor' => 14900])->assertUnprocessable();
        \Illuminate\Support\Facades\Http::assertNothingSent();
    }

    public function test_founders_is_a_plan_choice_alongside_digital_and_print(): void
    {
        (require database_path('migrations/2026_12_14_000002_create_recurring_enrollments_table.php'))->up();
        $this->plan()->update(['offering_key' => '82d067e9-531e-4ad3-ab10-66c167f13ac2']);
        $this->actingAs($this->user())->get(route('user.subscriptions'))->assertOk()
            ->assertSee('value="digital"', false)->assertSee('value="both"', false)->assertSee('value="founders"', false)
            ->assertSee('USD 15.00 / month')->assertSee('USD 149.00 / year')->assertSee('name="accept_recurring"', false);
    }

    public function test_founders_paid_cancellation_preserves_digital_access_until_paid_period_ends(): void
    {
        (require database_path('migrations/2026_12_14_000002_create_recurring_enrollments_table.php'))->up();
        $user = $this->user();
        $e = \App\Models\RecurringEnrollment::create(['user_id' => $user->id, 'kind' => 'founders', 'interval' => 'month', 'amount_minor' => 1500, 'currency' => 'usd', 'status' => 'active', 'starts_at' => now()->subDays(8), 'trial_ends_at' => now()->subDay(), 'period_ends_at' => now()->addDays(20), 'stripe_schedule_id' => 'sub_sched_paid', 'stripe_subscription_id' => 'sub_paid']);
        \App\Models\RecurringPayment::create(['recurring_enrollment_id' => $e->id, 'stripe_invoice_id' => 'in_paid', 'amount_minor' => 1500, 'currency' => 'usd', 'paid_at' => now()]);
        \Illuminate\Support\Facades\Http::fake(function ($request) {
            if (str_ends_with($request->url(), '/subscription_schedules/sub_sched_paid')) return \Illuminate\Support\Facades\Http::response(['status' => 'active']);
            if (str_ends_with($request->url(), '/subscription_schedules/sub_sched_paid/release')) return \Illuminate\Support\Facades\Http::response(['status' => 'released']);
            if (str_ends_with($request->url(), '/subscriptions/sub_paid')) return \Illuminate\Support\Facades\Http::response(['status' => 'active']);
            throw new \RuntimeException('Unexpected Stripe request');
        });
        $this->actingAs($user)->post(route('user.founders.cancel', $e))->assertRedirect(route('user.subscriptions'));
        $this->assertTrue($e->fresh()->cancel_requested);
        $this->assertTrue($user->hasActiveDigitalSubscription());
        \Illuminate\Support\Facades\Http::assertSent(fn ($r) => $r->method() === 'POST' && str_ends_with($r->url(), '/subscriptions/sub_paid') && $r['cancel_at'] === $e->fresh()->period_ends_at->timestamp);
        $this->travel(21)->days();
        $this->assertFalse($user->hasActiveDigitalSubscription());
    }

    public function test_founders_trial_cancellation_keeps_access_and_allows_paid_checkout(): void
    {
        (require database_path('migrations/2026_12_14_000002_create_recurring_enrollments_table.php'))->up();
        $user = $this->user(); $plan = $this->plan();
        $e = \App\Models\RecurringEnrollment::create(['user_id' => $user->id, 'kind' => 'founders', 'interval' => 'month', 'amount_minor' => 1500, 'currency' => 'usd', 'status' => 'trialing', 'starts_at' => now(), 'trial_ends_at' => now()->addDays(7), 'period_ends_at' => now()->addDays(7), 'stripe_schedule_id' => 'sub_sched_trial', 'stripe_subscription_id' => 'sub_trial']);
        \Illuminate\Support\Facades\Http::fake(function ($request) {
            if (str_ends_with($request->url(), '/subscription_schedules/sub_sched_trial')) return \Illuminate\Support\Facades\Http::response(['status' => 'active']);
            if (str_ends_with($request->url(), '/subscription_schedules/sub_sched_trial/cancel')) return \Illuminate\Support\Facades\Http::response(['status' => 'canceled']);
            if (str_ends_with($request->url(), '/checkout/sessions')) return \Illuminate\Support\Facades\Http::response(['id' => 'cs_new', 'url' => 'https://checkout.stripe.test/new', 'mode' => 'subscription']);
            throw new \RuntimeException('Unexpected Stripe request');
        });
        $this->actingAs($user)->post(route('user.founders.cancel', $e))->assertRedirect(route('user.subscriptions'));
        $this->assertTrue($user->hasActiveDigitalSubscription());
        $this->post(route('user.subscribe', $plan), ['delivery_type' => 'digital', 'accept_recurring_billing' => '1'])->assertRedirect('https://checkout.stripe.test/new');
        $this->travel(8)->days();
        $this->assertFalse($user->hasActiveDigitalSubscription());
    }

    public function test_founders_monthly_schedule_returns_to_31st_after_february(): void
    {
        (require database_path('migrations/2026_12_14_000002_create_recurring_enrollments_table.php'))->up();
        $this->travelTo(\Carbon\Carbon::parse('2027-01-31 12:00:00', 'UTC'));
        $user = $this->user();
        $enrollment = \App\Models\RecurringEnrollment::create(['user_id' => $user->id, 'kind' => 'founders', 'interval' => 'month', 'amount_minor' => 1500, 'currency' => 'usd', 'status' => 'pending', 'stripe_checkout_session_id' => 'cs_test_end']);
        $metadata = ['founders_enrollment_id' => (string) $enrollment->id, 'user_id' => (string) $user->id];
        \Illuminate\Support\Facades\Http::fake(function ($request) {
            if (str_ends_with($request->url(), '/setup_intents/seti_end')) return \Illuminate\Support\Facades\Http::response(['status' => 'succeeded', 'customer' => 'cus_end', 'payment_method' => 'pm_end']);
            if (str_ends_with($request->url(), '/prices')) return \Illuminate\Support\Facades\Http::response(['id' => $request['recurring']['interval'] === 'day' ? 'price_bridge' : 'price_month']);
            if (str_ends_with($request->url(), '/subscription_schedules')) return \Illuminate\Support\Facades\Http::response(['id' => 'sub_sched_end', 'subscription' => 'sub_end']);
            throw new \RuntimeException('Unexpected request');
        });
        app(\App\Services\FoundersCircleService::class)->confirm(['id' => 'cs_test_end', 'mode' => 'setup', 'status' => 'complete', 'customer' => 'cus_end', 'setup_intent' => 'seti_end', 'metadata' => $metadata]);
        \Illuminate\Support\Facades\Http::assertSent(fn ($r) => str_ends_with($r->url(), '/prices') && $r['recurring']['interval'] === 'day' && $r['recurring']['interval_count'] === 31);
        \Illuminate\Support\Facades\Http::assertSent(fn ($r) => str_ends_with($r->url(), '/subscription_schedules') && count($r['phases']) === 4
            && $r['phases'][2]['end_date'] === \Carbon\Carbon::parse('2027-03-31 12:00:00', 'UTC')->timestamp);
    }

    public function test_founders_signed_invoice_webhook_is_idempotent(): void
    {
        (require database_path('migrations/2026_12_14_000002_create_recurring_enrollments_table.php'))->up();
        $user = $this->user();
        $enrollment = \App\Models\RecurringEnrollment::create(['user_id' => $user->id, 'kind' => 'founders', 'interval' => 'month', 'amount_minor' => 1500, 'currency' => 'usd', 'status' => 'trialing', 'starts_at' => now(), 'trial_ends_at' => now()->addDays(7), 'period_ends_at' => now()->addDays(7), 'stripe_schedule_id' => 'sub_sched_webhook', 'stripe_subscription_id' => 'sub_webhook']);
        $metadata = ['founders_enrollment_id' => (string) $enrollment->id, 'user_id' => (string) $user->id];
        \Illuminate\Support\Facades\Http::fake(function ($request) use ($metadata) {
            if (str_ends_with($request->url(), '/subscriptions/sub_webhook')) return \Illuminate\Support\Facades\Http::response(['id' => 'sub_webhook', 'status' => 'active', 'metadata' => $metadata]);
            if (str_ends_with($request->url(), '/invoices/in_webhook')) return \Illuminate\Support\Facades\Http::response(['id' => 'in_webhook', 'subscription' => 'sub_webhook', 'status' => 'paid', 'amount_paid' => 1500, 'currency' => 'usd']);
            throw new \RuntimeException('Unexpected request');
        });
        $payload = json_encode(['type' => 'invoice.paid', 'data' => ['object' => ['id' => 'in_webhook', 'subscription' => 'sub_webhook']]]);
        $timestamp = time();
        $signature = hash_hmac('sha256', $timestamp.'.'.$payload, 'whsec_test');
        for ($i = 0; $i < 2; $i++) {
            $this->call('POST', '/stripe/subscriptions/webhook', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => 't='.$timestamp.',v1='.$signature], $payload)->assertOk();
        }
        $this->assertSame(1, \App\Models\RecurringPayment::count());
        $this->assertSame('active', $enrollment->fresh()->status);
    }

    public function test_admin_offering_saves_both_periods_and_updates_them_together(): void
    {
        $this->withoutMiddleware();
        $data = ['management_mode' => 'offering', 'name' => 'Digital', 'format' => 'digital',
            'monthly_price' => '4.99', 'annual_price' => '49.00', 'description' => '<ul><li>Archive</li></ul>', 'status' => '1'];
        $this->post(route('admin.plans.store'), $data)->assertRedirect(route('admin.plans.index'));
        $monthly = Plan::where('name', 'Digital')->where('duration_type', 'months')->firstOrFail();
        $annual = Plan::where('offering_key', $monthly->offering_key)->where('duration_type', 'years')->firstOrFail();
        $this->assertEquals(4.99, $monthly->digital_price);
        $this->assertEquals(49, $annual->digital_price);
        $this->assertNull($monthly->both_price);
        $this->put(route('admin.plans.update', $monthly), array_merge($data, ['format' => 'both', 'monthly_price' => '24.17', 'annual_price' => '145.00', 'status' => '0']))->assertRedirect();
        $this->assertEquals(24.17, $monthly->fresh()->both_price);
        $this->assertEquals(145, $annual->fresh()->both_price);
        $this->assertSame(0, (int) $annual->fresh()->status);
    }

    public function test_client_offerings_are_seeded_once_and_render_correct_prices(): void
    {
        $this->seed(\Database\Seeders\ClientSubscriptionPlansSeeder::class);
        $this->seed(\Database\Seeders\ClientSubscriptionPlansSeeder::class);
        $this->assertSame(4, Plan::whereNotNull('offering_key')->count());
        $this->get(route('user.subscriptions'))->assertOk()->assertSee('4.99')->assertSee('49.00')->assertSee('24.17')->assertSee('145.00');
        $print = Plan::where('both_price', '24.17')->firstOrFail();
        $this->assertEquals(24.17, $print->prices()['both']);
        $this->assertTrue((bool) $print->print_enabled);
    }

    public function test_my_library_tracks_reads_and_rereads_in_latest_order_for_each_user(): void
    {
        $this->withoutMiddleware(\App\Http\Middleware\ApiTokenAuth::class);
        $user = $this->user();
        RegistrationTrial::grant($user);
        $issue = $this->issue();
        $article = Article::create(['title' => 'Recently read story', 'issue_id' => $issue->id, 'status' => 'published']);
        $this->actingAs($user)->getJson('/api/user/library')->assertOk()->assertJsonCount(0, 'data');
        $this->get(route('user.article', $article))->assertOk();
        $this->travel(1)->minutes();
        $this->getJson('/api/user/magazines/'.$issue->id.'/reader')->assertOk();
        $this->getJson('/api/user/library')->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.type', 'magazine');
        $this->travel(1)->minutes();
        $this->getJson('/api/user/articles/'.$article->id)->assertOk();
        $this->getJson('/api/user/library')->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.type', 'article')
            ->assertJsonPath('data.0.id', $article->id);
        $this->get(route('user.subscriptions'))->assertOk()->assertSee('My Library')->assertSee('Recently read story');
        $this->assertSame(2, \App\Models\ReadingHistory::count());
        $other = User::create(['name' => 'Other', 'email' => 'private-library@example.com', 'password' => 'Password123!']);
        $this->actingAs($other)->getJson('/api/user/library')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($user);
        $this->travel(8)->days();
        $this->getJson('/api/user/library')->assertOk()->assertJsonPath('data.0.can_read', false);
        $this->getJson('/api/user/magazines/'.$issue->id.'/reader')->assertForbidden();
        $this->assertSame(2, \App\Models\ReadingHistory::count());
        $article->update(['status' => 'draft']);
        $this->getJson('/api/user/library')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.type', 'magazine');
    }

    public function test_single_print_purchase_never_grants_reader_access_or_enters_reading_history(): void
    {
        $this->withoutMiddleware(\App\Http\Middleware\ApiTokenAuth::class);
        $user = $this->user();
        $issue = $this->issue();
        $issue->update(['print_price' => 30, 'digital_price' => 10, 'both_price' => 40]);
        $metadata = ['user_id' => $user->id, 'magazine_issue_id' => $issue->id, 'delivery_type' => 'print', 'print_enabled' => '1'];
        foreach ($this->address() as $key => $value) $metadata['delivery_'.$key] = $value;
        \Illuminate\Support\Facades\Http::fake(['api.stripe.com/*' => \Illuminate\Support\Facades\Http::response([
            'id' => 'cs_print_only', 'mode' => 'payment', 'payment_status' => 'paid', 'amount_total' => 3000, 'metadata' => $metadata,
        ])]);
        $this->actingAs($user)->getJson('/api/user/magazines/payment/success?session_id=cs_print_only')->assertOk()
            ->assertJsonPath('can_read', false)->assertJsonPath('reader_url', null);
        $this->assertSame(['print' => '30.00'], $issue->prices());
        $this->getJson('/api/user/magazines/'.$issue->id.'/access')->assertOk()
            ->assertJsonPath('can_read', false)->assertJsonPath('access_source', null);
        $this->getJson('/api/user/magazines/'.$issue->id.'/reader')->assertForbidden();
        $this->get(route('user.magazine.reader', $issue))->assertRedirect(route('user.magazine.buy', $issue));
        $this->postJson('/api/user/magazines/'.$issue->id.'/payment-intent', ['delivery_type' => 'digital'])->assertUnprocessable();
        $this->getJson('/api/user/library')->assertOk()->assertJsonCount(0, 'data');
        $this->assertSame(0, \App\Models\ReadingHistory::count());
        // Old purchase labels also cannot bypass the current print-only access rule.
        MagazinePurchase::create(['user_id' => $user->id, 'magazine_issue_id' => $issue->id,
            'delivery_type' => 'digital', 'amount_paid' => 10, 'transaction_id' => 'pi_old_digital', 'purchased_at' => now()]);
        $this->assertFalse($user->canReadMagazine($issue));
        RegistrationTrial::grant($user);
        $this->assertTrue($user->canReadMagazine($issue));
    }

    public function test_category_cards_use_homepage_read_and_subscribe_rules(): void
    {
        $issue = $this->issue();
        $article = Article::create(['title' => 'Cover story', 'status' => 'published', 'issue_id' => $issue->id]);
        $category = new \App\Models\Category(['category_name' => 'Cover']);
        $category->setRelation('bannerSliders', collect());
        $data = ['category' => $category, 'articles' => new \Illuminate\Pagination\LengthAwarePaginator([$article], 1, 10)];
        $html = view('frontend.category', $data)->render();
        $this->assertStringContainsString('Read Article', $html);
        $this->assertStringContainsString('magazine-action--subscribe', $html);
        $this->assertStringNotContainsString('Read Magazine', $html);
        $user = $this->user();
        $this->actingAs($user);
        RegistrationTrial::grant($user);
        $html = view('frontend.category', $data)->render();
        $this->assertStringContainsString('Read Article', $html);
        $this->assertStringContainsString('Read Magazine', $html);
        $this->assertStringContainsString('href="'.route('user.magazine.reader', $issue).'"', $html);
        $this->assertStringNotContainsString('class="magazine-action magazine-action--subscribe"', $html);
    }

    public function test_newer_future_or_inactive_records_do_not_hide_current_digital_subscription(): void
    {
        $this->withoutMiddleware(\App\Http\Middleware\ApiTokenAuth::class);
        $active = $this->upgradeSubscription();
        $user = $active->user;
        foreach ([
            ['start_date' => now()->addDays(10), 'end_date' => now()->addDays(40)],
            ['start_date' => now()->subDays(30), 'end_date' => now()->subDay()],
            ['payment_status' => false],
            ['status' => 'inactive'],
        ] as $overrides) {
            $other = $active->replicate();
            $other->fill($overrides + ['transaction_id' => 'pi_other_'.Subscription::count()])->save();
            $this->assertSame($active->id, $user->activeSubscription()->first()?->id);
        }
        $this->actingAs($user)->getJson('/api/user/subscription/status')->assertOk()
            ->assertJsonPath('has_active_subscription', true)->assertJsonPath('subscription.id', $active->id);
        $this->getJson('/api/user/dashboard')->assertOk()->assertJsonPath('subscription.id', $active->id);
        $response = $this->get(route('user.subscriptions'))->assertOk()->assertDontSee('No active subscription.');
        $this->assertSame($active->id, $response->viewData('subscription')->id);
    }

    public static function packagePaymentChannels(): array
    {
        return ['website' => [false], 'native API' => [true]];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('packagePaymentChannels')]
    public function test_paid_plan_activates_immediately_during_trial_in_web_and_api(bool $native): void
    {
        $this->withoutMiddleware(\App\Http\Middleware\ApiTokenAuth::class);
        $user = $this->user();
        $trialSubscription = RegistrationTrial::grant($user);
        $plan = $this->plan();
        $metadata = ['user_id' => $user->id, 'plan_id' => $plan->id, 'delivery_type' => 'digital'];
        $history = [];
        $this->stripe($native
            ? [['id' => 'pi_during_trial', 'status' => 'succeeded', 'amount_received' => 10000, 'metadata' => $metadata]]
            : [['id' => 'cs_during_trial', 'payment_intent' => 'pi_during_trial', 'payment_status' => 'paid', 'amount_total' => 10000, 'metadata' => $metadata]], $history);
        $this->actingAs($user);
        if ($native) {
            $this->postJson('/api/user/subscription/confirm-payment', ['payment_intent_id' => 'pi_during_trial'])->assertCreated();
        } else {
            $this->get(route('user.subscribe.success', ['session_id' => 'cs_during_trial']))->assertRedirect();
        }
        $paid = Subscription::where('transaction_id', 'pi_during_trial')->firstOrFail();
        $this->assertTrue($paid->start_date->equalTo(now()));
        $this->assertTrue($paid->end_date->equalTo($plan->endsAt(now())));
        $this->assertTrue($paid->start_date->lt($trialSubscription->end_date));
        $this->getJson('/api/user/subscription/status')->assertOk()->assertJsonPath('subscription.id', $paid->id)
            ->assertJsonPath('plan.id', $plan->id)->assertJsonPath('has_active_subscription', true);
        $response = $this->get(route('user.subscriptions'))->assertOk()->assertSee('Current package');
        $this->assertSame($paid->id, $response->viewData('subscription')->id);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('packagePaymentChannels')]
    public function test_paid_checkout_automatically_cancels_trial_billing_before_payment_setup(bool $native): void
    {
        $this->withoutMiddleware(\App\Http\Middleware\ApiTokenAuth::class);
        $user = $this->user();
        $user->update(['stripe_customer_id' => 'cus_test']);
        $trial = $this->configuredTrial();
        $enrollment = \App\Models\TrialEnrollment::create(['user_id' => $user->id, 'trial_plan_id' => $trial->id,
            'annual_plan_id' => $trial->trial_conversion_plan_id, 'annual_amount' => 1200, 'currency' => 'usd']);
        $stripe = $this->trialStripe($enrollment);
        $stripe['cancel_at'] = now()->addDays(7)->addYearNoOverflow()->timestamp;
        app(\App\Services\TrialBillingService::class)->sync($stripe);
        \Illuminate\Support\Facades\Http::fake(fn ($r) => \Illuminate\Support\Facades\Http::response(array_merge($stripe, ['cancel_at_period_end' => $r->method() === 'POST'])));
        $history = [];
        $this->stripe($native ? [['secret' => 'eph_test'], ['id' => 'pi_new_plan', 'client_secret' => 'secret', 'amount' => 10000, 'currency' => 'usd']]
            : [['id' => 'cs_new_plan', 'url' => 'https://checkout.stripe.com/new-plan']], $history);
        $plan = $this->plan();
        $this->actingAs($user);
        if ($native) {
            $this->postJson('/api/user/subscription/payment-intent/'.$plan->id, ['delivery_type' => 'digital'])
                ->assertOk()->assertJsonPath('currency', 'usd')->assertJsonPath('requires_payment', true);
        } else {
            $this->post(route('user.subscribe', $plan), ['delivery_type' => 'digital'])
                ->assertRedirect('https://checkout.stripe.com/new-plan');
        }
        $this->assertTrue($enrollment->fresh()->cancel_requested);
        $this->assertSame(1, Subscription::count()); // New plan activates only after payment confirmation.
        $this->assertNotEmpty($history);
        \Illuminate\Support\Facades\Http::assertSent(fn ($r) => $r->method() === 'POST' && $r['cancel_at_period_end'] === 'true');
    }

    public function test_trial_cancellation_failure_prevents_new_payment_setup(): void
    {
        $this->withoutMiddleware(\App\Http\Middleware\ApiTokenAuth::class);
        $user = $this->user();
        $trial = $this->configuredTrial();
        $enrollment = \App\Models\TrialEnrollment::create(['user_id' => $user->id, 'trial_plan_id' => $trial->id,
            'annual_plan_id' => $trial->trial_conversion_plan_id, 'annual_amount' => 1200, 'currency' => 'usd']);
        $stripe = $this->trialStripe($enrollment);
        $enrollment->update(['status' => 'trialing', 'stripe_subscription_id' => $stripe['id']]);
        \Illuminate\Support\Facades\Http::fake(fn ($r) => $r->method() === 'GET'
            ? \Illuminate\Support\Facades\Http::response($stripe)
            : \Illuminate\Support\Facades\Http::response(['error' => ['message' => 'Unavailable']], 500));
        $history = [];
        $this->stripe([], $history);
        $this->actingAs($user)->postJson('/api/user/subscription/payment-intent/'.$this->plan()->id)
            ->assertStatus(502);
        $this->assertFalse($enrollment->fresh()->cancel_requested);
        $this->assertSame([], $history);
    }

    public function test_new_api_account_receives_welcome_email(): void
    {
        \Illuminate\Support\Facades\Notification::fake();
        $this->postJson('/api/register', ['name' => 'New Reader', 'email' => 'welcome@example.com',
            'password' => 'SecurePass123!', 'password_confirmation' => 'SecurePass123!'])->assertCreated();
        $user = User::where('email', 'welcome@example.com')->firstOrFail();
        \Illuminate\Support\Facades\Notification::assertSentToTimes($user, \App\Notifications\WelcomeNotification::class, 1);
        $mail = (new \App\Notifications\WelcomeNotification)->toMail($user);
        $this->assertSame('Welcome to YuKanFaith', $mail->subject);
        $this->assertSame(route('user.subscriptions'), $mail->actionUrl);
    }

    public function test_subscriptions_page_shows_account_dashboard_and_current_plan(): void
    {
        $subscription = $this->upgradeSubscription();
        $this->actingAs($subscription->user)->get(route('user.subscriptions'))->assertOk()
            ->assertSee('My Subscriptions')->assertSee('Payment History')->assertSee($subscription->user->email)
            ->assertSee($subscription->plan->name)->assertSee('Valid until:')->assertSee('All prices in USD.');
    }

    public function test_plan_purchase_cancels_trial_auto_debit_and_preserves_trial_access(): void
    {
        $user = $this->user();
        $trial = $this->configuredTrial();
        $enrollment = \App\Models\TrialEnrollment::create(['user_id' => $user->id, 'trial_plan_id' => $trial->id,
            'annual_plan_id' => $trial->trial_conversion_plan_id, 'annual_amount' => 1200, 'currency' => 'usd']);
        $stripe = $this->trialStripe($enrollment);
        $stripe['cancel_at'] = now()->addDays(7)->addYearNoOverflow()->timestamp;
        $billing = app(\App\Services\TrialBillingService::class);
        $billing->sync($stripe);
        \Illuminate\Support\Facades\Http::fake(fn ($r) => \Illuminate\Support\Facades\Http::response(array_merge($stripe, ['cancel_at_period_end' => $r->method() === 'POST'])));
        $plan = $this->plan();
        $plan->update(['digital_price' => 0, 'print_price' => null, 'both_price' => null]);
        $this->withoutMiddleware(\App\Http\Middleware\ApiTokenAuth::class)->actingAs($user)
            ->postJson('/api/user/subscribe/'.$plan->id, ['delivery_type' => 'digital'])->assertCreated();
        $this->assertTrue($enrollment->fresh()->cancel_requested);
        $this->assertTrue($user->hasActiveDigitalSubscription());
        $this->assertSame('active', Subscription::where('transaction_id', 'trial_'.$stripe['id'])->firstOrFail()->status);
        \Illuminate\Support\Facades\Http::assertSent(fn ($r) => $r->method() === 'POST' && $r['cancel_at_period_end'] === 'true');
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(\Carbon\Carbon::parse('2026-10-27 12:00:00'));
        Schema::create('users', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->string('email'); $t->string('password');
            $t->string('stripe_customer_id')->nullable(); $t->softDeletes(); $t->timestamps();
        });
        Schema::create('plans', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->decimal('price', 10, 2)->default(0);
            $t->uuid('offering_key')->nullable();
            $t->integer('duration'); $t->string('duration_type'); $t->integer('duration_days')->nullable();
            $t->text('description')->nullable(); $t->text('features')->nullable();
            $t->boolean('status')->default(true); $t->boolean('is_active')->default(true); $t->timestamps();
        });
        Schema::create('subscriptions', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('user_id'); $t->unsignedBigInteger('plan_id')->nullable();
            $t->dateTime('start_date'); $t->dateTime('end_date')->nullable(); $t->string('status');
            $t->boolean('payment_status'); $t->decimal('amount_paid', 10, 2)->nullable();
            $t->string('transaction_id')->nullable(); $t->timestamps();
        });
        Schema::create('magazine_issues', function (Blueprint $t) {
            $t->id(); $t->string('title'); $t->text('description')->nullable(); $t->string('pdf_url')->nullable();
            $t->date('issue_date')->nullable(); $t->dateTime('published_at')->nullable(); $t->timestamps();
        });
        Schema::create('articles', function (Blueprint $t) {
            $t->id(); $t->string('title'); $t->text('summary')->nullable(); $t->text('content')->nullable();
            $t->string('status')->default('published'); $t->string('access_type')->default('paid');
            $t->unsignedBigInteger('issue_id')->nullable(); $t->unsignedBigInteger('category_id')->nullable();
            $t->unsignedBigInteger('author_id')->nullable(); $t->dateTime('published_at')->nullable();
            $t->decimal('single_article_price', 10, 2)->nullable(); $t->timestamps();
        });
        Schema::create('categories', function (Blueprint $t) { $t->id(); $t->string('category_name'); });
        Schema::create('article_category', function (Blueprint $t) { $t->unsignedBigInteger('article_id'); $t->unsignedBigInteger('category_id'); });
        Schema::create('article_blocks', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('article_id'); $t->string('block_type'); $t->integer('block_order'); $t->text('block_data')->nullable(); $t->timestamps();
        });
        Schema::create('article_gallery_images', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('article_id'); $t->string('image_path'); $t->timestamps(); });
        Schema::create('article_purchases', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('user_id'); $t->unsignedBigInteger('article_id'); $t->boolean('payment_status');
            $t->decimal('amount_paid', 10, 2)->nullable(); $t->string('transaction_id')->nullable(); $t->dateTime('purchased_at')->nullable(); $t->timestamps();
        });
        (require database_path('migrations/2026_10_22_000001_add_magazine_purchases.php'))->up();
        (require database_path('migrations/2026_10_27_000001_add_print_delivery_to_plans_and_subscriptions.php'))->up();
        (require database_path('migrations/2026_10_28_000001_add_package_formats_and_seven_day_trial.php'))->up();
        (require database_path('migrations/2026_10_28_000002_add_magazine_format_prices.php'))->up();
        (require database_path('migrations/2026_11_02_000001_add_plan_format_content.php'))->up();
        (require database_path('migrations/2026_11_09_000001_add_trial_billing_and_package_support.php'))->up();
        (require database_path('migrations/2026_11_11_000001_add_subscription_upgrades.php'))->up();
        (require database_path('migrations/2026_12_07_000002_add_support_to_subscription_upgrades.php'))->up();
        (require database_path('migrations/2026_12_03_000001_create_reading_histories_table.php'))->up();
        (require database_path('migrations/2026_05_11_000000_create_api_tokens_table.php'))->up();
        (require database_path('migrations/2026_12_16_000001_create_founders_circle_settings_table.php'))->up();
        config(['services.stripe.secret' => 'sk_test', 'services.stripe.key' => 'pk_test', 'services.stripe.subscription_webhook_secret' => 'whsec_test']);
    }

    public function test_plain_subscriptions_visit_does_not_restore_previous_magazine(): void
    {
        $user = $this->user(); $this->plan(); $magazine = $this->issue();
        $this->actingAs($user)->withSession(['selected_magazine_id' => $magazine->id, 'selected_magazine_type' => 'print'])
            ->get(route('user.subscriptions'))->assertOk()
            ->assertViewHas('selectedMagazine', null)->assertViewHas('selectedType', 'digital')
            ->assertDontSee('Your selected magazine');
        $this->get(route('user.subscriptions', ['magazine' => $magazine->id]))
            ->assertOk()->assertSee('Your selected magazine');
        $this->get(route('user.subscriptions'))->assertOk()->assertDontSee('Your selected magazine');
    }

    private function configuredTrial(): Plan
    {
        $annual = Plan::create(['name' => 'Basic Annual', 'digital_price' => 1200, 'price' => 1200, 'duration' => 1, 'duration_type' => 'years', 'status' => 1]);
        return Plan::create(['name' => 'Free Trial', 'is_trial' => true, 'digital_price' => 0, 'price' => 0, 'duration' => 7, 'duration_type' => 'days', 'status' => 1, 'trial_conversion_plan_id' => $annual->id]);
    }

    private function upgradeSubscription(string $type = 'digital'): Subscription
    {
        $user = $this->user(); $plan = $this->plan();
        return Subscription::create(['user_id' => $user->id, 'plan_id' => $plan->id, 'delivery_type' => $type,
            'start_date' => now()->subDays(15), 'end_date' => now()->addDays(15), 'status' => 'active', 'payment_status' => 1,
            'amount_paid' => ($type === 'print' ? 150 : 100) + 25, 'support_amount' => 25, 'currency' => 'INR',
            'transaction_id' => 'pi_original', 'format_prices' => $plan->prices(), 'price_snapshot_source' => 'purchase',
            'print_enabled' => $type === 'print', 'delivery_address' => $type === 'print' ? $this->address() : null]);
    }

    public function test_upgrade_optional_support_is_added_once_and_preserved_on_retry(): void
    {
        $subscription = $this->upgradeSubscription();
        $subscription->plan->update(['support_amount' => 25]);
        $service = app(\App\Services\SubscriptionUpgradeService::class);
        $quote = $service->quote($subscription);
        $upgrade = $service->prepare($subscription, $this->address(), 'hosted', 'both', true);
        $this->assertSame(2500, $upgrade->support_minor);
        $this->assertSame($quote['amount'] + 2500, $upgrade->amount_minor);
        $retry = $service->prepare($subscription, $this->address(), 'hosted', 'both', false);
        $this->assertSame($upgrade->amount_minor, $retry->amount_minor);
        $this->assertSame(2500, $retry->support_minor);
    }

    public function test_upgrade_quote_uses_remaining_period_and_preserves_price_snapshot(): void
    {
        $subscription = $this->upgradeSubscription();
        $subscription->plan->update(['both_price' => 999]);
        $quote = app(\App\Services\SubscriptionUpgradeService::class)->quote($subscription);
        $this->assertSame(5000, $quote['amount']);
        $this->assertSame('50.00', $quote['upgrade_amount']);
        $this->assertSame('0.00', $quote['support_amount']);
        $this->assertSame($subscription->end_date->toIso8601String(), $quote['ends_at']);
        $this->assertSame('digital', $subscription->fresh()->delivery_type);
        $selected = PackageSelection::fromMetadata($subscription->plan, [
            'delivery_type' => 'digital', 'support_amount' => '25', 'format_prices' => json_encode(['digital' => '100.00', 'both' => '200.00']),
        ], 125);
        $this->assertSame('200.00', $selected->selected_format_prices['both']);
        $this->assertSame('100.00', $selected->selected_format_prices['digital']);
    }

    public function test_digital_to_print_switch_applies_only_after_verified_payment(): void
    {
        $subscription = $this->upgradeSubscription();
        $service = app(\App\Services\SubscriptionUpgradeService::class);
        $this->assertTrue($subscription->user->hasActiveDigitalSubscription());
        $this->assertSame(2500, $service->quote($subscription, 'print')['amount']);
        $upgrade = $service->prepare($subscription, $this->address(), 'native', 'print');
        $upgrade->update(['payment_intent_id' => 'pi_print_switch']);
        $this->assertTrue($subscription->user->hasActiveDigitalSubscription());
        \Illuminate\Support\Facades\Http::fake(fn () => \Illuminate\Support\Facades\Http::response([
            'id' => 'pi_print_switch', 'status' => 'succeeded', 'amount_received' => 2500,
            'currency' => 'usd', 'metadata' => $service->metadata($upgrade),
        ]));
        $service->verify($upgrade);
        $service->verify($upgrade->fresh());
        $this->assertSame('print', $subscription->fresh()->delivery_type);
        $this->assertFalse($subscription->user->hasActiveDigitalSubscription());
        $this->assertSame('paid', $upgrade->fresh()->status);
    }

    public function test_upgrade_options_show_one_usd_upgrade_per_package_and_none_if_both_is_active(): void
    {
        $this->withoutMiddleware(\App\Http\Middleware\ApiTokenAuth::class);
        $digital = $this->upgradeSubscription();
        $print = $digital->replicate();
        $print->fill(['delivery_type' => 'print', 'amount_paid' => 175, 'transaction_id' => 'pi_second_format'])->save();
        $this->actingAs($digital->user)->getJson('/api/user/subscription/upgrades')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.subscription_id', $print->id)
            ->assertJsonPath('data.0.currency', 'USD');
        $response = $this->get(route('user.subscriptions'))->assertOk();
        $this->assertSame(1, substr_count($response->getContent(), 'Upgrade — USD'));
        $both = $print->replicate();
        $both->fill(['delivery_type' => 'both', 'transaction_id' => 'pi_combined_format'])->save();
        $this->getJson('/api/user/subscription/upgrades')->assertOk()->assertJsonCount(0, 'data');
        $this->get(route('user.subscriptions'))->assertOk()->assertDontSee('Upgrade — USD');
    }

    public function test_native_upgrade_only_applies_after_verified_payment_and_is_idempotent(): void
    {
        $this->withoutMiddleware(\App\Http\Middleware\ApiTokenAuth::class);
        $subscription = $this->upgradeSubscription(); $user = $subscription->user;
        $service = app(\App\Services\SubscriptionUpgradeService::class);
        $status = 'requires_payment_method'; $amount = 5000;
        \Illuminate\Support\Facades\Http::fake(function ($request) use (&$status, &$amount, $service) {
            $upgrade = \App\Models\SubscriptionUpgrade::firstOrFail();
            return \Illuminate\Support\Facades\Http::response(['id' => 'pi_upgrade', 'client_secret' => 'pi_upgrade_secret',
                'status' => $status, 'amount_received' => $amount, 'currency' => 'usd', 'metadata' => $service->metadata($upgrade)]);
        });
        $this->actingAs($user)->postJson('/api/user/subscriptions/'.$subscription->id.'/upgrade/payment-intent', ['delivery_address' => $this->address(), 'amount' => 1])
            ->assertOk()->assertJsonPath('amount', 5000)->assertJsonPath('upgrade_id', 1);
        $this->assertSame('digital', $subscription->fresh()->delivery_type);
        $this->postJson('/api/user/subscription-upgrades/1/confirm')->assertUnprocessable();
        $status = 'succeeded'; $amount = 1;
        $this->postJson('/api/user/subscription-upgrades/1/confirm')->assertUnprocessable();
        $amount = 5000;
        $this->postJson('/api/user/subscription-upgrades/1/confirm')->assertOk()->assertJsonPath('subscription.delivery_type', 'both');
        $this->postJson('/api/user/subscription-upgrades/1/confirm')->assertOk();
        $updated = $subscription->fresh();
        $this->assertSame($subscription->end_date->toIso8601String(), $updated->end_date->toIso8601String());
        $this->assertSame('125.00', $updated->amount_paid);
        $this->assertSame('25.00', $updated->support_amount);
        $this->assertSame('pi_original', $updated->transaction_id);
        $this->assertTrue($updated->print_enabled);
        $this->assertSame(1, \App\Models\SubscriptionUpgrade::count());
        $this->assertSame(1, Subscription::count());
    }

    public function test_print_upgrade_keeps_delivery_address_and_unlocks_digital_after_payment(): void
    {
        $subscription = $this->upgradeSubscription('print');
        $this->assertFalse($subscription->user->hasActiveDigitalSubscription());
        $service = app(\App\Services\SubscriptionUpgradeService::class);
        $quote = $service->quote($subscription);
        $this->assertSame(2500, $quote['amount']);
        $upgrade = $service->prepare($subscription, $subscription->delivery_address, 'native');
        $upgrade->update(['payment_intent_id' => 'pi_print_upgrade']);
        \Illuminate\Support\Facades\Http::fake(fn () => \Illuminate\Support\Facades\Http::response([
            'id' => 'pi_print_upgrade', 'status' => 'succeeded', 'amount_received' => 2500, 'currency' => 'usd', 'metadata' => $service->metadata($upgrade),
        ]));
        $service->verify($upgrade);
        $this->assertTrue($subscription->user->hasActiveDigitalSubscription());
        $this->assertSame($subscription->delivery_address, $subscription->fresh()->delivery_address);
    }

    public function test_upgrade_web_checkout_retries_same_payment_and_respects_owner_and_channel(): void
    {
        $this->withoutMiddleware(\App\Http\Middleware\ApiTokenAuth::class);
        $subscription = $this->upgradeSubscription(); $service = app(\App\Services\SubscriptionUpgradeService::class);
        $other = User::create(['name' => 'Other', 'email' => 'other@example.com', 'password' => 'Password123!']);
        $this->actingAs($other)->getJson('/api/user/subscriptions/'.$subscription->id.'/upgrade')->assertForbidden();
        $this->actingAs($subscription->user)->get(route('user.upgrades.show', $subscription))->assertOk()->assertSee('50.00');
        \Illuminate\Support\Facades\Http::fake(fn () => \Illuminate\Support\Facades\Http::response([
            'id' => 'cs_upgrade', 'status' => 'open', 'url' => 'https://checkout.stripe.com/upgrade',
        ]));
        $this->post(route('user.upgrades.checkout', $subscription), ['delivery_address' => $this->address()])->assertRedirect('https://checkout.stripe.com/upgrade');
        $this->post(route('user.upgrades.checkout', $subscription), ['delivery_address' => $this->address()])->assertRedirect('https://checkout.stripe.com/upgrade');
        $this->assertSame(1, \App\Models\SubscriptionUpgrade::count());
        $this->postJson('/api/user/subscriptions/'.$subscription->id.'/upgrade/payment-intent', ['delivery_address' => $this->address()])->assertUnprocessable();
        $upgrade = \App\Models\SubscriptionUpgrade::firstOrFail();
        \Illuminate\Support\Facades\Http::swap(new \Illuminate\Http\Client\Factory);
        \Illuminate\Support\Facades\Http::fake(function ($r) use ($upgrade, $service) {
            return \Illuminate\Support\Facades\Http::response(str_contains($r->url(), '/checkout/sessions/')
                ? ['mode' => 'payment', 'status' => 'complete', 'payment_status' => 'paid', 'payment_intent' => 'pi_hosted_upgrade', 'metadata' => $service->metadata($upgrade)]
                : ['id' => 'pi_hosted_upgrade', 'status' => 'succeeded', 'amount_received' => 5000, 'currency' => 'usd', 'metadata' => $service->metadata($upgrade)]);
        });
        $this->get(route('user.upgrades.success', [$upgrade, 'session_id' => 'cs_wrong']))->assertStatus(422);
        $this->get(route('user.upgrades.success', [$upgrade, 'session_id' => 'cs_upgrade']))->assertRedirect(route('user.subscriptions'));
        $this->assertSame('both', $subscription->fresh()->delivery_type);
    }

    public function test_upgrade_rejects_expired_combined_trial_and_missing_address(): void
    {
        $this->withoutMiddleware(\App\Http\Middleware\ApiTokenAuth::class);
        $subscription = $this->upgradeSubscription(); $this->actingAs($subscription->user);
        $endpoint = '/api/user/subscriptions/'.$subscription->id.'/upgrade';
        $this->postJson($endpoint.'/payment-intent')->assertUnprocessable()->assertJsonValidationErrors('delivery_address');
        $subscription->update(['end_date' => now()->subSecond()]);
        $this->getJson($endpoint)->assertUnprocessable();
        $subscription->update(['end_date' => now()->addDays(15), 'delivery_type' => 'both']);
        $this->getJson($endpoint)->assertUnprocessable();
        $subscription->update(['delivery_type' => 'digital', 'plan_id' => $this->configuredTrial()->id]);
        $this->getJson($endpoint)->assertUnprocessable();
    }

    public function test_upgrade_scheduler_recovers_payment_and_packages_offer_upgrade(): void
    {
        $subscription = $this->upgradeSubscription(); $service = app(\App\Services\SubscriptionUpgradeService::class);
        $this->actingAs($subscription->user)->get(route('user.subscriptions'))->assertOk()->assertSee('Upgrade — USD 50.00');
        $upgrade = $service->prepare($subscription, $this->address(), 'native'); $upgrade->update(['payment_intent_id' => 'pi_recovered']);
        \Illuminate\Support\Facades\Http::fake(fn () => \Illuminate\Support\Facades\Http::response([
            'id' => 'pi_recovered', 'status' => 'succeeded', 'amount_received' => 5000, 'currency' => 'usd', 'metadata' => $service->metadata($upgrade),
        ]));
        $this->artisan('upgrades:sync')->assertExitCode(0);
        $this->artisan('upgrades:sync')->assertExitCode(0);
        $this->assertSame('both', $subscription->fresh()->delivery_type);
        $this->assertSame(1, \App\Models\SubscriptionUpgrade::where('status', 'paid')->count());
    }

    public function test_magazine_delivery_filters_search_magazine_format_review_and_purchase_date(): void
    {
        $user = $this->user(); $issue = $this->issue(); $other = $this->issue('2026-09-01');
        $base = ['user_id' => $user->id, 'magazine_issue_id' => $issue->id, 'amount_paid' => 50,
            'delivery_type' => 'both', 'transaction_id' => 'pi_delivery_target', 'created_at' => '2026-10-27 23:59:59'];
        $match = MagazinePurchase::create($base);
        MagazinePurchase::create(array_merge($base, ['magazine_issue_id' => $other->id, 'transaction_id' => 'pi_delivery_other']));
        MagazinePurchase::create(array_merge($base, ['delivery_type' => 'digital', 'transaction_id' => 'pi_delivery_digital']));
        MagazinePurchase::create(array_merge($base, ['delivery_type' => 'print', 'print_acknowledged_at' => now(), 'transaction_id' => 'pi_delivery_reviewed']));
        $controller = new \App\Http\Controllers\Admin\MagazinePurchaseController;
        $result = $controller->index(Request::create('/admin/magazine-purchases', 'GET', [
            'search' => $user->email, 'magazine_id' => $issue->id, 'delivery_type' => 'both',
            'review' => 'pending', 'date_from' => '2026-10-27', 'date_to' => '2026-10-27',
        ]))->getData()['purchases'];
        $this->assertSame([$match->id], $result->pluck('id')->all());
        $result = $controller->index(Request::create('/admin/magazine-purchases', 'GET', ['review' => 'reviewed']))->getData()['purchases'];
        $this->assertSame(1, $result->total());
        $result = $controller->index(Request::create('/admin/magazine-purchases', 'GET', ['review' => 'pending']))->getData()['purchases'];
        $this->assertSame(2, $result->total());
        $result = $controller->index(Request::create('/admin/magazine-purchases', 'GET', ['search' => 'pi_delivery_target']))->getData()['purchases'];
        $this->assertSame(1, $result->total());
        $result = $controller->index(Request::create('/admin/magazine-purchases', 'GET', ['search' => $user->name, 'search_by' => 'name']))->getData()['purchases'];
        $this->assertSame(4, $result->total());
        $result = $controller->index(Request::create('/admin/magazine-purchases', 'GET', ['search' => 'pi_delivery_target', 'search_by' => 'name']))->getData()['purchases'];
        $this->assertSame(0, $result->total());
    }

    public function test_magazine_delivery_pagination_preserves_filters_and_validates_input(): void
    {
        $user = $this->user(); $issue = $this->issue();
        for ($i = 0; $i < 17; $i++) MagazinePurchase::create([
            'user_id' => $user->id, 'magazine_issue_id' => $this->issue()->id, 'delivery_type' => 'print', 'amount_paid' => 20, 'transaction_id' => 'pi_page_'.$i,
        ]);
        $request = Request::create('/admin/magazine-purchases', 'GET', ['delivery_type' => 'print', 'per_page' => 15]);
        $this->app->instance('request', $request);
        $controller = new \App\Http\Controllers\Admin\MagazinePurchaseController;
        $result = $controller->index($request)->getData()['purchases'];
        $this->assertSame(17, $result->total());
        $this->assertCount(15, $result->items());
        $this->assertStringContainsString('delivery_type=print', $result->nextPageUrl());
        $this->assertStringContainsString('per_page=15', $result->nextPageUrl());
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $controller->index(Request::create('/admin/magazine-purchases', 'GET', ['date_from' => '2026-10-27', 'date_to' => '2026-10-01', 'per_page' => 1000]));
    }

    public function test_admin_subscription_list_includes_recurring_magazine_and_founders_records(): void
    {
        (require database_path('migrations/2026_12_14_000002_create_recurring_enrollments_table.php'))->up();
        $user = $this->user();
        $plan = $this->plan();
        $magazine = \App\Models\RecurringEnrollment::create(['user_id' => $user->id, 'plan_id' => $plan->id, 'kind' => 'magazine', 'interval' => 'month', 'delivery_type' => 'both', 'amount_minor' => 2417, 'currency' => 'usd', 'status' => 'trialing', 'starts_at' => now(), 'trial_ends_at' => now()->addDays(7)]);
        $founders = \App\Models\RecurringEnrollment::create(['user_id' => $user->id, 'kind' => 'founders', 'interval' => 'year', 'amount_minor' => 14900, 'currency' => 'usd', 'status' => 'active', 'starts_at' => now(), 'period_ends_at' => now()->addYear()]);
        \App\Models\RecurringPayment::create(['recurring_enrollment_id' => $founders->id, 'stripe_invoice_id' => 'in_founders_filter', 'amount_minor' => 14900, 'currency' => 'usd', 'paid_at' => now()]);
        $controller = new \App\Http\Controllers\Admin\SubscriptionController;
        $all = $controller->index(Request::create('/admin/subscriptions', 'GET', ['search' => $user->email]))->getData()['recurringSubscriptions'];
        $this->assertEqualsCanonicalizing([$magazine->id, $founders->id], $all->pluck('id')->all());
        $filtered = $controller->index(Request::create('/admin/subscriptions', 'GET', ['delivery_type' => 'both']))->getData()['recurringSubscriptions'];
        $this->assertSame([$magazine->id], $filtered->pluck('id')->all());
        $paid = $controller->index(Request::create('/admin/subscriptions', 'GET', ['search' => 'in_founders_filter', 'payment_status' => '1']))->getData()['recurringSubscriptions'];
        $this->assertSame([$founders->id], $paid->pluck('id')->all());
    }

    public function test_admin_subscription_filters_combine_search_package_support_format_and_review(): void
    {
        $user = $this->user(); $plan = $this->plan();
        $base = ['user_id' => $user->id, 'plan_id' => $plan->id, 'status' => 'active', 'payment_status' => 1,
            'start_date' => now()->subDay(), 'end_date' => now()->addMonth(), 'amount_paid' => 125,
            'delivery_type' => 'both', 'print_enabled' => true, 'support_amount' => 25, 'transaction_id' => 'pi_filter_target'];
        $match = Subscription::create($base);
        Subscription::create(array_merge($base, ['support_amount' => 0, 'transaction_id' => 'pi_no_support']));
        Subscription::create(array_merge($base, ['print_acknowledged_at' => now(), 'transaction_id' => 'pi_reviewed']));
        $controller = new \App\Http\Controllers\Admin\SubscriptionController;
        $result = $controller->index(Request::create('/admin/subscriptions', 'GET', [
            'search' => $user->email, 'plan_id' => $plan->id, 'support' => 'paid', 'delivery_type' => 'both', 'review' => 'pending', 'status' => 'active',
        ]))->getData()['subscriptions'];
        $this->assertSame([$match->id], $result->pluck('id')->all());
        $result = $controller->index(Request::create('/admin/subscriptions', 'GET', ['search' => 'pi_reviewed']))->getData()['subscriptions'];
        $this->assertSame(1, $result->total());
        $this->assertSame('pi_reviewed', $result->first()->transaction_id);
        $result = $controller->index(Request::create('/admin/subscriptions', 'GET', ['payment_status' => '0']))->getData()['subscriptions'];
        $this->assertSame(0, $result->total());
    }

    public function test_admin_subscription_expiry_and_date_filters_use_actual_dates_and_paginate(): void
    {
        $user = $this->user(); $plan = $this->plan();
        $base = ['user_id' => $user->id, 'plan_id' => $plan->id, 'status' => 'active', 'payment_status' => 1,
            'start_date' => now()->subMonth(), 'end_date' => now()->subDay(), 'amount_paid' => 100, 'delivery_type' => 'digital'];
        $expired = Subscription::create($base);
        Subscription::create(array_merge($base, ['start_date' => now()->addDay(), 'end_date' => now()->addMonth()]));
        $controller = new \App\Http\Controllers\Admin\SubscriptionController;
        $result = $controller->index(Request::create('/admin/subscriptions', 'GET', ['status' => 'expired']))->getData()['subscriptions'];
        $this->assertSame([$expired->id], $result->pluck('id')->all());
        $result = $controller->index(Request::create('/admin/subscriptions', 'GET', ['status' => 'scheduled']))->getData()['subscriptions'];
        $this->assertSame(1, $result->total());
        $result = $controller->index(Request::create('/admin/subscriptions', 'GET', [
            'date_field' => 'end_date', 'date_from' => now()->subDay()->toDateString(), 'date_to' => now()->subDay()->toDateString(), 'per_page' => 15,
        ]))->getData()['subscriptions'];
        $this->assertSame([$expired->id], $result->pluck('id')->all());
        $this->assertSame(15, $result->perPage());
    }

    public function test_admin_subscription_filters_reject_invalid_dates_and_fields(): void
    {
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        (new \App\Http\Controllers\Admin\SubscriptionController)->index(Request::create('/admin/subscriptions', 'GET', [
            'date_field' => 'transaction_id', 'date_from' => '2026-11-10', 'date_to' => '2026-11-01', 'per_page' => 10000,
        ]));
    }

    private function trialStripe(\App\Models\TrialEnrollment $enrollment): array
    {
        return ['id' => 'sub_trial_test', 'status' => 'trialing', 'default_payment_method' => 'pm_test',
            'trial_start' => now()->timestamp, 'trial_end' => now()->addDays(7)->timestamp,
            'cancel_at' => now()->addDays(7)->addYearNoOverflow()->timestamp, 'cancel_at_period_end' => false,
            'metadata' => ['trial_enrollment_id' => (string) $enrollment->id, 'user_id' => (string) $enrollment->user_id]];
    }

    public function test_guest_can_browse_packages_and_home_actions_without_signing_in(): void
    {
        $plan = $this->plan(); $this->configuredTrial();
        $this->get('/user/subscriptions')->assertOk()->assertSee($plan->name)->assertSee('Sign in to choose')->assertSee('7 days free')
            ->assertSee('href="'.route('user.subscriptions').'" class="btn btn-dark header-action"', false);
        $issue = $this->issue();
        $article = Article::create(['title' => 'Issue preview', 'status' => 'published', 'access_type' => 'paid', 'issue_id' => $issue->id]);
        $html = view('partials.home-magazine-actions', compact('article'))->render();
        $this->assertStringContainsString('Read Article', $html);
        $this->assertStringContainsString('Subscribe', $html);
        $this->actingAs($this->user());
        $html = view('partials.home-magazine-actions', compact('article'))->render();
        $this->assertStringContainsString('Read Article', $html);
        $this->assertStringNotContainsString('Read Magazine', $html);
        $this->assertStringContainsString('Subscribe', $html);
        RegistrationTrial::grant(auth()->user());
        $html = view('partials.home-magazine-actions', compact('article'))->render();
        $this->assertStringNotContainsString('Subscribe', $html);
        $this->assertStringNotContainsString('Buy this magazine', $html);
        $this->assertStringContainsString('href="'.route('user.magazine.reader', $issue).'"', $html);
        $this->assertStringContainsString('Read Magazine', $html);
        $this->assertStringContainsString('Read Article', $html);
        $this->assertSame(2, substr_count($html, '<a '));
        $this->get(route('user.magazine.reader', $issue))->assertOk()->assertViewIs('user.magazine-embed')
            ->assertSee('<iframe', false)->assertSee('src="'.$issue->pdf_url.'"', false);
    }

    public function test_three_day_trial_uses_configured_duration_in_checkout(): void
    {
        $this->withoutMiddleware(\App\Http\Middleware\ApiTokenAuth::class);
        $trial = $this->configuredTrial();
        $trial->update(['duration' => 3]);
        \Illuminate\Support\Facades\Http::fake(['https://api.stripe.com/v1/checkout/sessions' => \Illuminate\Support\Facades\Http::response(['id' => 'cs_dynamic_trial', 'url' => 'https://checkout.stripe.com/test'])]);
        $this->actingAs($this->user())->postJson('/api/user/trial/'.$trial->id.'/checkout', ['accept_trial_billing' => true])
            ->assertOk()->assertJsonPath('trial_days', 3);
        \Illuminate\Support\Facades\Http::assertSent(fn ($r) => $r['subscription_data']['trial_period_days'] === 3
            && str_starts_with($r['custom_text']['submit']['message'], '3 days free'));
    }

    public function test_selected_trial_collects_card_before_access_and_charges_for_only_one_year(): void
    {
        config(['services.stripe.subscription_webhook_secret' => null]);
        $this->withoutMiddleware(\App\Http\Middleware\ApiTokenAuth::class);
        $user = $this->user(); $trial = $this->configuredTrial();
        \Illuminate\Support\Facades\Http::fake(['https://api.stripe.com/v1/checkout/sessions' => \Illuminate\Support\Facades\Http::response(['id' => 'cs_trial_test', 'url' => 'https://checkout.stripe.com/test'])]);
        $this->actingAs($user)->postJson('/api/user/trial/'.$trial->id.'/checkout', ['accept_trial_billing' => true])
            ->assertOk()->assertJsonPath('requires_payment_setup', true);
        $this->assertSame(0, Subscription::count());
        \Illuminate\Support\Facades\Http::assertSent(fn ($r) => $r['subscription_data']['trial_period_days'] === 7 && $r['payment_method_collection'] === 'always' && $r['line_items'][0]['price_data']['unit_amount'] === 120000);
        $enrollment = \App\Models\TrialEnrollment::firstOrFail();
        $stripe = $this->trialStripe($enrollment); $stripe['cancel_at'] = null;
        $session = ['id' => 'cs_trial_test', 'mode' => 'subscription', 'status' => 'complete', 'subscription' => $stripe['id'], 'metadata' => $stripe['metadata']];
        \Illuminate\Support\Facades\Http::fake(function ($request) use ($session, $stripe) {
            if (str_contains($request->url(), 'checkout/sessions/')) return \Illuminate\Support\Facades\Http::response($session);
            return \Illuminate\Support\Facades\Http::response(array_merge($stripe, ['cancel_at' => $request->method() === 'POST' ? $request['cancel_at'] : null]));
        });
        $this->postJson('/api/user/trial/confirm', ['session_id' => 'cs_trial_test'])->assertOk()->assertJsonPath('trial.status', 'trialing');
        $this->postJson('/api/user/trial/confirm', ['session_id' => 'cs_trial_test'])->assertOk();
        $this->assertSame(1, Subscription::count());
        $this->assertTrue($user->hasActiveDigitalSubscription());
        \Illuminate\Support\Facades\Http::assertSent(fn ($r) => $r->method() === 'POST' && $r['cancel_at'] === now()->addDays(7)->addYearNoOverflow()->timestamp);
        $this->postJson('/api/user/trial/'.$trial->id.'/checkout', ['accept_trial_billing' => true])->assertUnprocessable();
    }

    public function test_trial_cancellation_preserves_trial_access_and_annual_invoice_is_idempotent(): void
    {
        $user = $this->user(); $trial = $this->configuredTrial();
        $enrollment = \App\Models\TrialEnrollment::create(['user_id' => $user->id, 'trial_plan_id' => $trial->id,
            'annual_plan_id' => $trial->trial_conversion_plan_id, 'annual_amount' => 1200, 'currency' => 'inr']);
        $stripe = $this->trialStripe($enrollment);
        $billing = app(\App\Services\TrialBillingService::class);
        $billing->sync($stripe);
        \Illuminate\Support\Facades\Http::fake(fn ($r) => \Illuminate\Support\Facades\Http::response(array_merge($stripe, ['cancel_at_period_end' => $r->method() === 'POST'])));
        $this->withoutMiddleware(\App\Http\Middleware\ApiTokenAuth::class)->actingAs($user)
            ->postJson('/api/user/trial/cancel')->assertOk()->assertJsonPath('trial.cancel_requested', true);
        $this->assertTrue($user->hasActiveDigitalSubscription());
        $this->travel(8)->days();
        $this->assertFalse($user->hasActiveDigitalSubscription());
        // A separate paid invoice extends access only after verified payment.
        $stripe['status'] = 'active';
        $stripe['cancel_at_period_end'] = true;
        \Illuminate\Support\Facades\Http::fake(fn () => \Illuminate\Support\Facades\Http::response($stripe));
        $invoice = ['id' => 'in_annual_test', 'subscription' => $stripe['id'], 'status' => 'paid', 'currency' => 'inr', 'amount_paid' => 120000];
        $billing->paidInvoice($invoice); $billing->paidInvoice($invoice);
        $this->assertSame(2, Subscription::count());
        $this->assertSame('1200.00', Subscription::latest('id')->first()->amount_paid);
        $this->assertTrue($user->hasActiveDigitalSubscription());
    }

    public function test_support_is_optional_and_snapshotted_in_mobile_payment(): void
    {
        $this->withoutMiddleware(\App\Http\Middleware\ApiTokenAuth::class);
        $user = $this->user(); $plan = $this->plan(); $plan->update(['support_amount' => 25]);
        $request = Request::create('/api/user/subscribe/'.$plan->id, 'POST', ['include_support' => 1]);
        $request->setUserResolver(fn () => $user);
        $selected = PackageSelection::forRequest($request, $plan);
        $this->assertSame(25.0, $selected->selected_support_amount);
        $selected = PackageSelection::fromMetadata($plan, ['delivery_type' => 'digital', 'support_amount' => '25'], 125);
        $this->assertEquals(100, $selected->price);
        $plan->update(['support_amount' => 99]);
        $history = [];
        $this->stripe([['id' => 'pi_support', 'status' => 'succeeded', 'amount_received' => 12500,
            'metadata' => ['user_id' => $user->id, 'plan_id' => $plan->id, 'delivery_type' => 'digital', 'support_amount' => '25']]], $history);
        $this->actingAs($user)->postJson('/api/user/subscription/confirm-payment', ['payment_intent_id' => 'pi_support'])
            ->assertCreated()->assertJsonPath('subscription.support_amount', '25.00')->assertJsonPath('subscription.amount_paid', '125.00');
    }

    public function test_web_support_is_a_separate_checkout_line_and_is_not_added_without_opt_in(): void
    {
        $user = $this->user(); $plan = $this->plan(); $plan->update(['support_amount' => 25]); $history = [];
        $this->stripe([
            ['id' => 'cs_support', 'url' => 'https://checkout.stripe.com/support'],
            ['id' => 'cs_plain', 'url' => 'https://checkout.stripe.com/plain'],
        ], $history);
        $this->actingAs($user)->post(route('user.subscribe', $plan), ['include_support' => 1])->assertRedirect('https://checkout.stripe.com/support');
        $this->post(route('user.subscribe', $plan))->assertRedirect('https://checkout.stripe.com/plain');
        parse_str((string) $history[0]['request']->getBody(), $withSupport);
        parse_str((string) $history[1]['request']->getBody(), $withoutSupport);
        $this->assertSame('10000', $withSupport['line_items'][0]['price_data']['unit_amount']);
        $this->assertSame('2500', $withSupport['line_items'][1]['price_data']['unit_amount']);
        $this->assertSame('25', $withSupport['metadata']['support_amount']);
        $this->assertCount(1, $withoutSupport['line_items']);
        $this->assertSame('0', $withoutSupport['metadata']['support_amount']);
    }

    public function test_signed_invoice_webhook_grants_once_and_failed_payment_does_not_grant_annual_access(): void
    {
        $user = $this->user(); $trial = $this->configuredTrial();
        $enrollment = \App\Models\TrialEnrollment::create(['user_id' => $user->id, 'trial_plan_id' => $trial->id,
            'annual_plan_id' => $trial->trial_conversion_plan_id, 'annual_amount' => 1200, 'currency' => 'inr']);
        $stripe = $this->trialStripe($enrollment);
        app(\App\Services\TrialBillingService::class)->sync($stripe);
        $this->travel(8)->days();
        $stripe['status'] = 'past_due';
        config(['services.stripe.subscription_webhook_secret' => 'whsec_test']);
        $invoice = ['id' => 'in_webhook', 'subscription' => $stripe['id'], 'status' => 'paid', 'amount_paid' => 120000, 'currency' => 'inr'];
        \Illuminate\Support\Facades\Http::fake(function ($request) use (&$stripe, $invoice) {
            return \Illuminate\Support\Facades\Http::response(str_contains($request->url(), '/invoices/') ? $invoice : $stripe);
        });
        $send = function ($type, $object, $valid = true) {
            $body = json_encode(['type' => $type, 'data' => ['object' => $object]]);
            $stamp = time(); $signature = hash_hmac('sha256', $stamp.'.'.$body, $valid ? 'whsec_test' : 'invalid');
            return $this->call('POST', '/stripe/subscriptions/webhook', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => 't='.$stamp.',v1='.$signature], $body);
        };
        $send('invoice.paid', $invoice, false)->assertStatus(400);
        $send('invoice.payment_failed', ['subscription' => $stripe['id']])->assertOk();
        $this->assertFalse($user->hasActiveDigitalSubscription());
        $this->actingAs($user)->get('/user/subscriptions')->assertSee('Trial billing')->assertSee('Cancel subscription');
        $stripe['status'] = 'active';
        $send('invoice.paid', $invoice)->assertOk();
        $send('invoice.paid', $invoice)->assertOk();
        $this->assertSame(2, Subscription::count());
        $this->assertTrue($user->hasActiveDigitalSubscription());
        $this->actingAs($user)->get('/user/subscriptions')->assertDontSee('Trial billing')->assertDontSee('Cancel subscription');
        $stripe['status'] = 'canceled';
        $send('customer.subscription.deleted', $stripe)->assertOk();
        $this->assertFalse($user->hasActiveDigitalSubscription());
    }

    public function test_scheduler_recovers_checkout_without_webhook_and_grants_only_verified_paid_invoices(): void
    {
        config(['services.stripe.subscription_webhook_secret' => null]);
        $user = $this->user(); $trial = $this->configuredTrial();
        $this->actingAs($user)->get('/user/subscriptions')->assertOk()
            ->assertSee('Start trial and set up payment')->assertDontSee('Trial payment setup is temporarily unavailable.');
        $enrollment = \App\Models\TrialEnrollment::create(['user_id' => $user->id, 'trial_plan_id' => $trial->id,
            'annual_plan_id' => $trial->trial_conversion_plan_id, 'annual_amount' => 1200, 'currency' => 'inr',
            'checkout_session_id' => 'cs_recover', 'status' => 'pending']);
        $stripe = $this->trialStripe($enrollment);
        $stripe['cancel_at'] = null;
        $invoices = [];
        \Illuminate\Support\Facades\Http::fake(function ($request) use (&$stripe, &$invoices) {
            if (str_contains($request->url(), 'checkout/sessions/')) return \Illuminate\Support\Facades\Http::response([
                'id' => 'cs_recover', 'mode' => 'subscription', 'status' => 'complete',
                'subscription' => $stripe['id'], 'metadata' => $stripe['metadata']]);
            if (str_contains($request->url(), '/invoices')) return \Illuminate\Support\Facades\Http::response(['data' => $invoices, 'has_more' => false]);
            if ($request->method() === 'POST') $stripe['cancel_at'] = $request['cancel_at'];
            return \Illuminate\Support\Facades\Http::response($stripe);
        });
        $this->artisan('trials:sync')->assertSuccessful();
        $this->assertSame('trialing', $enrollment->fresh()->status);
        $this->assertSame(1, Subscription::count());
        $this->assertSame(now()->addDays(7)->addYearNoOverflow()->timestamp, $stripe['cancel_at']);
        $this->travel(8)->days();
        $stripe['status'] = 'past_due';
        $this->artisan('trials:sync')->assertSuccessful();
        $this->assertFalse($user->hasActiveDigitalSubscription());
        $stripe['status'] = 'active';
        $invoices = [['id' => 'in_recovered', 'subscription' => $stripe['id'], 'status' => 'paid', 'currency' => 'inr', 'amount_paid' => 120000]];
        $this->artisan('trials:sync')->assertSuccessful();
        $this->artisan('trials:sync')->assertSuccessful();
        $this->assertSame(2, Subscription::count());
        $this->assertTrue($user->hasActiveDigitalSubscription());
        $stripe['status'] = 'canceled';
        $this->artisan('trials:sync')->assertSuccessful();
        $this->assertFalse($user->hasActiveDigitalSubscription());
    }

    public function test_scheduler_continues_after_provider_failure_and_reports_failure(): void
    {
        $trial = $this->configuredTrial();
        foreach (['cs_failure', 'cs_open'] as $session) {
            $user = User::create(['name' => $session, 'email' => $session.'@example.com', 'password' => 'Password123!']);
            \App\Models\TrialEnrollment::create(['user_id' => $user->id, 'trial_plan_id' => $trial->id,
                'annual_plan_id' => $trial->trial_conversion_plan_id, 'annual_amount' => 1200, 'currency' => 'inr',
                'checkout_session_id' => $session, 'status' => 'pending']);
        }
        \Illuminate\Support\Facades\Http::fake(function ($request) {
            if (str_contains($request->url(), 'cs_failure')) return \Illuminate\Support\Facades\Http::response([], 503);
            $enrollment = \App\Models\TrialEnrollment::where('checkout_session_id', 'cs_open')->firstOrFail();
            return \Illuminate\Support\Facades\Http::response(['id' => 'cs_open', 'status' => 'open',
                'metadata' => ['trial_enrollment_id' => $enrollment->id, 'user_id' => $enrollment->user_id]]);
        });
        $this->artisan('trials:sync')->assertFailed();
        \Illuminate\Support\Facades\Http::assertSent(fn ($request) => str_contains($request->url(), 'cs_open'));
        $this->assertSame(0, Subscription::count());
    }

    public function test_trial_confirmation_checks_ownership_and_does_not_grant_without_payment_method(): void
    {
        $this->withoutMiddleware(\App\Http\Middleware\ApiTokenAuth::class);
        $user = $this->user(); $trial = $this->configuredTrial();
        $enrollment = \App\Models\TrialEnrollment::create(['user_id' => $user->id, 'trial_plan_id' => $trial->id,
            'annual_plan_id' => $trial->trial_conversion_plan_id, 'annual_amount' => 1200, 'currency' => 'inr']);
        $stripe = $this->trialStripe($enrollment); $stripe['default_payment_method'] = null;
        $session = ['mode' => 'subscription', 'status' => 'complete', 'subscription' => $stripe['id'], 'metadata' => $stripe['metadata']];
        \Illuminate\Support\Facades\Http::fake(fn ($r) => \Illuminate\Support\Facades\Http::response(str_contains($r->url(), 'checkout/sessions/') ? $session : $stripe));
        $this->actingAs($user)->postJson('/api/user/trial/confirm', ['session_id' => 'cs_test'])->assertUnprocessable();
        $this->assertSame(0, Subscription::count());
        $other = User::create(['name' => 'Other', 'email' => 'other@example.com', 'password' => 'Password123!']);
        $this->actingAs($other)->postJson('/api/user/trial/confirm', ['session_id' => 'cs_test'])->assertForbidden();
        $this->getJson('/api/user/trial')->assertOk()->assertJsonPath('trial', null);
    }

    public function test_author_migration_preserves_byline_and_admin_saves_plain_name(): void
    {
        $user = $this->user();
        $article = Article::create(['title' => 'Legacy', 'content' => '', 'author_id' => $user->id]);
        (require database_path('migrations/2026_10_28_000003_add_author_name_to_articles.php'))->up();
        $this->assertSame('Reader', $article->fresh()->author_name);
        $categoryId = DB::table('categories')->insertGetId(['category_name' => 'News']);
        $request = Request::create('/admin/articles', 'POST', [
            'title' => 'New byline', 'author_name' => 'Guest Writer', 'status' => 'draft', 'categories' => [$categoryId],
        ]);
        (new \App\Http\Controllers\Admin\ArticleController)->store($request);
        $saved = Article::where('title', 'New byline')->firstOrFail();
        $this->assertNull($saved->author_id);
        $this->assertSame('Guest Writer', $saved->author_name);
        $data = (new \App\Http\Resources\ArticleResource($saved))->toArray(Request::create('/api/articles'));
        $this->assertSame('Guest Writer', $data['author_name']);
        $this->assertSame(['id' => null, 'name' => 'Guest Writer'], $data['author']);
    }

    public function test_current_package_is_disabled_and_repeat_purchase_is_blocked_until_expiry(): void
    {
        $this->withoutMiddleware(\App\Http\Middleware\ApiTokenAuth::class);
        $user = $this->user();
        $plan = Plan::create(['name' => 'Monthly reader', 'digital_price' => 100, 'price' => 100, 'duration' => 1, 'duration_type' => 'months', 'status' => 1]);
        $subscription = Subscription::create(['user_id' => $user->id, 'plan_id' => $plan->id, 'delivery_type' => 'digital', 'status' => 'active', 'payment_status' => 1, 'start_date' => now()->subDay(), 'end_date' => now()->addMonth(), 'amount_paid' => 100]);
        $this->actingAs($user)->get(route('user.subscriptions'))->assertOk()->assertSee('Current package')->assertSee('disabled aria-disabled="true"', false);
        $this->post(route('user.subscribe', $plan), ['delivery_type' => 'digital'])->assertSessionHasErrors('plan');
        $this->postJson('/api/user/subscribe/'.$plan->id, ['delivery_type' => 'digital'])->assertUnprocessable()->assertJsonValidationErrors('plan');
        $this->postJson('/api/user/subscription/payment-intent/'.$plan->id, ['delivery_type' => 'digital'])->assertUnprocessable()->assertJsonValidationErrors('plan');
        $this->assertSame(1, Subscription::count());
        $subscription->update(['end_date' => now()->subSecond()]);
        $this->assertFalse($user->hasCurrentPackage($plan->id, 'digital'));
        $this->postJson('/api/user/subscribe/'.$plan->id, ['delivery_type' => 'digital'])->assertStatus(402);
    }

    public function test_api_login_keeps_print_purchase_intent_even_with_digital_access(): void
    {
        $user = $this->user(); $magazine = $this->issue();
        MagazinePurchase::create(['user_id' => $user->id, 'magazine_issue_id' => $magazine->id, 'delivery_type' => 'digital', 'amount_paid' => 25, 'transaction_id' => 'cs_context']);
        $this->postJson('/api/login', ['email' => $user->email, 'password' => 'Password123!', 'magazine_id' => $magazine->id, 'delivery_type' => 'print'])
            ->assertOk()->assertJsonPath('purchase_context.delivery_type', 'print')
            ->assertJsonPath('purchase_context.show_selected_magazine', true)
            ->assertJsonPath('purchase_context.next_action', 'subscriptions');
        $this->postJson('/api/login', ['email' => $user->email, 'password' => 'Password123!'])
            ->assertOk()->assertJsonPath('purchase_context.show_selected_magazine', false)
            ->assertJsonPath('purchase_context.magazine', null);
    }

    public function test_login_issues_direct_lookup_token_and_logout_revokes_it(): void
    {
        $user = $this->user();
        $response = $this->postJson('/api/login', ['email' => $user->email, 'password' => 'Password123!'])->assertOk();
        $token = $response->json('token');
        $this->assertSame(60, strlen($token));
        $this->assertDatabaseHas('api_tokens', ['user_id' => $user->id, 'token' => hash('sha256', $token)]);
        $this->withToken($token)->getJson('/api/user/subscription/status')->assertOk();
        $this->postJson('/api/user/logout')->assertOk();
        $this->assertDatabaseMissing('api_tokens', ['token' => hash('sha256', $token)]);
        $this->getJson('/api/user/subscription/status')->assertUnauthorized();
    }

    public function test_trial_upgrade_api_returns_stripe_checkout(): void
    {
        (require database_path('migrations/2026_12_14_000002_create_recurring_enrollments_table.php'))->up();
        (require database_path('migrations/2026_12_17_000001_create_recurring_trial_changes_table.php'))->up();
        (require database_path('migrations/2026_12_17_000004_create_founders_trial_changes_table.php'))->up();
        (require database_path('migrations/2026_12_18_000002_create_paid_trial_upgrades_table.php'))->up();
        (require database_path('migrations/2026_12_19_000004_add_stripe_token_to_paid_trial_upgrades.php'))->up();
        $user = $this->user();
        $current = $this->plan();
        $target = Plan::create(['name' => 'Annual Print', 'duration' => 1, 'duration_type' => 'years', 'price' => 145, 'both_price' => 145, 'status' => 1]);
        $start = now()->subDay(); $trialEnd = $start->copy()->addDays(7);
        $enrollment = \App\Models\RecurringEnrollment::create(['user_id' => $user->id, 'plan_id' => $current->id, 'kind' => 'magazine', 'interval' => 'month', 'delivery_type' => 'digital', 'amount_minor' => 499, 'currency' => 'usd', 'status' => 'trialing', 'stripe_subscription_id' => 'sub_upgrade', 'stripe_schedule_id' => 'sub_sched_upgrade', 'starts_at' => $start, 'trial_ends_at' => $trialEnd]);
        $token = 'trial-upgrade-api-token';
        \App\Models\ApiToken::create(['user_id' => $user->id, 'token' => hash('sha256', $token)]);
        $this->fakePaidTrialCheckout($start, $trialEnd);
        $address = array_merge($this->address(), ['city' => 'New York', 'state' => 'NY', 'postal_code' => '10001', 'country' => 'US']);
        $this->withToken($token)->postJson('/api/user/membership/'.$enrollment->id.'/trial-upgrade/magazine', ['plan_id' => $target->id, 'delivery_type' => 'both', 'delivery_address' => $address, 'expected_amount_minor' => 14500, 'accept_recurring_billing' => 1])
            ->assertOk()->assertJsonPath('checkout_url', 'https://checkout.stripe.test/session')->assertJsonStructure(['change_id', 'session_id']);
    }

    public function test_founders_api_checkout_checks_consent_and_uses_admin_prices(): void
    {
        (require database_path('migrations/2026_12_14_000002_create_recurring_enrollments_table.php'))->up();
        $user = $this->user();
        $token = 'founders-api-checkout-token';
        \App\Models\ApiToken::create(['user_id' => $user->id, 'token' => hash('sha256', $token)]);
        \Illuminate\Support\Facades\Http::fake(fn ($request) => str_ends_with($request->url(), '/customers')
            ? \Illuminate\Support\Facades\Http::response(['id' => 'cus_api_founders'])
            : \Illuminate\Support\Facades\Http::response(['id' => 'cs_test_founders_api', 'url' => 'https://checkout.stripe.com/test', 'mode' => 'setup']));
        $body = ['interval' => 'month', 'monthly_amount_minor' => 1500, 'annual_amount_minor' => 14900];
        $this->withToken($token)->postJson('/api/user/founders-circle/checkout', $body)->assertUnprocessable();
        $this->postJson('/api/user/founders-circle/checkout', $body + ['accept_recurring' => 1])
            ->assertOk()->assertJsonPath('session_id', 'cs_test_founders_api')->assertJsonPath('checkout_url', 'https://checkout.stripe.com/test');
        $this->assertSame(1500, \App\Models\RecurringEnrollment::firstOrFail()->amount_minor);
    }

    public function test_plans_api_exposes_active_founders_pricing_and_recurring_current_plans(): void
    {
        (require database_path('migrations/2026_12_14_000002_create_recurring_enrollments_table.php'))->up();
        $user = $this->user();
        $plan = $this->plan();
        \App\Models\RecurringEnrollment::create(['user_id' => $user->id, 'plan_id' => $plan->id, 'kind' => 'magazine', 'interval' => 'month', 'delivery_type' => 'digital', 'amount_minor' => 499, 'currency' => 'usd', 'status' => 'trialing', 'starts_at' => now(), 'trial_ends_at' => now()->addDays(7), 'period_ends_at' => now()->addDays(7), 'stripe_subscription_id' => 'sub_current_api']);
        $token = 'current-api-plan-token';
        \App\Models\ApiToken::create(['user_id' => $user->id, 'token' => hash('sha256', $token)]);
        $response = $this->withToken($token)->getJson('/api/plans')->assertOk()
            ->assertJsonPath('founders_circle.name', 'Founders Circle')
            ->assertJsonPath('founders_circle.monthly_price', '15.00')
            ->assertJsonPath('founders_circle.annual_price', '149.00')
            ->assertJsonPath('founders_circle.includes_digital', true);
        $planData = collect($response->json('data'))->firstWhere('id', $plan->id);
        $this->assertTrue($planData['is_current']);
        $this->assertTrue($planData['auto_renew']);
        $this->assertSame(7, $planData['trial_days']);
        $this->assertFalse($planData['trial_eligible']);
        \App\Models\FoundersCircleSetting::findOrFail(1)->update(['is_active' => false]);
        $this->getJson('/api/plans')->assertOk()->assertJsonPath('founders_circle', null);
    }

    public function test_plans_identify_current_package_using_token_and_optional_matching_user_id(): void
    {
        $user = $this->user();
        $plan = $this->plan();
        Subscription::create(['user_id' => $user->id, 'plan_id' => $plan->id, 'delivery_type' => 'digital', 'status' => 'active', 'payment_status' => 1, 'start_date' => now()->subDay(), 'end_date' => now()->addMonth(), 'amount_paid' => 100]);
        $this->getJson('/api/plans/'.$plan->id)->assertOk()->assertJsonPath('data.is_current', false);
        $this->getJson('/api/plans?user_id='.$user->id)->assertUnauthorized();
        $token = 'plan-reader-token';
        \App\Models\ApiToken::create(['user_id' => $user->id, 'token' => hash('sha256', $token)]);
        $this->withToken($token)->getJson('/api/plans/'.$plan->id.'?user_id='.$user->id)->assertOk()
            ->assertJsonPath('data.is_current', true)->assertJsonPath('data.formats.0.is_current', true)
            ->assertHeader('Cache-Control', 'no-store, private');
        $response = $this->getJson('/api/plans?user_id='.$user->id)->assertOk();
        $this->assertTrue(collect($response->json('data'))->firstWhere('id', $plan->id)['is_current']);
        $this->getJson('/api/plans?user_id='.($user->id + 1))->assertForbidden();
        $user->subscriptions()->update(['end_date' => now()->subSecond()]);
        $this->getJson('/api/plans/'.$plan->id)->assertOk()->assertJsonPath('data.is_current', false);
        $this->withToken('invalid')->getJson('/api/plans')->assertUnauthorized();
    }

    public function test_magazine_paymentsheet_preserves_price_and_address_and_confirmation_is_idempotent(): void
    {
        $this->withoutMiddleware(\App\Http\Middleware\ApiTokenAuth::class);
        $user = $this->user(); $issue = $this->issue(); $issue->update(['both_price' => 50]); $history = [];
        $metadata = ['purchase_type' => 'magazine', 'user_id' => $user->id, 'magazine_issue_id' => $issue->id, 'delivery_type' => 'both', 'print_enabled' => '1'];
        foreach ($this->address() as $key => $value) $metadata['delivery_'.$key] = $value;
        $intent = ['id' => 'pi_magazine', 'status' => 'succeeded', 'amount' => 5000, 'amount_received' => 5000, 'metadata' => $metadata];
        $this->stripe([['id' => 'cus_test'], ['secret' => 'ek_test'], ['id' => 'pi_magazine', 'client_secret' => 'pi_magazine_secret_test', 'amount' => 5000, 'currency' => 'inr'], $intent, $intent], $history);
        $this->actingAs($user)->postJson('/api/user/magazines/'.$issue->id.'/checkout', ['delivery_type' => 'both', 'price' => 1, 'delivery_address' => $this->address()])
            ->assertOk()->assertJsonPath('client_secret', 'pi_magazine_secret_test')->assertJsonPath('paymentIntent', 'pi_magazine_secret_test')
            ->assertJsonPath('amount', 5000)->assertJsonPath('ephemeralKey', 'ek_test')->assertJsonPath('customer', 'cus_test');
        $body = (string) $history[2]['request']->getBody(); parse_str($body, $params);
        $this->assertSame('5000', $params['amount']);
        $this->assertSame('Kochi', $params['metadata']['delivery_city']);
        $this->assertSame(0, MagazinePurchase::count());
        $issue->update(['both_price' => 500]);
        $this->postJson('/api/user/magazines/confirm-payment', ['payment_intent_id' => 'pi_magazine'])
            ->assertCreated()->assertJsonPath('can_read', true)->assertJsonPath('delivery_type', 'both');
        $this->postJson('/api/user/magazines/confirm-payment', ['payment_intent_id' => 'pi_magazine'])->assertOk();
        $this->assertSame(1, MagazinePurchase::count());
        $this->assertSame('50.00', MagazinePurchase::first()->amount_paid);
        $this->assertSame('Kochi', MagazinePurchase::first()->delivery_address['city']);
    }

    public function test_magazine_payment_rejects_wrong_account_kind_and_incomplete_payment(): void
    {
        $this->withoutMiddleware(\App\Http\Middleware\ApiTokenAuth::class);
        $user = $this->user(); $issue = $this->issue(); $history = [];
        $metadata = ['purchase_type' => 'magazine', 'user_id' => $user->id, 'magazine_issue_id' => $issue->id, 'delivery_type' => 'digital'];
        $this->stripe([
            ['id' => 'pi_wrong', 'status' => 'succeeded', 'metadata' => array_merge($metadata, ['user_id' => 999])],
            ['id' => 'pi_plan', 'status' => 'succeeded', 'metadata' => array_merge($metadata, ['purchase_type' => 'plan'])],
            ['id' => 'pi_pending', 'status' => 'processing', 'metadata' => $metadata],
        ], $history);
        foreach (['pi_wrong', 'pi_plan', 'pi_pending'] as $id) {
            $this->actingAs($user)->postJson('/api/user/magazines/confirm-payment', ['payment_intent_id' => $id])->assertUnprocessable();
        }
        $this->assertSame(0, MagazinePurchase::count());
    }

    public function test_print_only_free_magazine_does_not_unlock_digital_and_is_not_duplicated(): void
    {
        $this->withoutMiddleware(\App\Http\Middleware\ApiTokenAuth::class);
        $user = $this->user(); $issue = $this->issue(); $issue->update(['print_price' => 0]);
        $body = ['delivery_type' => 'print', 'delivery_address' => $this->address()];
        $this->actingAs($user)->postJson('/api/user/magazines/'.$issue->id.'/payment-intent', $body)
            ->assertCreated()->assertJsonPath('requires_payment', false)->assertJsonPath('can_read', false);
        $this->postJson('/api/user/magazines/'.$issue->id.'/checkout', $body)->assertOk()->assertJsonPath('already_purchased', true);
        $this->assertSame(1, MagazinePurchase::count());
    }

    private function user(): User
    {
        return User::create(['name' => 'Reader', 'email' => 'reader@example.com', 'password' => 'Password123!']);
    }

    private function plan(): Plan
    {
        return Plan::create(['name' => 'Monthly Reader', 'duration' => 1, 'duration_type' => 'months',
            'price' => 100, 'digital_price' => 100, 'print_price' => 150, 'both_price' => 200, 'print_enabled' => true, 'status' => 1]);
    }

    private function issue(string $date = '2026-10-27'): MagazineIssue
    {
        return MagazineIssue::create(['title' => 'Magazine '.$date, 'issue_date' => $date, 'pdf_url' => 'https://example.com/reader', 'price' => 25]);
    }

    private function address(): array
    {
        return ['name' => 'Reader', 'phone' => '1234567890', 'line1' => '12 Main Street', 'city' => 'Kochi', 'state' => 'Kerala', 'postal_code' => '682001', 'country' => 'India'];
    }

    private function stripe(array $responses, array &$history): void
    {
        $handler = HandlerStack::create(new MockHandler(array_map(fn ($data) => new Response(200, ['Content-Type' => 'application/json'], json_encode($data)), $responses)));
        $handler->push(Middleware::history($history));
        $this->app->bind(Client::class, fn () => new Client(['base_uri' => 'https://api.stripe.com/v1/', 'handler' => $handler]));
    }

    public function test_web_checkout_charges_selected_format_and_keeps_it_after_admin_edits(): void
    {
        $user = $this->user(); $plan = $this->plan(); $history = [];
        $metadata = ['user_id' => $user->id, 'plan_id' => $plan->id, 'delivery_type' => 'print', 'print_enabled' => '1'];
        foreach ($this->address() as $key => $value) $metadata['delivery_'.$key] = $value;
        $this->stripe([
            ['id' => 'cs_print', 'url' => 'https://checkout.stripe.com/test'],
            ['id' => 'cs_print', 'payment_status' => 'paid', 'payment_intent' => 'pi_print', 'amount_total' => 15000, 'metadata' => $metadata],
            ['id' => 'cs_print', 'payment_status' => 'paid', 'payment_intent' => 'pi_print', 'amount_total' => 15000, 'metadata' => $metadata],
        ], $history);
        $this->actingAs($user)->post(route('user.subscribe', $plan), ['delivery_type' => 'print', 'price' => 1, 'delivery_address' => $this->address()])->assertRedirect('https://checkout.stripe.com/test');
        parse_str((string) $history[0]['request']->getBody(), $sent);
        $this->assertEquals(15000, $sent['line_items'][0]['price_data']['unit_amount']);
        $this->assertSame('print', $sent['metadata']['delivery_type']);
        $plan->update(['print_price' => null, 'both_price' => 900]);
        $this->get(route('user.subscribe.success', ['session_id' => 'cs_print']))->assertRedirect(route('user.dashboard'));
        $this->get(route('user.subscribe.success', ['session_id' => 'cs_print']))->assertRedirect(route('user.dashboard'));
        $subscription = Subscription::firstOrFail();
        $this->assertSame(1, Subscription::count());
        $this->assertSame('print', $subscription->delivery_type);
        $this->assertSame('150.00', $subscription->amount_paid);
        $this->assertSame('Kochi', $subscription->delivery_address['city']);
        $this->assertFalse($user->canReadMagazine($this->issue()));
    }

    public function test_api_payment_intent_charges_both_price_and_confirmation_restores_format(): void
    {
        $this->withoutMiddleware(\App\Http\Middleware\ApiTokenAuth::class);
        $user = $this->user(); $user->update(['stripe_customer_id' => 'cus_test']); $plan = $this->plan(); $history = [];
        $metadata = ['user_id' => $user->id, 'plan_id' => $plan->id, 'delivery_type' => 'both', 'print_enabled' => '1'];
        foreach ($this->address() as $key => $value) $metadata['delivery_'.$key] = $value;
        $this->stripe([
            ['secret' => 'eph_test'], ['id' => 'pi_both', 'client_secret' => 'secret', 'amount' => 20000],
            ['id' => 'pi_both', 'status' => 'succeeded', 'amount_received' => 20000, 'metadata' => $metadata],
        ], $history);
        $this->actingAs($user)->postJson('/api/user/subscription/payment-intent/'.$plan->id, ['delivery_type' => 'both', 'amount' => 1, 'delivery_address' => $this->address()])
            ->assertOk()->assertJsonPath('delivery_type', 'both')->assertJsonPath('amount', 20000);
        parse_str((string) $history[1]['request']->getBody(), $sent);
        $this->assertEquals(20000, $sent['amount']);
        $plan->update(['both_price' => 999]);
        $this->postJson('/api/user/subscription/confirm-payment', ['payment_intent_id' => 'pi_both'])->assertCreated()
            ->assertJsonPath('subscription.delivery_type', 'both')->assertJsonPath('subscription.amount_paid', '200.00');
        $this->assertTrue($user->canReadMagazine($this->issue()));
    }

    public function test_unsupported_formats_missing_addresses_and_repeat_trials_are_rejected(): void
    {
        $this->withoutMiddleware(\App\Http\Middleware\ApiTokenAuth::class);
        $user = $this->user(); $plan = $this->plan(); $plan->update(['print_price' => null]);
        $this->actingAs($user)->postJson('/api/user/subscription/payment-intent/'.$plan->id, ['delivery_type' => 'print'])->assertUnprocessable()->assertJsonValidationErrors('delivery_type');
        $this->postJson('/api/user/subscription/payment-intent/'.$plan->id, ['delivery_type' => 'both'])->assertUnprocessable()->assertJsonValidationErrors('delivery_address');
        $trial = RegistrationTrial::grant($user);
        $this->postJson('/api/user/subscribe/'.$trial->plan_id)->assertUnprocessable()->assertJsonValidationErrors('accept_trial_billing');
        $this->assertSame(1, Subscription::count());
    }

    public function test_trial_uses_admin_duration_and_does_not_rewrite_existing_expiry(): void
    {
        $first = RegistrationTrial::grant($this->user());
        $this->assertSame('2026-11-03 12:00:00', $first->end_date->format('Y-m-d H:i:s'));
        $first->plan->update(['duration' => 3]);
        $other = User::create(['name' => 'Other', 'email' => 'other@example.com', 'password' => 'Password123!']);
        $second = RegistrationTrial::grant($other);
        $this->assertSame('2026-10-30 12:00:00', $second->end_date->format('Y-m-d H:i:s'));
        $this->assertSame('2026-11-03 12:00:00', $first->fresh()->end_date->format('Y-m-d H:i:s'));
    }

    public function test_subscriptions_library_only_shows_single_magazine_purchases(): void
    {
        $user = $this->user(); RegistrationTrial::grant($user);
        $current = $this->issue(); $old = $this->issue('2026-09-01');
        $this->actingAs($user)->get(route('user.subscriptions'))->assertOk()->assertDontSee('My purchased magazines');
        MagazinePurchase::create(['user_id' => $user->id, 'magazine_issue_id' => $old->id, 'delivery_type' => 'digital', 'amount_paid' => 20, 'transaction_id' => 'pi_library_test', 'purchased_at' => now()]);
        $response = $this->get(route('user.subscriptions'))->assertOk()->assertSee('My purchased magazines');
        $this->assertSame([$old->id], $response->viewData('purchasedMagazines')->pluck('id')->all());
        $this->assertTrue($user->canReadMagazine($current));
        $this->get('/user/dashboard')->assertRedirect(route('user.subscriptions'));
    }

    public function test_purchase_api_excludes_magazines_available_only_through_subscription(): void
    {
        $this->withoutMiddleware(\App\Http\Middleware\ApiTokenAuth::class);
        $user = $this->user();
        RegistrationTrial::grant($user);
        $this->issue();
        $owned = $this->issue('2026-09-01');
        $this->actingAs($user)->getJson('/api/user/magazine-purchases')->assertOk()
            ->assertJsonCount(0, 'data')->assertJsonCount(0, 'magazines')
            ->assertJsonPath('has_active_digital_subscription', true);
        MagazinePurchase::create(['user_id' => $user->id, 'magazine_issue_id' => $owned->id,
            'delivery_type' => 'digital', 'amount_paid' => 20, 'transaction_id' => 'pi_api_library', 'purchased_at' => now()]);
        $this->getJson('/api/user/magazine-purchases')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonCount(1, 'magazines')->assertJsonPath('magazines.0.id', $owned->id);
    }

    public function test_search_returns_only_published_matches_and_hides_paid_content(): void
    {
        Article::create(['title' => 'Faith today', 'summary' => 'Hope', 'content' => 'Private text', 'status' => 'published', 'access_type' => 'paid']);
        Article::create(['title' => 'Faith draft', 'status' => 'draft']);
        Article::create(['title' => 'Another article', 'status' => 'published']);
        $this->getJson('/api/articles/search?q=faith&per_page=1')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Faith today')->assertJsonPath('data.0.content', null)
            ->assertJsonPath('data.0.is_locked', true)->assertJsonPath('meta.total', 1)->assertJsonPath('meta.per_page', 1);
        $this->getJson('/api/articles/search?q=f')->assertUnprocessable()->assertJsonValidationErrors('q');
        $this->getJson('/api/articles/search?q=faith&per_page=1000')->assertUnprocessable()->assertJsonValidationErrors('per_page');
    }

    public function test_web_article_search_includes_content_rows_and_excludes_drafts(): void
    {
        $visible = \App\Models\Article::create(['title' => 'A published story', 'status' => 'published']);
        $draft = \App\Models\Article::create(['title' => 'A hidden story', 'status' => 'draft', 'content' => 'Unique search phrase']);
        $visible->blocks()->create(['block_type' => 'text_image', 'block_order' => 0, 'block_data' => ['content' => '<p>Unique search phrase</p>']]);

        $view = app(\App\Http\Controllers\FrontendController::class)->searchArticles(\Illuminate\Http\Request::create('/search/articles', 'GET', ['search' => 'Unique search phrase']));
        $this->assertSame('frontend.article-search', $view->name());
        $this->assertSame([$visible->id], $view->getData()['articles']->pluck('id')->all());
    }

    public function test_article_editor_creates_and_reassigns_magazine_mapping(): void
    {
        (require database_path('migrations/2026_10_28_000003_add_author_name_to_articles.php'))->up();
        $user = $this->user(); $issue = $this->issue(); $other = $this->issue('2026-11-01');
        $category = DB::table('categories')->insertGetId(['category_name' => 'Faith']);
        $controller = new \App\Http\Controllers\Admin\ArticleController;
        $data = ['title' => 'Mapped article', 'author_name' => 'Guest Writer', 'categories' => [$category], 'issue_id' => $issue->id, 'access_type' => 'paid', 'status' => 'published'];
        $controller->store(Request::create('/admin/articles', 'POST', $data));
        $article = Article::firstOrFail();
        $this->assertSame($issue->id, $article->issue_id);
        $data['issue_id'] = $other->id;
        $controller->update(Request::create('/admin/articles/1', 'PUT', $data), $article);
        $this->assertSame($other->id, $article->fresh()->issue_id);
    }

    public function test_new_account_returns_to_selected_magazine_without_automatic_trial(): void
    {
        $issue = $this->issue('2026-09-01');
        $article = Article::create(['title' => 'Past issue preview', 'status' => 'published', 'issue_id' => $issue->id]);
        $buy = route('user.article.magazine.buy', $article);
        $this->get($buy)->assertRedirect(route('register'));
        $this->post('/register', ['name' => 'New reader', 'email' => 'new@example.com', 'password' => 'Password123!', 'password_confirmation' => 'Password123!'])->assertRedirect($buy);
        $this->get($buy)->assertRedirect(route('user.subscriptions', ['magazine' => $issue->id]));
        $this->assertSame($issue->id, session('selected_magazine_id'));
    }

    public function test_api_registration_preserves_magazine_context_for_purchase_options(): void
    {
        $issue = $this->issue('2026-09-01');
        $this->postJson('/api/register', ['name' => 'New reader', 'email' => 'new@example.com', 'password' => 'Password123!', 'password_confirmation' => 'Password123!', 'magazine_id' => $issue->id])
            ->assertCreated()->assertJsonPath('purchase_context.magazine_id', $issue->id)
            ->assertJsonPath('purchase_context.next_action', 'subscriptions');
        $this->assertSame(0, Subscription::count());
    }

    public function test_trial_unlocks_all_issue_dates_and_stops_at_expiry(): void
    {
        $user = $this->user(); RegistrationTrial::grant($user);
        $before = $this->issue('2026-10-26'); $during = $this->issue('2026-10-30'); $after = $this->issue('2026-11-04');
        $this->assertTrue($user->canReadMagazine($before));
        $this->assertTrue($user->canReadMagazine($during));
        $this->assertTrue($user->canReadMagazine($after));
        $this->travelTo(\Carbon\Carbon::parse('2026-11-03 12:00:01'));
        $this->assertFalse($user->canReadMagazine($during));
    }

    public function test_package_tabs_preserve_selected_magazine_and_display_selected_price(): void
    {
        $user = $this->user(); $this->plan(); $magazine = $this->issue('2026-09-01');
        $this->actingAs($user)->get(route('user.subscriptions', ['magazine' => $magazine->id, 'type' => 'both']))
            ->assertOk()->assertSee('USD 200.00')->assertSee('USD 25.00')->assertSee('Your selected magazine')
            ->assertSee('Digital + Print')->assertSee('Print only.');
        $this->get(route('user.subscriptions', ['magazine' => $magazine->id, 'type' => 'print']))->assertOk()->assertSee('USD 150.00')
            ->assertSee($magazine->title)->assertSee('name="delivery_type" value="print"', false);
    }

    public function test_admin_can_offer_only_print_then_add_digital_and_both_prices(): void
    {
        $controller = new \App\Http\Controllers\Admin\PlanController;
        $data = ['name' => 'Flexible package', 'duration' => 1, 'duration_type' => 'months', 'print_price' => 150];
        $controller->store(Request::create('/admin/plans', 'POST', $data));
        $plan = Plan::firstOrFail();
        $this->assertSame(['print' => '150.00'], $plan->prices());
        $data['digital_price'] = 100; $data['both_price'] = 200;
        $controller->update(Request::create('/admin/plans/'.$plan->id, 'PUT', $data), $plan->id);
        $this->assertSame(['digital' => '100.00', 'print' => '150.00', 'both' => '200.00'], $plan->fresh()->prices());
    }

    public function test_api_dashboard_and_buy_options_return_library_destination(): void
    {
        $this->withoutMiddleware(\App\Http\Middleware\ApiTokenAuth::class);
        $user = $this->user(); $issue = $this->issue();
        $owned = Article::create(['title' => 'My issue article', 'status' => 'published', 'access_type' => 'paid', 'issue_id' => $issue->id]);
        $other = Article::create(['title' => 'Locked article', 'status' => 'published', 'access_type' => 'paid', 'issue_id' => $this->issue('2026-09-01')->id]);
        MagazinePurchase::create(['user_id' => $user->id, 'magazine_issue_id' => $issue->id, 'amount_paid' => 25, 'transaction_id' => 'cs_owned']);
        $this->actingAs($user)->getJson('/api/user/dashboard')->assertOk()->assertJsonCount(1, 'latest_articles')
            ->assertJsonPath('latest_articles.0.id', $owned->id)->assertJsonCount(1, 'magazines');
        $this->getJson('/api/user/articles/'.$owned->id.'/buy-options')->assertOk()->assertJsonPath('next_action', 'dashboard');
        $this->getJson('/api/user/articles/'.$other->id.'/buy-options')->assertOk()->assertJsonPath('next_action', 'subscriptions');
    }

    public function test_admin_magazine_prices_allow_print_only_without_reader(): void
    {
        $controller = new \App\Http\Controllers\Admin\MagazineIssueController;
        $controller->store(Request::create('/admin/magazine-issues', 'POST', ['title' => 'Print edition', 'print_price' => 40]));
        $issue = MagazineIssue::firstOrFail();
        $this->assertSame(['print' => '40.00'], $issue->prices());
        $controller->update(Request::create('/admin/magazine-issues/1', 'PUT', ['title' => 'Print edition', 'digital_price' => 25, 'print_price' => 40, 'both_price' => 50, 'pdf_url' => 'https://example.com/reader']), $issue);
        $this->assertSame(['digital' => '25.00', 'print' => '40.00', 'both' => '50.00'], $issue->fresh()->prices());
    }

    public function test_magazine_both_checkout_uses_server_price_and_saves_delivery_snapshot(): void
    {
        $this->withoutMiddleware(\App\Http\Middleware\ApiTokenAuth::class);
        $user = $this->user(); $issue = $this->issue();
        $issue->update(['digital_price' => 25, 'print_price' => 40, 'both_price' => 50]);
        $metadata = ['user_id' => $user->id, 'magazine_issue_id' => $issue->id, 'delivery_type' => 'both', 'print_enabled' => '1'];
        foreach ($this->address() as $key => $value) $metadata['delivery_'.$key] = $value;
        $session = ['id' => 'cs_magazine_both', 'mode' => 'payment', 'payment_status' => 'paid', 'amount_total' => 5000, 'metadata' => $metadata];
        \Illuminate\Support\Facades\Http::fake(['api.stripe.com/*' => \Illuminate\Support\Facades\Http::sequence()
            ->push(['id' => 'cs_magazine_both', 'url' => 'https://checkout.stripe.com/example'])->push($session)->push($session)]);
        $this->actingAs($user)->postJson(route('user.magazine.checkout', $issue), ['delivery_type' => 'both', 'price' => 1, 'delivery_address' => $this->address()])
            ->assertOk()->assertJsonPath('delivery_type', 'both')->assertJsonPath('price', '50.00');
        \Illuminate\Support\Facades\Http::assertSent(fn ($r) => $r->method() === 'POST' && $r['line_items'][0]['price_data']['unit_amount'] === 5000 && $r['metadata']['delivery_city'] === 'Kochi');
        $issue->update(['both_price' => 500]);
        $url = '/api/user/magazines/payment/success?session_id=cs_magazine_both';
        $this->getJson($url)->assertOk()->assertJsonPath('can_read', true)->assertJsonPath('delivery_type', 'both');
        $this->getJson($url)->assertOk();
        $this->assertSame(1, MagazinePurchase::count());
        $purchase = MagazinePurchase::firstOrFail();
        $this->assertSame('50.00', $purchase->amount_paid);
        $this->assertSame('Kochi', $purchase->delivery_address['city']);
        $this->assertNull($purchase->print_acknowledged_at);
        (new \App\Http\Controllers\Admin\MagazinePurchaseController)->acknowledge($purchase);
        $this->assertNotNull($purchase->fresh()->print_acknowledged_at);
    }

    public function test_print_magazine_purchase_does_not_expose_reader_and_appears_in_order_history(): void
    {
        $this->withoutMiddleware(\App\Http\Middleware\ApiTokenAuth::class);
        $user = $this->user(); $issue = $this->issue();
        $metadata = ['user_id' => $user->id, 'magazine_issue_id' => $issue->id, 'delivery_type' => 'print', 'print_enabled' => '1'];
        foreach ($this->address() as $key => $value) $metadata['delivery_'.$key] = $value;
        \Illuminate\Support\Facades\Http::fake(['api.stripe.com/*' => \Illuminate\Support\Facades\Http::response([
            'id' => 'cs_print_magazine', 'mode' => 'payment', 'payment_status' => 'paid', 'amount_total' => 4000, 'metadata' => $metadata,
        ])]);
        $this->actingAs($user)->getJson('/api/user/magazines/payment/success?session_id=cs_print_magazine')
            ->assertOk()->assertJsonPath('delivery_type', 'print')->assertJsonPath('can_read', false)->assertJsonPath('reader_url', null);
        $this->getJson('/api/user/magazine-purchases')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.magazine.pdf_url', null)->assertJsonPath('data.0.delivery_address.city', 'Kochi');
        $this->getJson('/api/user/magazines')->assertOk()->assertJsonCount(0, 'data');
        $this->get('/user/dashboard')->assertRedirect(route('user.subscriptions'));
        $this->get(route('user.subscriptions'))->assertOk()->assertSee('My purchased magazines')->assertSee('Print delivery:');
        $this->assertFalse($user->canReadMagazine($issue));
    }

    public function test_user_can_buy_digital_after_print_for_the_same_magazine(): void
    {
        $this->withoutMiddleware(\App\Http\Middleware\ApiTokenAuth::class);
        $user = $this->user(); $issue = $this->issue();
        MagazinePurchase::create(['user_id' => $user->id, 'magazine_issue_id' => $issue->id, 'delivery_type' => 'print', 'amount_paid' => 40, 'transaction_id' => 'cs_earlier_print']);
        $this->assertFalse($user->canReadMagazine($issue));
        \Illuminate\Support\Facades\Http::fake(['api.stripe.com/*' => \Illuminate\Support\Facades\Http::response([
            'id' => 'cs_later_digital', 'mode' => 'payment', 'payment_status' => 'paid', 'amount_total' => 2500,
            'metadata' => ['user_id' => $user->id, 'magazine_issue_id' => $issue->id, 'delivery_type' => 'digital'],
        ])]);
        $this->actingAs($user)->getJson('/api/user/magazines/payment/success?session_id=cs_later_digital')->assertOk()->assertJsonPath('can_read', true);
        $this->assertSame(2, MagazinePurchase::count());
        $this->assertTrue($user->canReadMagazine($issue));
    }

    public function test_magazine_checkout_rejects_unavailable_formats_and_requires_print_address(): void
    {
        $this->withoutMiddleware(\App\Http\Middleware\ApiTokenAuth::class);
        $user = $this->user(); $issue = $this->issue(); $issue->update(['digital_price' => 25, 'print_price' => 40]);
        \Illuminate\Support\Facades\Http::fake();
        $this->actingAs($user)->postJson('/api/user/magazines/'.$issue->id.'/checkout', ['delivery_type' => 'both'])->assertUnprocessable()->assertJsonValidationErrors('delivery_type');
        $this->postJson('/api/user/magazines/'.$issue->id.'/checkout', ['delivery_type' => 'print'])->assertUnprocessable()->assertJsonValidationErrors('delivery_address');
        \Illuminate\Support\Facades\Http::assertNothingSent();
    }

    public function test_magazine_purchase_page_displays_all_format_prices(): void
    {
        $issue = $this->issue(); $issue->update(['digital_price' => 25, 'print_price' => 40, 'both_price' => 50]);
        $this->actingAs($this->user())->get(route('user.subscriptions', ['magazine' => $issue->id]))->assertOk()
            ->assertSee('Digital — USD 25.00')->assertSee('Print — USD 40.00')->assertSee('Digital + Print — USD 50.00');
    }

    public function test_digital_entitlement_does_not_skip_print_magazine_checkout(): void
    {
        $this->withoutMiddleware(\App\Http\Middleware\ApiTokenAuth::class);
        $user = $this->user(); RegistrationTrial::grant($user); $issue = $this->issue(); $issue->update(['print_price' => 40]);
        $this->assertTrue($user->canReadMagazine($issue));
        \Illuminate\Support\Facades\Http::fake(['api.stripe.com/*' => \Illuminate\Support\Facades\Http::response(['id' => 'cs_print_upsell', 'url' => 'https://checkout.stripe.com/example'])]);
        $this->actingAs($user)->postJson(route('user.magazine.checkout', $issue), ['delivery_type' => 'print', 'delivery_address' => $this->address()])
            ->assertOk()->assertJsonPath('requires_purchase', true)->assertJsonPath('delivery_type', 'print');
        \Illuminate\Support\Facades\Http::assertSent(fn ($r) => $r['line_items'][0]['price_data']['unit_amount'] === 4000);
    }

    public function test_article_format_selection_survives_registration_and_keeps_print_purchase_available(): void
    {
        $issue = $this->issue(); $issue->update(['digital_price' => 25, 'print_price' => 40, 'both_price' => 50]);
        $article = Article::create(['title' => 'Choose a format', 'status' => 'published', 'issue_id' => $issue->id]);
        $url = route('user.article.magazine.buy', [$article, 'type' => 'print']);
        $this->get($url)->assertRedirect(route('register'));
        $this->assertSame($url, session('url.intended'));
        $user = $this->user(); RegistrationTrial::grant($user);
        $this->actingAs($user)->get($url)->assertRedirect(route('user.subscriptions', ['magazine' => $issue->id, 'type' => 'print']));
        $this->get(route('user.subscriptions', ['magazine' => $issue->id, 'type' => 'print']))->assertOk()
            ->assertViewHas('purchaseView', 'magazines')->assertViewHas('selectedType', 'print');
    }

    public function test_packages_have_independent_format_selectors_without_main_purchase_tabs(): void
    {
        $this->plan();
        $this->actingAs($this->user())->get(route('user.subscriptions', ['view' => 'packages']))->assertOk()
            ->assertViewHas('purchaseView', 'packages')->assertSee('role="tablist"', false)
            ->assertSee('USD 100.00')->assertSee('USD 150.00')->assertSee('USD 200.00')
            ->assertDontSee('aria-label="Purchase options"', false)
            ->assertSee('id="memberships"', false)->assertDontSee('id="single-magazines"', false);
    }
}
