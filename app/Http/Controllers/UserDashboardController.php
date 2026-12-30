<?php

namespace App\Http\Controllers;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use App\Models\Article;
use App\Models\ArticlePurchase;
use App\Models\MagazineIssue;
use App\Models\Plan;
use App\Models\Subscription;
use App\Support\PrintDelivery;
use App\Support\PackageSelection;
use Carbon\Carbon;
use Illuminate\Http\Request;

class UserDashboardController extends Controller
{
    public function index(Request $request)
    {
        $request->session()->reflash();
        return redirect()->route('user.subscriptions');
    }

    public function subscriptions(Request $request)
    {
        $readingHistory = $request->user() ? app(\App\Services\ReadingHistoryService::class)->forUser($request->user()) : null;
        $purchasedMagazines = $request->user()
            ? MagazineIssue::whereHas('purchases', fn ($query) => $query->where('user_id', $request->user()->id))
                ->with(['purchases' => fn ($query) => $query->where('user_id', $request->user()->id)])
                ->latest('issue_date')->get()
            : collect();
        $subscription = $request->user()?->activeSubscription()->with('plan')->first();
        $foundersEnrollment = $request->user() && \Illuminate\Support\Facades\Schema::hasTable('recurring_enrollments')
            ? \App\Models\RecurringEnrollment::where('user_id', $request->user()->id)->where('kind', 'founders')
                ->blockingNewCheckout()
                ->latest()->first()
            : null;
        $foundersSetting = \Illuminate\Support\Facades\Schema::hasTable('founders_circle_settings') ? \App\Models\FoundersCircleSetting::find(1) : null;
        $magazineEnrollment = $request->user() && \Illuminate\Support\Facades\Schema::hasTable('recurring_enrollments')
            ? \App\Models\RecurringEnrollment::with('plan')->where('user_id', $request->user()->id)->where('kind', 'magazine')
                ->blockingNewCheckout()
                ->orderByRaw('CASE WHEN starts_at IS NOT NULL AND starts_at > ? THEN 1 ELSE 0 END', [now()])
                ->latest()->first()
            : null;
        // A future prepaid enrollment must not replace the plan providing access today.
        $activeMagazine = $request->user() && $magazineEnrollment && $request->user()->activeMagazineEnrollments()->whereKey($magazineEnrollment->id)->exists();
        $activeFounders = $request->user() && $foundersEnrollment && $request->user()->activeFoundersEnrollments()->whereKey($foundersEnrollment->id)->exists();
        $changeSource = $activeMagazine ? $magazineEnrollment : ($activeFounders ? $foundersEnrollment : ($magazineEnrollment ?: $foundersEnrollment));
        $scheduledFoundersChange = $changeSource && \Illuminate\Support\Facades\Schema::hasTable('scheduled_membership_changes')
            ? \App\Models\ScheduledMembershipChange::with('target')->where('source_enrollment_id', $changeSource->id)
                ->whereIn('status', ['pending', 'scheduled', 'canceling'])->latest()->first()
            : null;
        $prepaidFoundersChange = $changeSource && \Illuminate\Support\Facades\Schema::hasTable('prepaid_founders_changes')
            ? \App\Models\PrepaidFoundersChange::where('source_enrollment_id', $changeSource->id)
                ->whereIn('status', ['pending', 'paid', 'scheduled'])->latest()->first()
            : null;
        $prepaidFoundersTarget = $prepaidFoundersChange?->target_enrollment_id
            ? \App\Models\RecurringEnrollment::find($prepaidFoundersChange->target_enrollment_id) : null;
        $prepaidMagazineChange = $changeSource && \Illuminate\Support\Facades\Schema::hasTable('prepaid_magazine_changes')
            ? \App\Models\PrepaidMagazineChange::where('source_enrollment_id', $changeSource->id)
                ->whereIn('status', ['pending', 'paid', 'scheduled'])->latest()->first()
            : null;
        $prepaidMagazineTarget = $prepaidMagazineChange?->target_enrollment_id
            ? \App\Models\RecurringEnrollment::find($prepaidMagazineChange->target_enrollment_id) : null;
        $annualMagazineUpgrade = $changeSource && \Illuminate\Support\Facades\Schema::hasTable('annual_magazine_upgrades')
            ? \App\Models\AnnualMagazineUpgrade::where('enrollment_id', $changeSource->id)
                ->whereIn('status', ['pending', 'paid'])->latest()->first() : null;
        $paidTrialUpgrade = $request->user() && \Illuminate\Support\Facades\Schema::hasTable('paid_trial_upgrades')
            ? \App\Models\PaidTrialUpgrade::where('user_id', $request->user()->id)
                ->whereIn('status', ['guarding', 'pending', 'paid'])->latest()->first() : null;
        $canPrepayAnnualMagazine = $magazineEnrollment && !$foundersEnrollment && !$subscription
            && !$scheduledFoundersChange && !$prepaidFoundersChange && !$prepaidMagazineChange
            && \Illuminate\Support\Facades\Schema::hasTable('prepaid_magazine_changes')
            && $magazineEnrollment->interval === 'month' && $magazineEnrollment->delivery_type === 'both'
            && strtolower($magazineEnrollment->currency) === 'usd'
            && in_array($magazineEnrollment->status, ['active', 'past_due', 'canceled'], true)
            && $magazineEnrollment->stripe_subscription_id && $magazineEnrollment->period_ends_at?->gt(now()->addMinutes(35))
            && \App\Models\RecurringPayment::where('recurring_enrollment_id', $magazineEnrollment->id)->where('amount_minor', '>', 0)->exists();
        $canScheduleFoundersChange = $magazineEnrollment && !$foundersEnrollment && !$subscription && !$scheduledFoundersChange && !$prepaidFoundersChange && !$prepaidMagazineChange && $foundersSetting?->is_active
            && \Illuminate\Support\Facades\Schema::hasTable('scheduled_membership_changes')
            && $magazineEnrollment->interval === 'month'
            && strtolower($magazineEnrollment->currency) === 'usd'
            && in_array($magazineEnrollment->status, ['active', 'past_due', 'canceled'], true)
            && $magazineEnrollment->stripe_subscription_id && $magazineEnrollment->period_ends_at?->isFuture()
            && \App\Models\RecurringPayment::where('recurring_enrollment_id', $magazineEnrollment->id)->exists();
        $savedCards = [];
        $savedCardsUnavailable = $request->user() && !config('services.stripe.secret');
        $trialEligible = !$request->user() || !\Illuminate\Support\Facades\Schema::hasTable('recurring_enrollments')
            || !app(\App\Services\ReturningSubscriberCheckout::class)->hasUsedTrial($request->user());
        $plans = Plan::where('status', 1)->latest()->get();
        $plans = $plans->filter(fn ($plan) => $plan->offering_key !== null);
        $annualMagazineUpgradePlan = $canPrepayAnnualMagazine ? $plans->first(fn ($plan) =>
            $plan->offering_key === $magazineEnrollment->plan?->offering_key
            && (int) $plan->duration === 1 && $plan->duration_type === 'years'
            && isset($plan->prices()['both'])) : null;
        $canPrepayAnnualMagazine = $canPrepayAnnualMagazine && $annualMagazineUpgradePlan !== null;
        $annualPrintUpgradePlans = collect();
        if ($magazineEnrollment && !$foundersEnrollment && !$subscription && !$scheduledFoundersChange && !$prepaidFoundersChange && !$prepaidMagazineChange
            && \Illuminate\Support\Facades\Schema::hasTable('annual_magazine_upgrades')
            && $magazineEnrollment->interval === 'year' && $magazineEnrollment->delivery_type === 'digital'
            && $magazineEnrollment->status === 'active' && !$magazineEnrollment->cancel_requested
            && strtolower($magazineEnrollment->currency) === 'usd' && $magazineEnrollment->stripe_subscription_id
            && $magazineEnrollment->starts_at && $magazineEnrollment->period_ends_at?->isFuture()
            && (!$annualMagazineUpgrade || $annualMagazineUpgrade->status === 'pending') && !$paidTrialUpgrade
            && \App\Models\RecurringPayment::where('recurring_enrollment_id', $magazineEnrollment->id)->where('amount_minor', '>', 0)->exists()) {
            $annualPrintUpgradePlans = $plans->filter(fn ($plan) => !$plan->isTrial() && (int) $plan->duration === 1
                && $plan->duration_type === 'years' && isset($plan->prices()['both'])
                && (int) round((float) $plan->prices()['both'] * 100) > $magazineEnrollment->amount_minor);
        }
        $trialEnrollment = $request->user() ? \App\Models\TrialEnrollment::where('user_id', $request->user()->id)->first() : null;
        $trialAnnualPaid = $trialEnrollment && Subscription::where('user_id', $request->user()->id)
            ->where('transaction_id', 'like', 'trialinvoice_'.$trialEnrollment->id.'_%')
            ->where('payment_status', 1)->exists();
        $upgradeOptions = collect(app(SubscriptionUpgradeController::class)->available($request, app(\App\Services\SubscriptionUpgradeService::class)))->groupBy('plan_id');
        $request->validate(['magazine' => 'nullable|integer|exists:magazine_issues,id', 'type' => 'nullable|in:digital,print,both', 'view' => 'nullable|in:packages,magazines']);
        $request->session()->forget(['selected_magazine_id', 'selected_magazine_type']);
        $selectedMagazine = $request->filled('magazine') ? MagazineIssue::find($request->query('magazine')) : null;
        $magazines = MagazineIssue::where('print_price', '>', 0)->latest('issue_date')->paginate(9);
        $selectedType = $request->query('type', 'digital');
        $purchaseView = $request->query('view') ?: ($selectedMagazine ? 'magazines' : 'packages');
        $packageStartsByType = [];
        foreach (['digital', 'print', 'both'] as $type) {
            $last = $request->user()?->subscriptions()->nonTrial()->where('status', 'active')->where('payment_status', 1)
                ->where('delivery_type', $type)->where('end_date', '>=', now())->latest('end_date')->first();
            $packageStartsByType[$type] = $last?->end_date?->copy() ?? now();
        }
        $selectedMagazineCanRead = $selectedMagazine && $request->user()?->canReadMagazine($selectedMagazine);

        return view('user.subscriptions', compact('subscription', 'plans', 'selectedMagazine', 'magazines', 'selectedType', 'selectedMagazineCanRead', 'purchaseView', 'packageStartsByType', 'trialEnrollment', 'trialAnnualPaid', 'upgradeOptions', 'purchasedMagazines', 'readingHistory', 'foundersEnrollment', 'magazineEnrollment', 'changeSource', 'foundersSetting', 'savedCards', 'savedCardsUnavailable', 'trialEligible', 'scheduledFoundersChange', 'prepaidFoundersChange', 'prepaidFoundersTarget', 'canScheduleFoundersChange', 'prepaidMagazineChange', 'prepaidMagazineTarget', 'canPrepayAnnualMagazine', 'annualMagazineUpgradePlan', 'annualPrintUpgradePlans', 'annualMagazineUpgrade', 'paidTrialUpgrade'));
    }

