<?php

namespace Tests\Feature;

use App\Models\MagazineIssue;
use App\Models\MagazinePurchase;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MagazinePurchaseTest extends TestCase
{
    public function test_single_magazine_checkout_requires_a_user_without_an_active_subscription(): void
    {
        $user = $this->user();
        $issue = $this->issue();
        $issue->update(['print_price' => 20]);

        $this->postJson(route('user.magazine.checkout', $issue), ['delivery_type' => 'print'])->assertUnauthorized();

        \App\Models\Subscription::create([
            'user_id' => $user->id, 'status' => 'active', 'payment_status' => 1,
            'start_date' => now()->subDay(), 'end_date' => now()->addDay(), 'delivery_type' => 'digital',
        ]);
        $this->actingAs($user)->postJson(route('user.magazine.checkout', $issue), ['delivery_type' => 'print'])->assertStatus(422);
        $request = \Illuminate\Http\Request::create('/api/user/magazines/'.$issue->id.'/checkout', 'POST');
        $request->setUserResolver(fn () => $user);
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        app(\App\Http\Controllers\Api\UserController::class)->createMagazinePaymentIntent($request, $issue);
    }

    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('categories', function (Blueprint $t) {
            $t->id();
            $t->string('category_name');
            $t->softDeletes();
            $t->timestamps();
        });
        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('email');
            $t->string('password');
            $t->softDeletes();
            $t->timestamps();
        });
        Schema::create('magazine_issues', function (Blueprint $t) {
            $t->id();
            $t->string('title');
            $t->string('pdf_url')->nullable();
            $t->date('issue_date')->nullable();
            $t->dateTime('published_at')->nullable();
            $t->timestamps();
        });
        Schema::create('subscriptions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->unsignedBigInteger('plan_id')->nullable();
            $t->dateTime('start_date')->nullable();
            $t->string('status');
            $t->boolean('payment_status');
            $t->decimal('amount_paid', 10, 2)->nullable();
            $t->dateTime('end_date')->nullable();
            $t->timestamps();
        });
        Schema::create('plans', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('duration_type')->nullable();
            $t->text('description')->nullable();
            $t->text('features')->nullable();
            $t->integer('duration')->nullable();
            $t->integer('duration_days')->nullable();
            $t->decimal('price', 10, 2)->default(0);
            $t->boolean('is_active')->default(true);
            $t->boolean('status')->default(true);
            $t->timestamps();
        });
        Schema::create('articles', function (Blueprint $t) {
            $t->id();
            $t->string('title');
            $t->string('status')->default('published');
            $t->string('access_type')->default('free');
            $t->unsignedBigInteger('issue_id')->nullable();
            $t->timestamps();
        });
        (require database_path('migrations/2026_10_22_000001_add_magazine_purchases.php'))->up();
        (require database_path('migrations/2026_10_27_000001_add_print_delivery_to_plans_and_subscriptions.php'))->up();
        (require database_path('migrations/2026_10_28_000001_add_package_formats_and_seven_day_trial.php'))->up();
        (require database_path('migrations/2026_10_28_000002_add_magazine_format_prices.php'))->up();
        (require database_path('migrations/2026_12_11_000001_add_homepage_fields_to_magazine_issues.php'))->up();
        (require database_path('migrations/2026_12_07_000001_add_cover_image_to_magazine_issues.php'))->up();
        (require database_path('migrations/2026_12_03_000001_create_reading_histories_table.php'))->up();
        config(['services.stripe.secret' => 'sk_test_example', 'services.stripe.magazine_webhook_secret' => 'whsec_example']);
    }

    private function user(): User
    {
        return User::create(['name' => 'Reader', 'email' => 'reader@example.com', 'password' => 'Password123!']);
    }

    private function issue(): MagazineIssue
    {
        return MagazineIssue::create(['title' => 'October', 'issue_date' => now()->startOfMonth(), 'pdf_url' => 'https://example.com/reader', 'price' => 20]);
    }

    private function stripeSession(User $user, MagazineIssue $issue): array
    {
        return ['id' => 'cs_test_example', 'mode' => 'payment', 'payment_status' => 'paid', 'amount_total' => 2000, 'metadata' => ['user_id' => $user->id, 'magazine_issue_id' => $issue->id]];
    }

    public function test_magazine_edits_preserve_article_mapping_managed_by_article_editor(): void
    {
        $article = \App\Models\Article::create(['title' => 'Faith', 'status' => 'published']);
        $controller = new \App\Http\Controllers\Admin\MagazineIssueController;
        $controller->store(\Illuminate\Http\Request::create('/admin/magazine-issues', 'POST', [
            'title' => 'New issue', 'pdf_url' => 'https://example.com/issue', 'price' => 15, 'article_ids' => [$article->id],
        ]));
        $issue = MagazineIssue::firstOrFail();
        $this->assertEquals('https://example.com/issue', $issue->pdf_url);
        $this->assertEquals(15, $issue->price);
        $this->assertNull($article->fresh()->issue_id);
        $article->update(['issue_id' => $issue->id]);
        $controller->update(\Illuminate\Http\Request::create('/admin/magazine-issues/1', 'PUT', ['title' => 'New issue']), $issue);
        $this->assertEquals($issue->id, $article->fresh()->issue_id);
    }

    public function test_magazine_homepage_selection_does_not_reassign_article_issue(): void
    {
        $existingIssue = $this->issue();
        $article = \App\Models\Article::create(['title' => 'Selected article', 'status' => 'published', 'issue_id' => $existingIssue->id]);
        $controller = new \App\Http\Controllers\Admin\MagazineIssueController;
        $controller->store(\Illuminate\Http\Request::create('/admin/magazine-issues', 'POST', [
            'title' => 'Featured issue', 'homepage_section' => 'latest', 'homepage_article_id' => $article->id,
        ]));
        $issue = MagazineIssue::where('title', 'Featured issue')->firstOrFail();
        $this->assertSame('latest', $issue->homepage_section);
        $this->assertSame($article->id, (int) $issue->homepage_article_id);
        $this->assertSame($existingIssue->id, (int) $article->fresh()->issue_id);
    }

    public function test_homepage_magazine_api_matches_website_selection_and_hides_drafts(): void
    {
        $published = \App\Models\Article::create(['title' => 'Published story', 'status' => 'published']);
        $draft = \App\Models\Article::create(['title' => 'Draft story', 'status' => 'draft']);
        $old = MagazineIssue::create(['title' => 'Old latest', 'issue_date' => '2026-01-01', 'homepage_section' => 'latest']);
        $new = MagazineIssue::create(['title' => 'New latest', 'issue_date' => '2026-02-01', 'homepage_section' => 'latest', 'homepage_article_id' => $published->id, 'cover_image' => 'uploads/cover.jpg']);
        $past = MagazineIssue::create(['title' => 'Past issue', 'issue_date' => '2025-01-01', 'homepage_section' => 'past', 'homepage_article_id' => $draft->id]);

        $this->getJson('/api/magazines/homepage')->assertOk()
            ->assertJsonPath('latest.id', $new->id)
            ->assertJsonPath('latest.homepage_article.id', $published->id)
            ->assertJsonPath('latest.cover_image', url('/uploads/cover.jpg'))
            ->assertJsonCount(1, 'past')
            ->assertJsonPath('past.0.id', $past->id)
            ->assertJsonPath('past.0.homepage_article', null);

        $old->update(['issue_date' => '2026-02-01']);
        $this->getJson('/api/magazines/homepage')->assertJsonPath('latest.id', $new->id);
    }

    public function test_checkout_uses_server_price_and_account_metadata(): void
    {
        $user = $this->user();
        $issue = $this->issue();
        Http::fake(['api.stripe.com/*' => Http::response(['url' => 'https://checkout.stripe.com/test'])]);
        $this->actingAs($user)->post(route('user.magazine.checkout', $issue), ['price' => 1])->assertRedirect('https://checkout.stripe.com/test');
        Http::assertSent(fn ($request) => $request['line_items'][0]['price_data']['unit_amount'] === 2000 && $request['metadata']['user_id'] === $user->id);
        $this->assertEquals(0, MagazinePurchase::count());
    }

    public function test_guests_are_sent_to_login_with_issue_saved(): void
    {
        $issue = $this->issue();
        $this->get(route('user.magazine.buy', $issue))->assertRedirect(route('login'));
        $this->assertEquals(route('user.magazine.buy', $issue), session('url.intended'));
    }

    public function test_unowned_issue_cannot_open_external_reader(): void
    {
        $this->actingAs($this->user())->get(route('user.magazine.reader', $issue = $this->issue()))->assertRedirect(route('user.magazine.buy', $issue));
    }

    public function test_subscription_skips_checkout(): void
    {
        $user = $this->user();
        $issue = $this->issue();
        \Illuminate\Support\Facades\DB::table('subscriptions')->insert(['user_id' => $user->id, 'status' => 'active', 'payment_status' => 1, 'start_date' => now()->startOfMonth(), 'end_date' => now()->addMonthNoOverflow()]);
        Http::fake();
        $this->actingAs($user)->post(route('user.magazine.checkout', $issue))->assertRedirect(route('user.magazine.reader', $issue));
        $this->get(route('user.magazine.reader', $issue))->assertOk()->assertViewIs('user.magazine-embed')->assertSee('src="https://example.com/reader"', false);
        Http::assertNothingSent();
    }

    public function test_purchased_magazine_embeds_publuu_inside_the_site(): void
    {
        $user = $this->user();
        $issue = $this->issue();
        $issue->update(['pdf_url' => 'https://publuu.com/flip-book/1047251/2431742/page/1#embed']);
        MagazinePurchase::create([
            'user_id' => $user->id, 'magazine_issue_id' => $issue->id,
            'delivery_type' => 'digital', 'amount_paid' => 20, 'transaction_id' => 'cs_embed_test',
        ]);

        $this->actingAs($user)->get(route('user.magazine.reader', $issue))
            ->assertOk()->assertViewIs('user.magazine-embed')
            ->assertSee('src="'.$issue->pdf_url.'"', false)
            ->assertSee('allowfullscreen', false);
    }

    public function test_verified_payment_grants_access_once_and_rejects_other_accounts(): void
    {
        $user = $this->user();
        $issue = $this->issue();
        $session = $this->stripeSession($user, $issue);
        Http::fake(['api.stripe.com/*' => Http::response($session)]);
        $url = route('user.magazine.success', ['session_id' => 'cs_test_example']);
        $this->actingAs($user)->get($url)->assertRedirect(route('user.dashboard'));
        $this->get($url)->assertRedirect(route('user.dashboard'));
        $this->assertEquals(1, MagazinePurchase::count());
        $this->get(route('user.magazine.reader', $issue))->assertOk()->assertViewIs('user.magazine-embed')->assertSee('src="https://example.com/reader"', false);
        $other = User::create(['name' => 'Other', 'email' => 'other@example.com', 'password' => 'Password123!']);
        $this->actingAs($other)->get($url)->assertForbidden();
    }

    public function test_unpaid_session_does_not_grant_access(): void
    {
        $user = $this->user();
        $session = $this->stripeSession($user, $this->issue());
        $session['payment_status'] = 'unpaid';
        Http::fake(['api.stripe.com/*' => Http::response($session)]);
        $this->actingAs($user)->get(route('user.magazine.success', ['session_id' => 'cs_test_example']))->assertStatus(422);
        $this->assertEquals(0, MagazinePurchase::count());
    }

    public function test_signed_webhook_grants_access_without_return_visit(): void
    {
        $body = json_encode(['type' => 'checkout.session.completed', 'data' => ['object' => $this->stripeSession($this->user(), $this->issue())]]);
        $timestamp = time();
        $signature = hash_hmac('sha256', $timestamp.'.'.$body, 'whsec_example');
        for ($i = 0; $i < 2; $i++) {
            $this->call('POST', '/stripe/magazines/webhook', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => "t=$timestamp,v1=$signature"], $body)->assertOk();
        }
        $this->assertEquals(1, MagazinePurchase::count());
        $this->postJson('/stripe/magazines/webhook', [])->assertStatus(400);
    }

    public function test_subscription_access_follows_actual_start_end_dates_and_expiry(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-10-26 12:00:00'));
        $user = $this->user();
        $subscription = \App\Models\Subscription::create([
            'user_id' => $user->id, 'start_date' => now(), 'end_date' => now()->addMonthNoOverflow(),
            'status' => 'active', 'payment_status' => 1,
        ]);
        $october = $this->issue();
        $october->update(['issue_date' => '2026-10-26']);
        $september = $this->issue();
        $september->update(['issue_date' => '2026-09-01']);
        $november = $this->issue();
        $november->update(['issue_date' => '2026-11-01']);
        $this->assertTrue($user->canReadMagazine($october));
        $this->assertTrue($user->canReadMagazine($september));
        $this->assertTrue($user->canReadMagazine($november));
        $this->travelTo(\Carbon\Carbon::parse('2026-11-10'));
        $this->assertTrue($user->canReadMagazine($october));
        $this->assertTrue($user->canReadMagazine($november));
        $subscription->update(['end_date' => now()->subDay()]);
        $this->assertFalse($user->canReadMagazine($october));
    }

    public function test_one_and_three_month_plans_unlock_archive_until_exact_expiry(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-01-31 12:00:00'));
        $user = $this->user();
        $issue = $this->issue();
        $issue->update(['issue_date' => '2020-01-01']);
        foreach ([1 => '2026-02-28 12:00:00', 3 => '2026-04-30 12:00:00'] as $months => $expiry) {
            $this->travelTo(\Carbon\Carbon::parse('2026-01-31 12:00:00'));
            $plan = new \App\Models\Plan(['duration' => $months, 'duration_type' => 'months']);
            $subscription = \App\Models\Subscription::create([
                'user_id' => $user->id, 'start_date' => now(), 'end_date' => $plan->endsAt(now()),
                'status' => 'active', 'payment_status' => 1, 'delivery_type' => 'digital',
            ]);
            $this->assertSame($expiry, $subscription->end_date->format('Y-m-d H:i:s'));
            $this->assertTrue($user->canReadMagazine($issue));
            $this->travelTo($subscription->end_date->copy()->addSecond());
            $this->assertFalse($user->canReadMagazine($issue));
            $subscription->delete();
        }
    }

    public function test_longer_subscription_ignores_issue_dates_and_purchase_survives_expiry(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-10-26'));
        $user = $this->user();
        $subscription = \App\Models\Subscription::create([
            'user_id' => $user->id, 'start_date' => '2026-09-01', 'end_date' => '2026-11-30 23:59:59',
            'status' => 'active', 'payment_status' => 1,
        ]);
        $issue = $this->issue();
        foreach (['2026-09-01' => true, '2026-11-30' => true, '2026-08-31' => true, '2026-12-01' => true] as $date => $expected) {
            $issue->update(['issue_date' => $date]);
            $this->assertSame($expected, $user->canReadMagazine($issue), $date);
        }
        MagazinePurchase::create(['user_id' => $user->id, 'magazine_issue_id' => $issue->id, 'amount_paid' => 20, 'transaction_id' => 'cs_owned']);
        $subscription->update(['status' => 'expired']);
        $this->assertTrue($user->canReadMagazine($issue));
        $this->assertSame([$issue->id], MagazineIssue::accessibleTo($user)->pluck('id')->all());
    }

    public function test_embedded_checkout_returns_secret_and_uses_server_price(): void
    {
        $user = $this->user();
        $issue = $this->issue();
        $issue->update(['print_price' => 20]);
        Http::fake(['api.stripe.com/*' => Http::response(['id' => 'cs_embedded', 'client_secret' => 'secret_test'])]);
        $this->actingAs($user)->postJson(route('user.magazine.checkout', $issue), ['embedded' => true, 'price' => 1])
            ->assertOk()->assertJsonPath('client_secret', 'secret_test');
        Http::assertSent(fn ($request) => $request->hasHeader('Stripe-Version', '2024-06-20') && $request['ui_mode'] === 'embedded'
            && $request['line_items'][0]['price_data']['unit_amount'] === 2000
            && isset($request['return_url']) && !isset($request['success_url']));
    }

    public function test_api_access_and_reader_reject_unowned_issue_even_without_paid_articles(): void
    {
        $this->withoutMiddleware(\App\Http\Middleware\ApiTokenAuth::class);
        $user = $this->user();
        $issue = $this->issue();
        $this->actingAs($user)->getJson('/api/user/magazines/'.$issue->id.'/access')
            ->assertOk()->assertJsonPath('requires_purchase', true)->assertJsonPath('reader_url', null);
        $this->getJson('/api/user/magazines/'.$issue->id.'/reader')->assertForbidden();
        $this->getJson('/api/user/magazines')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_purchase_api_includes_subscription_magazines_only_while_access_is_active(): void
    {
        $this->withoutMiddleware(\App\Http\Middleware\ApiTokenAuth::class);
        $user = $this->user();
        $issue = $this->issue();
        $subscription = \App\Models\Subscription::create([
            'user_id' => $user->id, 'start_date' => now()->subDay(), 'end_date' => now()->addDay(),
            'status' => 'active', 'payment_status' => 1, 'delivery_type' => 'digital',
        ]);

        $this->actingAs($user)->getJson('/api/user/magazine-purchases')
            ->assertOk()->assertJsonCount(0, 'data')
            ->assertJsonPath('has_active_digital_subscription', true)
            ->assertJsonPath('magazines.0.id', $issue->id)
            ->assertJsonPath('magazines.0.can_read', true);

        $subscription->update(['end_date' => now()->subSecond()]);
        $this->getJson('/api/user/magazine-purchases')
            ->assertOk()->assertJsonPath('has_active_digital_subscription', false)
            ->assertJsonCount(0, 'magazines');

        $subscription->update(['end_date' => now()->addDay(), 'delivery_type' => 'print']);
        $this->getJson('/api/user/magazine-purchases')
            ->assertOk()->assertJsonPath('has_active_digital_subscription', false)
            ->assertJsonCount(0, 'magazines');
    }

    public function test_signup_does_not_grant_a_trial_or_unlock_paid_magazines(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-10-26'));
        $controller = new \App\Http\Controllers\Auth\RegisterController;
        $method = new \ReflectionMethod($controller, 'create');
        $user = $method->invoke($controller, ['name' => 'New Reader', 'email' => 'new@example.com', 'password' => 'Password123!']);
        $this->assertSame(0, $user->subscriptions()->count());
        $current = $this->issue();
        $current->update(['issue_date' => '2026-10-26']);
        $old = $this->issue();
        $old->update(['issue_date' => '2026-09-01']);
        $this->assertFalse($user->canReadMagazine($current));
        $this->assertFalse($user->canReadMagazine($old));
    }

    public function test_public_magazine_catalogue_hides_reader_links(): void
    {
        $this->issue();
        $this->getJson('/api/magazines')->assertOk()
            ->assertJsonPath('data.0.pdf_url', null)->assertJsonPath('data.0.can_read', false);
    }

    public function test_magazine_catalogue_counts_articles_without_a_query_per_issue(): void
    {
        for ($i = 0; $i < 12; $i++) {
            $issue = $this->issue();
            \App\Models\Article::create(['title' => 'Issue article', 'issue_id' => $issue->id]);
        }
        \Illuminate\Support\Facades\DB::enableQueryLog();
        $this->getJson('/api/magazines')->assertOk()->assertJsonCount(12, 'data')->assertJsonPath('data.0.total_articles', 1);
        $queries = \Illuminate\Support\Facades\DB::getQueryLog();
        \Illuminate\Support\Facades\DB::disableQueryLog();
        $articleQueries = collect($queries)->filter(fn ($query) => str_contains($query['query'], 'from "articles"'));
        $this->assertLessThanOrEqual(1, $articleQueries->count());
    }

    public function test_article_buy_preserves_article_through_login_and_returns_to_article_for_payment(): void
    {
        $issue = $this->issue();
        $article = \App\Models\Article::create(['title' => 'Sample preview', 'status' => 'published', 'issue_id' => $issue->id]);
        $buyUrl = route('user.article.magazine.buy', $article);
        $this->get($buyUrl)->assertRedirect(route('register'));
        $this->assertEquals($buyUrl, session('url.intended'));
        $this->actingAs($this->user())->get($buyUrl)->assertRedirect(route('user.subscriptions', ['magazine' => $issue->id]));
    }

    public function test_article_buy_uses_its_linked_issue_and_redirects_entitled_user_to_reader(): void
    {
        $user = $this->user();
        $owned = $this->issue();
        $other = $this->issue();
        MagazinePurchase::create(['user_id' => $user->id, 'magazine_issue_id' => $owned->id, 'amount_paid' => 20, 'transaction_id' => 'cs_article']);
        $article = \App\Models\Article::create(['title' => 'Owned preview', 'status' => 'published', 'issue_id' => $owned->id]);
        $this->actingAs($user)->get(route('user.article.magazine.buy', $article))->assertRedirect(route('user.dashboard'));
        $article->update(['issue_id' => $other->id]);
        $this->get(route('user.article.magazine.buy', $article))->assertRedirect(route('user.subscriptions', ['magazine' => $other->id]));
    }

    public function test_linked_paid_article_keeps_preview_available_before_login_without_unlocking_body(): void
    {
        $issue = $this->issue();
        $article = \App\Models\Article::create(['title' => 'Paid preview', 'status' => 'published', 'access_type' => 'paid', 'issue_id' => $issue->id]);
        $view = (new \App\Http\Controllers\FrontendController)->article($article);
        $this->assertSame('frontend.article', $view->name());
        $this->assertFalse($view->getData()['canReadArticle']);
        $this->assertEquals($issue->id, $view->getData()['article']->issue->id);
    }

    public function test_public_article_magazine_api_returns_link_and_dates_without_reader_url(): void
    {
        $issue = $this->issue();
        $article = \App\Models\Article::create(['title' => 'Linked preview', 'status' => 'published', 'issue_id' => $issue->id]);
        $response = $this->getJson('/api/articles/'.$article->id.'/magazine')
            ->assertOk()->assertJsonPath('article_id', $article->id)->assertJsonPath('is_linked', true)
            ->assertJsonPath('magazine.id', $issue->id)
            ->assertJsonPath('magazine.issue_date', $issue->issue_date->toDateString())
            ->assertJsonPath('magazine.single_purchase_available', true);
        $response->assertJsonMissingPath('magazine.pdf_url')->assertJsonMissingPath('magazine.reader_url');
        $this->getJson(route('api.articles.magazine', $article))->assertOk();
    }

    public function test_article_magazine_api_handles_unlinked_and_unpublished_articles(): void
    {
        $article = \App\Models\Article::create(['title' => 'Unlinked preview', 'status' => 'published']);
        $this->getJson('/api/articles/'.$article->id.'/magazine')->assertOk()
            ->assertJsonPath('is_linked', false)->assertJsonPath('magazine', null);
        $article->update(['status' => 'draft']);
        $this->getJson('/api/articles/'.$article->id.'/magazine')->assertNotFound();
        $this->getJson('/api/articles/999999/magazine')->assertNotFound();
    }

    public function test_access_api_explains_subscription_coverage_expiry_and_permanent_purchase(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-10-26 12:00:00'));
        $this->withoutMiddleware(\App\Http\Middleware\ApiTokenAuth::class);
        $user = $this->user();
        $issue = $this->issue();
        $url = '/api/user/magazines/'.$issue->id.'/access';
        $issue->update(['issue_date' => '2026-10-26']);
        $this->actingAs($user)->getJson($url)->assertOk()
            ->assertJsonPath('already_purchased', false)->assertJsonPath('subscription', null)
            ->assertJsonPath('has_active_subscription', false)->assertJsonPath('requires_purchase', true);
        $subscription = \App\Models\Subscription::create([
            'user_id' => $user->id, 'start_date' => now(), 'end_date' => now()->addMonthNoOverflow(),
            'status' => 'active', 'payment_status' => 1,
        ]);
        $this->getJson($url)->assertOk()->assertJsonPath('already_purchased', false)
            ->assertJsonPath('access_source', 'subscription')->assertJsonPath('can_read', true)
            ->assertJsonPath('subscription.coverage_start', '2026-10-26')
            ->assertJsonPath('subscription.coverage_end', '2026-11-26')
            ->assertJsonPath('subscription.magazine_in_period', true)
            ->assertJsonPath('subscription.expires_at', $subscription->end_date->toIso8601String());
        $issue->update(['issue_date' => '2026-09-01']);
        $this->getJson($url)->assertOk()->assertJsonPath('can_read', true)
            ->assertJsonPath('has_active_subscription', true)->assertJsonPath('subscription.magazine_in_period', false)
            ->assertJsonPath('requires_purchase', false)->assertJsonPath('reader_url', $issue->pdf_url)
            ->assertJsonPath('subscription.grants_access', true)
            ->assertJsonPath('subscription.access_scope', 'all_magazines_during_subscription');
        $subscription->update(['end_date' => now()->subDay()]);
        $this->getJson($url)->assertJsonPath('has_active_subscription', false)->assertJsonPath('can_read', false);
        MagazinePurchase::create(['user_id' => $user->id, 'magazine_issue_id' => $issue->id, 'amount_paid' => 20, 'transaction_id' => 'cs_access']);
        $this->getJson($url)->assertOk()->assertJsonPath('already_purchased', true)
            ->assertJsonPath('access_source', 'single_purchase')->assertJsonPath('requires_purchase', false)
            ->assertJsonPath('can_read', true)->assertJsonPath('reader_url', $issue->pdf_url);
    }

    public function test_web_checkout_returns_payment_session_and_confirmation_returns_reader(): void
    {
        $this->withoutMiddleware(\App\Http\Middleware\ApiTokenAuth::class);
        $user = $this->user();
        $issue = $this->issue();
        Http::fake(['api.stripe.com/*' => Http::sequence()->push([
            'id' => 'cs_test_example', 'url' => 'https://checkout.stripe.com/test',
        ])->push($this->stripeSession($user, $issue))]);
        $this->actingAs($user)->postJson(route('user.magazine.checkout', $issue))
            ->assertOk()->assertJsonPath('session_id', 'cs_test_example')
            ->assertJsonPath('requires_purchase', true)->assertJsonPath('client_secret', null)
            ->assertJsonPath('checkout_url', 'https://checkout.stripe.com/test');
        $this->getJson('/api/user/magazines/payment/success?session_id=cs_test_example')
            ->assertOk()->assertJsonPath('already_purchased', true)->assertJsonPath('requires_purchase', false)
            ->assertJsonPath('magazine_id', $issue->id)->assertJsonPath('reader_url', $issue->pdf_url);
        Http::fake();
        $this->postJson(route('user.magazine.checkout', $issue))->assertOk()->assertJsonPath('can_read', true);
        Http::assertNothingSent();
    }
}
