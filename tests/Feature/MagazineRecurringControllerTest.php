<?php

namespace Tests\Feature;

use App\Http\Middleware\ApiTokenAuth;
use App\Models\Plan;
use App\Models\User;
use App\Services\MagazineRecurringService;
use App\Services\TrialBillingService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MagazineRecurringControllerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('plans', function (Blueprint $table) {
            $table->id(); $table->string('name'); $table->boolean('status');
            $table->boolean('is_trial')->default(false); $table->integer('duration');
            $table->string('duration_type'); $table->decimal('digital_price', 10, 2)->nullable();
            $table->decimal('both_price', 10, 2)->nullable(); $table->decimal('support_amount', 10, 2)->default(0);
        });
        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id(); $table->unsignedBigInteger('user_id'); $table->unsignedBigInteger('plan_id');
            $table->string('delivery_type'); $table->string('status'); $table->boolean('payment_status');
            $table->dateTime('start_date'); $table->dateTime('end_date')->nullable();
        });
        Schema::create('recurring_enrollments', function (Blueprint $table) {
            $table->id(); $table->unsignedBigInteger('user_id'); $table->unsignedBigInteger('plan_id')->nullable();
            $table->string('kind'); $table->string('delivery_type')->nullable(); $table->string('status')->nullable();
            $table->string('stripe_subscription_id')->nullable(); $table->boolean('cancel_requested')->default(false);
            $table->dateTime('trial_ends_at')->nullable(); $table->dateTime('period_ends_at')->nullable();
        });
        DB::table('plans')->insert(['id' => 1, 'name' => 'Monthly', 'status' => 1, 'duration' => 1,
            'duration_type' => 'months', 'digital_price' => 4.99, 'both_price' => 24.17]);
        $this->actingAs((new User)->forceFill(['id' => 7, 'name' => 'Reader']));
    }

    public function test_checkout_requires_consent_on_web_and_api(): void
    {
        $this->mock(MagazineRecurringService::class)->shouldNotReceive('checkout');
        $this->from('/user/subscriptions')->post('/user/subscribe/1', ['delivery_type' => 'digital'])
            ->assertSessionHasErrors('accept_recurring_billing');
        $this->withoutMiddleware(ApiTokenAuth::class)->postJson('/api/user/subscribe/1', ['delivery_type' => 'digital'])
            ->assertUnprocessable()->assertJsonValidationErrors('accept_recurring_billing');
    }

    public function test_print_checkout_requires_a_delivery_address(): void
    {
        $this->mock(MagazineRecurringService::class)->shouldNotReceive('checkout');
        $this->withoutMiddleware(ApiTokenAuth::class)->postJson('/api/user/subscribe/1', [
            'delivery_type' => 'both', 'accept_recurring_billing' => 1,
        ])->assertUnprocessable()->assertJsonValidationErrors('delivery_address');
    }

    public function test_api_checkout_returns_hosted_session_for_consented_plan(): void
    {
        $this->mock(MagazineRecurringService::class)->shouldReceive('checkout')->once()
            ->withArgs(fn (User $user, Plan $plan, array $address) => $user->id === 7 && $plan->selected_delivery_type === 'digital' && $address === [])
            ->andReturn(['id' => 'cs_test_123', 'url' => 'https://checkout.stripe.com/test']);
        $this->withoutMiddleware(ApiTokenAuth::class)->postJson('/api/user/subscribe/1', [
            'delivery_type' => 'digital', 'accept_recurring_billing' => 1,
        ])->assertOk()->assertJsonPath('session_id', 'cs_test_123')->assertJsonPath('trial_days', 7);
    }

    public function test_another_users_enrollment_cannot_be_canceled(): void
    {
        DB::table('recurring_enrollments')->insert(['id' => 12, 'user_id' => 8, 'kind' => 'magazine']);
        $this->mock(MagazineRecurringService::class)->shouldNotReceive('cancel');
        $this->withoutMiddleware(ApiTokenAuth::class)->postJson('/api/user/subscription/recurring/12/cancel')->assertForbidden();
    }

    public function test_signed_magazine_checkout_event_is_verified_and_dispatched(): void
    {
        config(['services.stripe.subscription_webhook_secret' => 'whsec_test']);
        $payload = json_encode(['type' => 'checkout.session.completed', 'data' => ['object' => [
            'id' => 'cs_test_123', 'metadata' => ['magazine_enrollment_id' => '10'],
        ]]]);
        $session = ['id' => 'cs_test_123', 'status' => 'complete'];
        $this->mock(TrialBillingService::class)->shouldReceive('stripe')->once()
            ->with('GET', 'checkout/sessions/cs_test_123')->andReturn($session);
        $this->mock(MagazineRecurringService::class)->shouldReceive('confirm')->once()->with($session)
            ->andReturn((new \App\Models\RecurringEnrollment)->forceFill(['id' => 10]));
        $timestamp = time();
        $signature = hash_hmac('sha256', $timestamp.'.'.$payload, 'whsec_test');
        $this->call('POST', '/stripe/subscriptions/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => 't='.$timestamp.',v1='.$signature,
        ], $payload)->assertOk()->assertJsonPath('received', true);
    }

    public function test_webhook_rejects_invalid_signature(): void
    {
        config(['services.stripe.subscription_webhook_secret' => 'whsec_test']);
        $this->mock(MagazineRecurringService::class)->shouldNotReceive('confirm');
        $this->call('POST', '/stripe/subscriptions/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => 't='.time().',v1=invalid',
        ], '{}')->assertStatus(400);
    }

    public function test_api_status_includes_active_recurring_trial(): void
    {
        DB::table('recurring_enrollments')->insert([
            'id' => 21, 'user_id' => 7, 'plan_id' => 1, 'kind' => 'magazine', 'delivery_type' => 'digital',
            'status' => 'trialing', 'stripe_subscription_id' => 'sub_123', 'cancel_requested' => false,
            'trial_ends_at' => now()->addDays(7), 'period_ends_at' => now()->addDays(7),
        ]);
        $this->withoutMiddleware(ApiTokenAuth::class)->getJson('/api/user/subscription/status')
            ->assertOk()->assertJsonPath('has_active_subscription', true)
            ->assertJsonPath('recurring_subscription.id', 21)->assertJsonPath('plan.name', 'Monthly')
            ->assertJsonPath('can_read_paid_articles', true);
    }

    public function test_api_status_supports_a_database_without_recurring_table(): void
    {
        Schema::drop('recurring_enrollments');
        $this->withoutMiddleware(ApiTokenAuth::class)->getJson('/api/user/subscription/status')
            ->assertOk()->assertJsonPath('has_active_subscription', false)->assertJsonPath('recurring_subscription', null);
    }
}