    public function subscribe(Request $request, Plan $plan)
    {
        if ($plan->isTrial()) return app(TrialBillingController::class)->start($request, $plan, app(\App\Services\TrialBillingService::class));
        if ((int) ($plan->status ?? 1) !== 1) {
            return back()->with('error', 'This plan is not active.');
        }

        $plan = PackageSelection::forRequest($request, $plan);
        $address = PrintDelivery::validate($request, $plan);

        if ((float) $plan->price + (float) $plan->selected_support_amount <= 0) {
            app(\App\Services\TrialBillingService::class)->cancelTrialForPurchase($request->user());
            $this->activateSubscription($request->user()->id, $plan, deliveryAddress: $address);

            return redirect()->route('user.dashboard')
                ->with('success', 'Subscription activated successfully.');
        }

        $stripeSecret = config('services.stripe.secret');

        if (!$stripeSecret) {
            return back()->with('error', 'Stripe is not configured yet. Please add STRIPE_SECRET in .env.');
        }

        try {
            app(\App\Services\TrialBillingService::class)->cancelTrialForPurchase($request->user());
            $session = $this->createStripeCheckoutSession($request, $plan, $stripeSecret);
        } catch (GuzzleException $exception) {
            report($exception);

            return back()->with('error', 'Unable to start Stripe checkout. Please try again.');
        }

        return redirect()->away($session['url']);
    }

    public function stripeSuccess(Request $request)
    {
        $sessionId = $request->query('session_id');

        if (!$sessionId) {
            return redirect()->route('user.subscriptions')
                ->with('error', 'Missing Stripe checkout session.');
        }

        $stripeSecret = config('services.stripe.secret');

        if (!$stripeSecret) {
            return redirect()->route('user.subscriptions')
                ->with('error', 'Stripe is not configured yet.');
        }

        try {
            $session = $this->retrieveStripeCheckoutSession($sessionId, $stripeSecret);
        } catch (GuzzleException $exception) {
            report($exception);

            return redirect()->route('user.subscriptions')
                ->with('error', 'Unable to verify Stripe payment. Please contact support.');
        }

        $metadata = $session['metadata'] ?? [];
        $plan = Plan::find($metadata['plan_id'] ?? null);

        if (!$plan || (int) ($metadata['user_id'] ?? 0) !== $request->user()->id) {
            return redirect()->route('user.subscriptions')
                ->with('error', 'Stripe payment does not match this account.');
        }

        if (($session['payment_status'] ?? null) !== 'paid') {
            return redirect()->route('user.subscriptions')
                ->with('error', 'Stripe payment was not completed.');
        }

        $transactionId = $session['payment_intent'] ?? $session['id'];

        if (!empty($transactionId)) {
            $existingSubscription = Subscription::where('transaction_id', $transactionId)->first();

            if ($existingSubscription) {
                return redirect()->route('user.dashboard')
                    ->with('success', 'Subscription already activated.');
            }
        }

        $plan = PackageSelection::fromMetadata($plan, $metadata, (float) (($session['amount_total'] ?? 0) / 100));
        $plan->setAttribute('selected_currency', strtoupper($session['currency'] ?? config('services.stripe.currency', 'usd')));
        $subscription = $this->activateSubscription(
            $request->user()->id,
            $plan,
            (float) (($session['amount_total'] ?? 0) / 100),
            $transactionId,
            PrintDelivery::fromMetadata($metadata)
        );

        return redirect()->route('user.dashboard')
            ->with('success', 'Payment successful. Subscription valid until ' . $subscription->end_date->format('d M Y') . '.');
    }

    public function stripeCancel()
    {
        return redirect()->route('user.subscriptions')
            ->with('error', 'Stripe checkout was cancelled.');
    }

    public function article(Request $request, Article $article)
    {
        abort_unless($article->status === 'published', 404);

        if (!$request->user()->canReadArticle($article)) {
            return redirect()->route('frontend.article', $article);
        }

        $article->load('blocks', 'galleryImages');
        app(\App\Services\ReadingHistoryService::class)->record($request->user(), $article);

        return view('user.article-reader', compact('article'));
    }

    public function magazineReader(Request $request, MagazineIssue $magazineIssue)
    {
        if (!$request->user()->canReadMagazine($magazineIssue)) {
            return redirect()->route('user.magazine.buy', $magazineIssue);
        }
        if ($magazineIssue->pdf_url && in_array(strtolower(parse_url($magazineIssue->pdf_url, PHP_URL_SCHEME) ?? ''), ['http', 'https'])) {
            app(\App\Services\ReadingHistoryService::class)->record($request->user(), $magazineIssue);
            return view('user.magazine-embed', compact('magazineIssue'));
        }
        return redirect()->route('user.dashboard')->with('error', 'The magazine reader link is not available yet.');

    }

    public function purchaseArticle(Request $request, Article $article)
    {
        abort_unless($article->status === 'published', 404);

        if (($article->access_type ?? 'free') !== 'paid') {
            return redirect()->route('user.article', $article)
                ->with('error', 'This article is free.');
        }

        ArticlePurchase::updateOrCreate(
            [
                'user_id' => $request->user()->id,
                'article_id' => $article->id,
            ],
            [
                'amount_paid' => $article->single_article_price,
                'payment_status' => 1,
                'transaction_id' => $request->input('transaction_id'),
                'purchased_at' => now(),
            ]
        );

        return redirect()->route('user.article', $article)
            ->with('success', 'Article purchased successfully.');
    }

    private function activateSubscription(int $userId, Plan $plan, ?float $amountPaid = null, ?string $transactionId = null, array $deliveryAddress = []): Subscription
    {
        $activeSubscription = Subscription::where('user_id', $userId)
            ->nonTrial()
            ->where('delivery_type', $plan->selected_delivery_type ?? 'digital')
            ->where('status', 'active')
            ->where('payment_status', 1)
            ->where(function ($query) {
                $query->whereNull('end_date')
                    ->orWhere('end_date', '>=', now());
            })
            ->latest('end_date')
            ->latest('id')
            ->first();

        if ($activeSubscription && is_null($activeSubscription->end_date) && !$deliveryAddress) {
            return $activeSubscription;
        }

        $startsFrom = $activeSubscription?->end_date
            ? Carbon::parse($activeSubscription->end_date)
            : now();

        return Subscription::create([
            'format_prices' => $plan->selected_format_prices ?? $plan->prices(),
            'price_snapshot_source' => 'purchase',
            'delivery_type' => $plan->selected_delivery_type ?? ($deliveryAddress ? 'both' : 'digital'),
            'print_enabled' => !empty($deliveryAddress),
            'delivery_address' => $deliveryAddress ?: null,
            'user_id' => $userId,
            'plan_id' => $plan->id,
            'start_date' => $startsFrom,
            'end_date' => $plan->endsAt($startsFrom),
            'status' => 'active',
            'payment_status' => 1,
            'amount_paid' => $amountPaid ?? (float) $plan->price,
            'currency' => $plan->selected_currency ?? strtoupper(config('services.stripe.currency', 'usd')),
            ...((float) ($plan->selected_support_amount ?? 0) > 0 ? ['support_amount' => $plan->selected_support_amount] : []),
            'transaction_id' => $transactionId,
        ]);
    }

    /**
     * @throws GuzzleException
     */
    private function createStripeCheckoutSession(Request $request, Plan $plan, string $stripeSecret): array
    {
        $client = app(Client::class, ['config' => ['base_uri' => 'https://api.stripe.com/v1/']]);

        $response = $client->post('checkout/sessions', [
            'auth' => [$stripeSecret, ''],
            'form_params' => [
                'mode' => 'payment',
                'success_url' => route('user.subscribe.success') . '?session_id={CHECKOUT_SESSION_ID}',
                'cancel_url' => route('user.subscribe.cancel'),
                'customer_email' => $request->user()->email,
                'client_reference_id' => $request->user()->id,
                'line_items[0][quantity]' => 1,
                'line_items[0][price_data][currency]' => config('services.stripe.currency', 'usd'),
                'line_items[0][price_data][unit_amount]' => (int) round((float) $plan->price * 100),
                'line_items[0][price_data][product_data][name]' => $plan->name,
                'line_items[0][price_data][product_data][description]' => $plan->description ?: 'Yukan Faith Magazine subscription',
                'metadata[user_id]' => $request->user()->id,
                'metadata[plan_id]' => $plan->id,
            ] + ((float) $plan->selected_support_amount > 0 ? [
                'line_items[1][quantity]' => 1,
                'line_items[1][price_data][currency]' => config('services.stripe.currency', 'usd'),
                'line_items[1][price_data][unit_amount]' => (int) round((float) $plan->selected_support_amount * 100),
                'line_items[1][price_data][product_data][name]' => 'Optional support',
            ] : []) + PrintDelivery::metadata($request, $plan),
        ]);

        return json_decode((string) $response->getBody(), true);
    }

    /**
     * @throws GuzzleException
     */
    private function retrieveStripeCheckoutSession(string $sessionId, string $stripeSecret): array
    {
        $client = app(Client::class, ['config' => ['base_uri' => 'https://api.stripe.com/v1/']]);

        $response = $client->get('checkout/sessions/' . $sessionId, [
            'auth' => [$stripeSecret, ''],
        ]);

        return json_decode((string) $response->getBody(), true);
    }

    private function stripeAmount(Plan $plan): int
    {
        return max(1, (int) round(((float) $plan->price) * 100));
    }
}
