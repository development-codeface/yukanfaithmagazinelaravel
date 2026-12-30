@extends('layouts.frontend')
@section('title', 'Subscriptions & Magazines')
@section('content')
    @php
        $upgradeSource = $magazineEnrollment ?: $foundersEnrollment;
        $trialUpgradeAvailable = $upgradeSource && !$paidTrialUpgrade && !$subscription
            && $upgradeSource->status === 'trialing' && !$upgradeSource->cancel_requested
            && $upgradeSource->stripe_schedule_id && $upgradeSource->stripe_subscription_id && $upgradeSource->starts_at
            && $upgradeSource->trial_ends_at?->gt(now()->addMinutes(95))
            && strtolower($upgradeSource->currency) === 'usd'
            && !\App\Models\RecurringPayment::where('recurring_enrollment_id', $upgradeSource->id)->where('amount_minor', '>', 0)->exists();
        $hasTrialUpgradeTargets = (bool) $trialUpgradeAvailable;
        $paidUpgradeAvailable = $upgradeSource && !$paidTrialUpgrade && !$subscription
            && in_array($upgradeSource->status, ['active', 'past_due', 'canceled', 'prepaid'], true)
            && (!$upgradeSource->starts_at || $upgradeSource->starts_at->lte(now()))
            && $upgradeSource->period_ends_at?->gt(now()->addMinutes(35))
            && ($upgradeSource->stripe_subscription_id || $upgradeSource->stripe_schedule_id
                || ($upgradeSource->status === 'prepaid' && $upgradeSource->interval === 'year' && $upgradeSource->cancel_requested))
            && strtolower($upgradeSource->currency) === 'usd'
            && \App\Models\RecurringPayment::where('recurring_enrollment_id', $upgradeSource->id)->where('amount_minor', '>', 0)->exists();
    @endphp
    <div class="pricing-page">
        <div class="container">
            @include('partials.subscription-alerts')
            @auth
                @if($annualMagazineUpgrade && $annualMagazineUpgrade->status === 'pending' && (string) request('annual_upgrade') === (string) $annualMagazineUpgrade->id)
                    @include('user.annual-magazine-upgrade-dialog', ['upgrade' => $annualMagazineUpgrade])
                @endif
                <nav class="dashboard-tabs" role="tablist" aria-label="Account sections">
                    <button type="button" role="tab" id="tab-subscription" aria-controls="panel-subscription"
                        aria-selected="true">My Subscription</button>
                    <button type="button" role="tab" id="tab-library" aria-controls="panel-library" aria-selected="false"
                        tabindex="-1">My Library</button>
                    <button type="button" role="tab" id="tab-purchases" aria-controls="panel-purchases"
                        aria-selected="false" tabindex="-1">Purchased Magazines</button>
                </nav>
                <div id="panel-subscription" role="tabpanel" aria-labelledby="tab-subscription">
                    @include('partials.account-summary')
                @endauth
                {{-- @guest<header class="pricing-heading">
                    <h1>Subscriptions</h1>
            </header>@endguest --}}
                @if ($selectedMagazine)
                    <section class="selected-magazine" aria-labelledby="selected-title">
                        <div>
                            {{-- <p class="pricing-eyebrow">Your selected magazine</p> --}}

                            @if ($selectedMagazine->cover_image)
                                <img src="{{ \App\Support\VersionedAsset::url($selectedMagazine->cover_image) }}" alt="" class="library-cover">
                            @endif

                        </div>
                        <div class="selected-magazine-action">
<h2 id="selected-title">{{ $selectedMagazine->title }}</h2>
                                <p>Already included in your library</p>
@if ($selectedMagazine->date_label)
    <p>{{ $selectedMagazine->date_label }}</p>
@endif
                            @if ($selectedMagazineCanRead)

                                <a class="btn btn-dark" href="{{ route('user.magazine.reader', $selectedMagazine) }}"
                                    target="_blank" rel="noopener noreferrer">Read
                                    Magazine</a>
                            @elseif(!$selectedMagazine->prices())
                                <p>Available with an eligible digital package.</p>
                                <a href="#memberships" class="btn btn-outline-dark">Subscribe</a>
                            @endif
                            @if ($selectedMagazine->prices() && auth()->check() && !auth()->user()->hasActiveSubscription())
                                @include('partials.magazine-payment', [
                                    'magazineIssue' => $selectedMagazine,
                                    'showSubscribe' => true,
                                ])
                            @elseif($selectedMagazine->prices() && auth()->guest())
                                <a class="btn btn-dark" href="{{ route('login') }}">Sign in</a>
                            @endif

@unless ($selectedMagazineCanRead)
                            <p class="coverage-note">Digital packages include all magazines while active. Print-only purchases do not include online access.</p>
                        @endunless
                        </div>

                    </section>
                @endif

                <section id="memberships">
                    {{-- <div class="pricing-section-heading">
                        <div>
                            <h2>Choose your plan</h2>
                            <p class="pricing-subtitle">Get unlimited access to all magazines.</p>
                        </div>

                    </div> --}}
                    @php
                        $paidPlans = $plans->filter(fn($plan) => !$plan->isTrial() && count($plan->prices()));
                        $availableFormats = collect(['digital', 'both'])->filter(
                            fn($type) => $paidPlans->contains(fn($plan) => array_key_exists($type, $plan->prices())),
                        );
                        $foundersAvailable = $foundersSetting && $foundersSetting->is_active;
                        $currentFormat = auth()->check() ? $availableFormats->first(
                            fn($type) => $paidPlans->contains(fn($plan) => array_key_exists($type, $plan->prices()) && auth()->user()->hasCurrentPackage($plan->id, $type))
                        ) : null;
                        if (!$currentFormat && $foundersAvailable && $foundersEnrollment && auth()->user()?->activeFoundersEnrollments()->whereKey($foundersEnrollment->id)->exists()) {
                            $currentFormat = 'founders';
                        }
                        $initialFormat = request()->filled('type') && $availableFormats->contains($selectedType)
                            ? $selectedType : ($currentFormat ?? $availableFormats->first() ?? ($foundersAvailable ? 'founders' : null));
                    @endphp
                    <div class="subscription-layout">
                        <aside class="subscription-aside" aria-label="About YuKanFaith Magazine subscriptions">
                            <img class="subscription-cover"
                                src="{{ \App\Support\VersionedAsset::url('uploads/articles/covers/1789611763_YukanFaith-Mag-Issue-Final-Nov-1-copy-scaled.jpg') }}"
                                alt="YuKanFaith Magazine cover" loading="lazy">
                            <div class="subscription-benefits">
                                <h3>Subscriber Benefits</h3>
                                <div class="subscription-benefit"><i class="fa-solid fa-calendar-check"
                                        aria-hidden="true"></i>
                                    <div><strong>Cancel Anytime</strong>
                                        <p>Manage your subscription and cancel automatic renewal at any time through your account.</p>
                                    </div>
                                </div>
                                <div class="subscription-benefit"><i class="fa-solid fa-handshake" aria-hidden="true"></i>
                                    <div><strong>Direct from the Publisher</strong>
                                        <p>Subscribe securely and directly through YuKanFaith Magazine.</p>
                                    </div>
                                </div>
                                <div class="subscription-benefit"><i class="fa-solid fa-truck" aria-hidden="true"></i>
                                    <div><strong>US delivery included</strong>
                                        <p>Enjoy complimentary standard shipping within the US with every Print + Digital subscription. International shipping is currently unavailable.</p>
                                    </div>
                                </div>
                            </div>
                        </aside>
                        <div class="subscription-main">
                            @if ($paidPlans->isNotEmpty() || $foundersAvailable)
                                <div class="plan-selector" id="plan-selector">
                                    <h3>Subscription Plans</h3>
                                    <p>Discover inspiring stories, faith-centered perspectives and meaningful insights with a subscription that suits your reading preferences.</p>
                                    <!-- @if ($trialEligible)
                                        <p class="text-muted">Start with seven days free. The trial is part of your first
                                            billing period: the full price is charged after seven days, then your subscription
                                            renews on the signup date each period until you cancel.</p>
                                    @else
                                        <p class="text-muted">Your seven-day trial is available once. New subscriptions
                                            are charged when they start and renew each period until you cancel.</p>
                                    @endif -->
                                    <fieldset class="selector-format-fieldset">
                                        <legend>Select a Plan</legend>
                                        <div class="selector-formats">
                                            @foreach ($availableFormats as $type)
                                                <label class="selector-format">
                                                    <input type="radio" name="plan_format" value="{{ $type }}"
                                                        @checked($type === $initialFormat)>
                                                    <span><strong>{{ $type === 'digital' ? 'Digital Plan' : 'Print + Digital Plan' }} @if(auth()->check() && $paidPlans->contains(fn($plan) => array_key_exists($type, $plan->prices()) && auth()->user()->hasCurrentPackage($plan->id, $type)))<span class="plan-indicator">Active</span>@endif</strong><small>{{ $type === 'digital' ? 'Enjoy unlimited access to our digital editions and archives.' : 'Enjoy full digital access along with printed editions delivered to your doorstep.' }}</small></span>
                                                </label>
                                            @endforeach
                                            @if ($foundersAvailable)
                                                <label class="selector-format">
                                                    <input type="radio" name="plan_format" value="founders"
                                                        @checked($initialFormat === 'founders')>
                                                    <span><strong>Founders Circle @if($foundersEnrollment && ($foundersEnrollment->stripe_schedule_id || $foundersEnrollment->stripe_subscription_id) && (!$foundersEnrollment->cancel_requested || $foundersEnrollment->period_ends_at?->isFuture()) && auth()->user()?->activeFoundersEnrollments()->whereKey($foundersEnrollment->id)->exists())<span class="plan-indicator">Active</span>@endif</strong><small>Enjoy unlimited digital access while supporting the mission of YuKanFaith Magazine.</small></span>
                                                </label>
                                            @endif
                                        </div>
                                    </fieldset>
                                    @foreach ($availableFormats as $type)
                                        <div class="selector-periods" data-plan-format="{{ $type }}">
                                            <h4>Select a Billing Cycle</h4>
                                            @foreach ($paidPlans->filter(fn($plan) => array_key_exists($type, $plan->prices()))->sortBy(fn($plan) => $plan->duration_type === 'months' ? 0 : ($plan->duration_type === 'years' ? 1 : 2)) as $plan)
                                                @include('user.package-card', [
                                                    'type' => $type,
                                                    'price' => $plan->prices()[$type],
                                                ])
                                            @endforeach
                                        </div>
                                    @endforeach
                                    @if ($foundersAvailable)
                                        <div class="selector-periods" data-plan-format="founders">
                                            <h4>Select a Billing Cycle</h4>
                                            @foreach (['month' => 'Monthly subscription', 'year' => 'Annual Subscription'] as $interval => $periodLabel)
                                                @php
                                                    $amount =
                                                        $interval === 'month'
                                                            ? $foundersSetting->monthly_amount_minor
                                                            : $foundersSetting->annual_amount_minor;
                                                    $canChangeTrialToFounders = $trialUpgradeAvailable && $amount > 0
                                                        && !($upgradeSource->kind === 'founders' && $upgradeSource->interval === $interval)
                                                        && ($upgradeSource->interval === 'month' || ($interval === 'year' && $amount > $upgradeSource->amount_minor && \App\Support\SubscriptionUpgradeRules::allowsAnnualTarget($upgradeSource, 'founders', null)));
                                                    $foundersCurrent =
                                                        $foundersEnrollment &&
                                                        ($foundersEnrollment->stripe_schedule_id || $foundersEnrollment->stripe_subscription_id) &&
                                                        (!$foundersEnrollment->cancel_requested ||
                                                            $foundersEnrollment->period_ends_at?->isFuture());
                                                    $hasCurrentFoundersChoice = $foundersCurrent && auth()->user()?->activeFoundersEnrollments()->whereKey($foundersEnrollment->id)->exists();
                                                    $magazineInProgress =
                                                        $magazineEnrollment &&
                                                        in_array($magazineEnrollment->status, [
                                                            'pending',
                                                            'trialing',
                                                            'active',
                                                            'past_due',
                                                            'canceled',
                                                            'prepaid',
                                                        ]);
                                                @endphp
                                                <article class="selector-choice" id="founders-{{ $interval }}">
                                                    <label class="selector-choice-label">
                                                        <input type="radio" name="plan_period_founders"
                                                            value="{{ $interval }}" @checked(($hasCurrentFoundersChoice && $foundersEnrollment->interval === $interval) || (!$hasCurrentFoundersChoice && $loop->first))>
                                                        <span class="selector-choice-name">{{ $periodLabel }} @if($foundersCurrent && $foundersEnrollment->interval === $interval && auth()->user()?->activeFoundersEnrollments()->whereKey($foundersEnrollment->id)->exists())<span class="plan-indicator">Active</span>@elseif($trialEligible && !$magazineInProgress && !$foundersCurrent)<span class="trial-badge">7-day trial</span>@endif<small>Founders
                                                                Circle</small></span>
                                                        <span class="selector-choice-price">USD {{ number_format($amount / 100, 2) }} <small>/ {{ $interval === 'year' ? 'yr' : 'month' }}</small></span>
                                                    </label>
                                                    <div class="selector-details">
                                                        <div class="plan-rich-description"><ul>
                                                            @if($interval === 'month')
                                                                <li>Access to six new digital issues each year.</li><li>Unlimited access to our digital magazine archives.</li><li>Exclusive author videos and bonus content.</li><li>Monthly contributions to support our faith-centered mission.</li><li>Flexible monthly billing.</li>
                                                            @else
                                                                <li>Unlimited digital access for 12 months.</li><li>Access to all six new issues and our complete digital archive.</li><li>Exclusive multimedia features and bonus content.</li><li>Year-round support for our mission to inspire and empower through faith.</li><li>Convenient, once-a-year billing.</li>
                                                            @endif
                                                        </ul></div>
                                                        @auth
                                                            @if($paidTrialUpgrade)
                                                                <p>Your trial upgrade is being processed. Review its status above before choosing another plan.</p>
                                                            @elseif($annualMagazineUpgrade)
                                                                <p>Complete or cancel your annual upgrade before choosing another plan.</p>
                                                            @elseif ($scheduledFoundersChange)
                                                                <p>@if($scheduledFoundersChange->status === 'canceling') Cancellation of your scheduled Founders Circle change is pending. @else A Founders Circle change is {{ $scheduledFoundersChange->status === 'scheduled' ? 'scheduled' : 'being processed' }} for {{ $scheduledFoundersChange->starts_at?->format('d M Y') }}. @endif Your current access continues until then.</p>
                                                            @elseif($prepaidFoundersChange)
                                                                @if($prepaidFoundersChange->status === 'pending' && $interval === ($prepaidFoundersChange->target_interval ?? 'year'))
                                                                    <p>Your Founders Circle checkout is pending. It will start on {{ $prepaidFoundersChange->starts_at->format('d M Y') }} after your current plan ends.</p>
                                                                    <form method="POST" action="{{ route('user.founders.prepaid.start', $upgradeSource) }}" data-confirm-upgrade>
                                                                        @csrf
                                                                        <input type="hidden" name="interval" value="{{ $interval }}">
                                                                        <input type="hidden" name="consented_amount" value="{{ $prepaidFoundersChange->amount_minor }}">
                                                                        <label class="d-block mb-3 checking-mark"><input type="checkbox" name="accept_recurring" value="1" required> I agree to pay USD {{ number_format($prepaidFoundersChange->amount_minor / 100, 2) }} now for the period starting {{ $prepaidFoundersChange->starts_at->format('d M Y') }}, and to {{ $interval === 'year' ? 'annual' : 'monthly' }} renewal until I cancel.</label>
                                                                        <button class="btn btn-dark" type="submit">Continue checkout</button>
                                                                    </form>
                                                                @else
                                                                    <p>Your Founders Circle change is {{ $prepaidFoundersChange->status === 'pending' ? 'awaiting payment' : ($prepaidFoundersChange->status === 'paid' ? 'being finalized' : 'scheduled') }} to start on {{ $prepaidFoundersChange->starts_at->format('d M Y') }}.</p>
                                                                @endif
                                                            @elseif($canChangeTrialToFounders)
                                                                @php
                                                                    $foundersTrialRenewal = \App\Support\RecurringBillingSchedule::forStart(\Carbon\CarbonImmutable::instance($upgradeSource->starts_at), $interval)['first_renewal'];
                                                                @endphp
                                                                <p>Pay the full Founders Circle price now. Your trial ends and Founders Circle becomes active after payment.</p>
                                                                <form method="POST" action="{{ route('user.founders.trial-change', $upgradeSource) }}">
                                                                    @csrf
                                                                    <input type="hidden" name="interval" value="{{ $interval }}">
                                                                    <input type="hidden" name="consented_amount" value="{{ $amount }}">
                                                                    <label class="d-block mb-3 checking-mark"><input type="checkbox" name="accept_recurring" value="1" required> I agree to pay USD {{ number_format($amount / 100, 2) }} today and authorize automatic {{ $interval === 'year' ? 'annual' : 'monthly' }} renewals beginning on {{ $foundersTrialRenewal->format('F j, Y') }}, until I cancel my subscription.</label>
                                                                    <button class="btn btn-dark" type="submit">Upgrade</button>
                                                                </form>
                                                            @elseif($paidUpgradeAvailable && !$annualMagazineUpgrade && !$prepaidMagazineChange && !$prepaidFoundersChange && !$scheduledFoundersChange
                                                                && $upgradeSource->interval === 'month' && !($upgradeSource->kind === 'founders' && $upgradeSource->interval === $interval))
                                                                <!-- <p>Pay the full {{ $interval === 'year' ? 'annual' : 'monthly' }} price now. Founders Circle starts on {{ $upgradeSource->period_ends_at->format('d M Y') }}, after your current paid period ends.</p> -->
                                                                <form method="POST" action="{{ route('user.founders.prepaid.start', $upgradeSource) }}" data-confirm-upgrade>
                                                                    @csrf
                                                                    <input type="hidden" name="interval" value="{{ $interval }}">
                                                                    <input type="hidden" name="consented_amount" value="{{ $amount }}">
                                                                    <label class="d-block mb-3 checking-mark"><input type="checkbox" name="accept_recurring" value="1" required> I agree to pay USD {{ number_format($amount / 100, 2) }} now and to automatic {{ $interval === 'year' ? 'annual' : 'monthly' }} renewal after the new plan starts until I cancel.</label>
                                                                    <button class="btn btn-dark" type="submit">Upgrade plan</button>
                                                                </form>
                                                            @elseif($paidUpgradeAvailable && !$annualMagazineUpgrade && !$prepaidMagazineChange && !$prepaidFoundersChange && !$scheduledFoundersChange
                                                                && $upgradeSource->interval === 'year' && $upgradeSource->status !== 'past_due' && $upgradeSource->starts_at && $interval === 'year'
                                                                && $upgradeSource->kind !== 'founders' && $amount > $upgradeSource->amount_minor)
                                                                <p>Founders Circle starts after payment. Review the prorated difference for the rest of your current period.</p>
                                                                <form method="POST" action="{{ route('user.magazine.annual-upgrade.prepare', $upgradeSource) }}" data-confirm-upgrade>
                                                                    @csrf
                                                                    <input type="hidden" name="target_kind" value="founders">
                                                                    <input type="hidden" name="consented_amount" value="{{ $amount }}">
                                                                    <label class="d-block mb-3 checking-mark"><input type="checkbox" name="accept_recurring" value="1" required> I agree to pay USD {{ number_format($amount / 100, 2) }} now and to automatic {{ $interval === 'year' ? 'annual' : 'monthly' }} renewal after the new plan starts until I cancel.</label>
                                                                    <button class="btn btn-dark" type="submit">Upgrade</button>
                                                                </form>
                                                            @elseif ($foundersCurrent)
                                                                <p>Your agreed price:
                                                                    {{ strtoupper($foundersEnrollment->currency) }}
                                                                    {{ number_format($foundersEnrollment->amount_minor / 100, 2) }}
                                                                    / {{ $foundersEnrollment->interval }}.</p>
                                                                @if ($foundersEnrollment->cancel_requested)
                                                                    <p>Your renewal is canceled. You can choose another plan
                                                                        when your current access ends.</p>
                                                                @elseif($foundersEnrollment->interval === $interval)
                                                                    <button class="btn btn-dark" type="button" disabled>Current
                                                                    package</button>@else<p>Cancel your current Founders
                                                                        Circle subscription before choosing another period.</p>
                                                                @endif
                                                            @elseif($magazineInProgress || $subscription)
                                                                <p>@if($magazineEnrollment?->status === 'trialing' && $magazineEnrollment?->trial_ends_at?->lte(now()->addMinutes(95))) This trial is close to ending; please choose a plan after it ends or after canceling it. @elseif($magazineEnrollment?->interval === 'year') Annual plans can change only to a higher-priced annual plan. @else This change is unavailable close to the end of the current period. You can choose a plan after it ends. @endif</p>
                                                            @else
                                                                <form method="POST"
                                                                    action="{{ route('user.founders.checkout') }}">
                                                                    @csrf
                                                                    <input type="hidden" name="interval"
                                                                        value="{{ $interval }}">
                                                                    <input type="hidden" name="monthly_amount_minor"
                                                                        value="{{ $foundersSetting->monthly_amount_minor }}">
                                                                    <input type="hidden" name="annual_amount_minor"
                                                                        value="{{ $foundersSetting->annual_amount_minor }}">
                                                                    <label class="d-block mb-3 checking-mark"><input type="checkbox"
                                                                            name="accept_recurring" value="1" required>
                                                                        @if($trialEligible) I agree to pay USD {{ number_format($amount / 100, 2) }} after my seven-day free trial and authorize automatic {{ $interval === 'year' ? 'annual' : 'monthly' }} renewals beginning on {{ ($interval === 'year' ? now()->addYearNoOverflow() : now()->addMonthNoOverflow())->format('F j, Y') }}, until I cancel my subscription. The trial is included in the first billing period.
                                                                        @else I agree to pay USD {{ number_format($amount / 100, 2) }} today and authorize automatic {{ $interval === 'year' ? 'annual' : 'monthly' }} renewals beginning on {{ ($interval === 'year' ? now()->addYearNoOverflow() : now()->addMonthNoOverflow())->format('F j, Y') }}, until I cancel my subscription. @endif</label>
                                                                    <button class="btn btn-dark" type="submit">{{ $interval === 'year' ? 'Get annually' : 'Get monthly' }}</button>
                                                                </form>
                                                            @endif
                                                        @else

                                                            <a class="btn btn-dark" href="{{ route('register') }}">Sign up</a>
                                                        @endauth
                                                    </div>
                                                </article>
                                            @endforeach
                                        </div>
                                    @endif
                                </div>
                            @else
                                <p class="pricing-empty">No subscription packages are available yet.</p>
                            @endif
                        </div>
                    </div>
                </section>
                @auth
                </div>
                <div id="panel-library" role="tabpanel" aria-labelledby="tab-library">@include('user.reading-library')</div>
                <div id="panel-purchases" role="tabpanel" aria-labelledby="tab-purchases">@include('user.purchased-magazines')</div>
            @endauth
        </div>
    </div>
    <dialog id="delivery-dialog" aria-labelledby="delivery-title">
        <form method="POST" id="delivery-form">
            @csrf
            <input type="hidden" name="delivery_type" id="delivery-type">
            <input type="hidden" name="accept_recurring_billing" id="delivery-recurring-consent" value="0">
            <input type="hidden" name="plan_id" id="delivery-plan-id" value="">
            <input type="hidden" name="expected_amount_minor" id="delivery-expected-amount" value="">
            <input type="hidden" name="target_plan_id" id="delivery-target-plan-id" value="">
            <input type="hidden" name="target_kind" id="delivery-target-kind" value="">
            <input type="hidden" name="target_type" id="delivery-target-type" value="">
            <input type="hidden" name="target_delivery_type" id="delivery-target-delivery-type" value="">
            <input type="hidden" name="consented_amount" id="delivery-consented-amount" value="">
            <input type="hidden" name="accept_recurring" id="delivery-annual-consent" value="0">
            <h2 id="delivery-title">Print delivery address</h2>
            <p>Standard U.S. delivery is included. International shipping is currently unavailable.</p>
            <div class="delivery-grid">
                <label class="delivery-full">Recipient name<input class="form-control" name="delivery_address[name]" value="{{ old('delivery_address.name') }}" maxlength="200" autocomplete="shipping name" required></label>
                <label>Email<input class="form-control" type="email" name="delivery_address[email]" value="{{ old('delivery_address.email', auth()->user()?->email) }}" maxlength="200" autocomplete="email" required></label>
                <label>Phone number<input class="form-control" type="tel" name="delivery_address[phone]" value="{{ old('delivery_address.phone') }}" maxlength="200" autocomplete="shipping tel" required></label>
                <label>Address line 1<input class="form-control" name="delivery_address[line1]" value="{{ old('delivery_address.line1') }}" maxlength="200" autocomplete="shipping address-line1" required></label>
                <label>Address line 2 (optional)<input class="form-control" name="delivery_address[line2]" value="{{ old('delivery_address.line2') }}" maxlength="200" autocomplete="shipping address-line2"></label>
                <label>City<input class="form-control" name="delivery_address[city]" value="{{ old('delivery_address.city') }}" maxlength="200" autocomplete="shipping address-level2" required></label>
                <label>State<select class="form-control" name="delivery_address[state]" autocomplete="shipping address-level1" required>
                    <option value="">Select a state</option>
                    @foreach (['AL'=>'Alabama','AK'=>'Alaska','AZ'=>'Arizona','AR'=>'Arkansas','CA'=>'California','CO'=>'Colorado','CT'=>'Connecticut','DE'=>'Delaware','DC'=>'District of Columbia','FL'=>'Florida','GA'=>'Georgia','HI'=>'Hawaii','ID'=>'Idaho','IL'=>'Illinois','IN'=>'Indiana','IA'=>'Iowa','KS'=>'Kansas','KY'=>'Kentucky','LA'=>'Louisiana','ME'=>'Maine','MD'=>'Maryland','MA'=>'Massachusetts','MI'=>'Michigan','MN'=>'Minnesota','MS'=>'Mississippi','MO'=>'Missouri','MT'=>'Montana','NE'=>'Nebraska','NV'=>'Nevada','NH'=>'New Hampshire','NJ'=>'New Jersey','NM'=>'New Mexico','NY'=>'New York','NC'=>'North Carolina','ND'=>'North Dakota','OH'=>'Ohio','OK'=>'Oklahoma','OR'=>'Oregon','PA'=>'Pennsylvania','RI'=>'Rhode Island','SC'=>'South Carolina','SD'=>'South Dakota','TN'=>'Tennessee','TX'=>'Texas','UT'=>'Utah','VT'=>'Vermont','VA'=>'Virginia','WA'=>'Washington','WV'=>'West Virginia','WI'=>'Wisconsin','WY'=>'Wyoming'] as $code => $state)
                        <option value="{{ $code }}" @selected(old('delivery_address.state') === $code)>{{ $state }}</option>
                    @endforeach
                </select></label>
                <label>ZIP code<input class="form-control" name="delivery_address[postal_code]" value="{{ old('delivery_address.postal_code') }}" pattern="[0-9]{5}(-[0-9]{4})?" autocomplete="shipping postal-code" required></label>
                <label>Country<input class="form-control" value="United States" readonly><input type="hidden" name="delivery_address[country]" value="US"></label>
            </div>
            <button class="btn btn-dark" type="submit" id="delivery-submit">Continue to checkout</button>
            <button class="btn btn-outline-secondary" type="button"
                onclick="document.getElementById('delivery-dialog').close()">Cancel</button>
        </form>
    </dialog>
    <script>
        (() => {
            const tablist = document.querySelector('.dashboard-tabs');
            if (!tablist) return;
            const tabs = [...tablist.querySelectorAll('[role="tab"]')];
            const select = (tab, updateHash = false) => {
                tabs.forEach(item => {
                    const active = item === tab;
                    item.setAttribute('aria-selected', String(active));
                    item.tabIndex = active ? 0 : -1;
                    document.getElementById(item.getAttribute('aria-controls')).hidden = !active;
                });
                if (updateHash) history.replaceState(null, '', tab === tabs[1] ? '#my-library' : tab === tabs[2] ?
                    '#magazines' : '#memberships');
            };
            const selectHash = () => {
                const hash = location.hash;
                select(hash === '#my-library' ? tabs[1] : hash === '#magazines' ? tabs[2] : tabs[0]);
            };
            tabs.forEach((tab, index) => {
                tab.addEventListener('click', () => select(tab, true));
                tab.addEventListener('keydown', event => {
                    let next;
                    if (event.key === 'ArrowRight') next = (index + 1) % tabs.length;
                    if (event.key === 'ArrowLeft') next = (index + tabs.length - 1) % tabs.length;
                    if (event.key === 'Home') next = 0;
                    if (event.key === 'End') next = tabs.length - 1;
                    if (next === undefined) return;
                    event.preventDefault();
                    select(tabs[next], true);
                    tabs[next].focus();
                });
            });
            window.addEventListener('hashchange', selectHash);
            selectHash();
        })();

        function openDeliveryDialog(form) {
            document.getElementById('delivery-form').action = form.action;
            document.getElementById('delivery-type').value = form.querySelector('[name="delivery_type"]')?.value || 'both';
            document.getElementById('delivery-plan-id').value = form.querySelector('[name="plan_id"]')?.value || '';
            document.getElementById('delivery-expected-amount').value = form.querySelector('[name="expected_amount_minor"]')?.value || '';
            document.getElementById('delivery-target-plan-id').value = form.querySelector('[name="target_plan_id"]')?.value || '';
            document.getElementById('delivery-target-kind').value = form.querySelector('[name="target_kind"]')?.value || '';
            document.getElementById('delivery-target-type').value = form.querySelector('[name="target_type"]')?.value || '';
            document.getElementById('delivery-target-delivery-type').value = form.querySelector('[name="target_delivery_type"]')?.value || '';
            document.getElementById('delivery-consented-amount').value = form.querySelector('[name="consented_amount"]')?.value || '';
            document.getElementById('delivery-annual-consent').value = form.querySelector('[name="accept_recurring"]')?.checked ? '1' : '0';
            document.getElementById('delivery-submit').textContent = form.querySelector('[name="expected_amount_minor"], [name="consented_amount"]') ? 'Confirm upgrade' : 'Continue to checkout';
            document.getElementById('delivery-recurring-consent').value = form.querySelector(
                    '[name="accept_recurring_billing"]')?.checked ?
                '1' : '0';
            document.getElementById('delivery-dialog').showModal();
            return false;
        }
        document.querySelectorAll('.package-format-tabs').forEach(tablist => {
            const tabs = [...tablist.querySelectorAll('[role="tab"]')];

            function select(tab) {
                tabs.forEach(button => {
                    const active = button === tab;
                    button.setAttribute('aria-selected', String(active));
                    button.tabIndex = active ? 0 : -1;
                    document.getElementById(button.getAttribute('aria-controls')).hidden = !active;
                });
            }
            tabs.forEach((tab, index) => {
                tab.addEventListener('click', () => select(tab));
                tab.addEventListener('keydown', event => {
                    let next;
                    if (event.key === 'ArrowRight') next = (index + 1) % tabs.length;
                    if (event.key === 'ArrowLeft') next = (index - 1 + tabs.length) % tabs.length;
                    if (event.key === 'Home') next = 0;
                    if (event.key === 'End') next = tabs.length - 1;
                    if (next === undefined) return;
                    event.preventDefault();
                    select(tabs[next]);
                    tabs[next].focus();
                });
            });
        });
        const planSelector = document.getElementById('plan-selector');
        if (planSelector) {
            const formats = [...planSelector.querySelectorAll('[name="plan_format"]')];
            const panels = [...planSelector.querySelectorAll('[data-plan-format]')];
            if (location.hash.startsWith('#founders-')) {
                const foundersFormat = formats.find(input => input.value === 'founders');
                if (foundersFormat) foundersFormat.checked = true;
            }
            if (location.hash.startsWith('#package-')) {
                const target = document.getElementById(location.hash.slice(1));
                const format = formats.find(input => input.value === target?.closest('[data-plan-format]')?.dataset.planFormat);
                if (format) format.checked = true;
            }
            const updateFormat = () => panels.forEach(panel => {
                panel.hidden = panel.dataset.planFormat !== formats.find(input => input.checked)?.value;
            });
            formats.forEach(input => input.addEventListener('change', updateFormat));
            panels.forEach(panel => {
                const choices = [...panel.querySelectorAll('.selector-choice')];
                const requested = choices.find(choice => '#' + choice.id === location.hash);
                if (requested) requested.querySelector('input[type="radio"]').checked = true;
                const updateChoice = () => choices.forEach(choice => {
                    const selected = choice.querySelector('input[type="radio"]').checked;
                    choice.classList.toggle('is-selected', selected);
                    choice.querySelector('.selector-details').hidden = !selected;
                });
                choices.forEach(choice => choice.querySelector('input[type="radio"]').addEventListener('change',
                    updateChoice));
                updateChoice();
            });
            updateFormat();
            document.querySelectorAll('a[href="#founders-month"], a[href="#founders-year"]').forEach(link => {
                link.addEventListener('click', () => {
                    const format = formats.find(input => input.value === 'founders');
                    const choice = document.querySelector(link.getAttribute('href') + ' input[type="radio"]');
                    if (format && choice) {
                        format.checked = true;
                        format.dispatchEvent(new Event('change'));
                        choice.checked = true;
                        choice.dispatchEvent(new Event('change'));
                    }
                });
            });
            document.querySelectorAll('a[href^="#package-"]').forEach(link => {
                link.addEventListener('click', () => {
                    const target = document.getElementById(link.getAttribute('href').slice(1));
                    const format = formats.find(input => input.value === target?.closest('[data-plan-format]')?.dataset.planFormat);
                    const choice = target?.querySelector('input[type="radio"]');
                    if (format && choice) {
                        format.checked = true;
                        format.dispatchEvent(new Event('change'));
                        choice.checked = true;
                        choice.dispatchEvent(new Event('change'));
                    }
                });
            });
        }
    </script>
@endsection
@push('styles')
    <style>
        .subscription-flash-alert {
            position: absolute;
            top: 20px;
            right: 60px;
            z-index: 1080;
            width: max-content;
            max-width: calc(100vw - 40px);
            padding: 12px 42px 12px 16px;
            box-shadow: 0 8px 24px rgba(0, 0, 0, .14);
        }

        .subscription-flash-alert-close {
            position: absolute;
            top: 50%;
            right: 12px;
            transform: translateY(-50%);
            border: 0;
            padding: 0;
            background: transparent;
            color: inherit;
            font-size: 22px;
            line-height: 1;
            cursor: pointer;
        }

        .dashboard-tabs {
            display: flex;
            flex-wrap: wrap;
            gap: 0;
            margin: 0 0 28px;
            border-bottom: 1px solid #d9e1e8;
        }

        .dashboard-tabs button {
            border: 0;
            border-bottom: 3px solid transparent;
            background: transparent;
            color: #536477;
            font-weight: 500;
            padding: 14px 21px;
            cursor: pointer;
            letter-spacing: 0.2px;
        }

        .dashboard-tabs button[aria-selected="true"] {
            color: #213f61;
            border-bottom-color: #213f61;
        }

        .dashboard-tabs button:focus-visible {
            outline: 2px solid #213f61;
            outline-offset: -2px;
        }

        .account-summary {
            margin-bottom: 42px;
            color: #727272;
    font-size: 14px;
        }

        .subscription-dashboard-heading {
               gap: 50px;
    flex-wrap: wrap;
    margin: 0 0 22px;
    display: flex;
    justify-content: space-between;
        }

        .subscription-dashboard-heading h1,
        .subscription-dashboard-heading h2 {
            margin: 0 0 -8px;
            font-size: 30px;
            color: #213f61;
            text-transform: capitalize;
            font-weight: 600;
            letter-spacing: 0;
        }

        .subscription-dashboard-heading p {
            margin: 10px 0 0;
            color: #627184;
            font-size: 14px;
        }
.current-plan-actions .btn{
color: #213f61;
    max-width: fit-content;
    padding: 12px 16px;
    border-radius: 0px;
    text-transform: uppercase;
    font-size: 13px;
        border: 1px solid #213f61 ;
    font-weight: 600;
    letter-spacing: 1px;
}

.current-plan-actions .btn:hover{
background: #e89145;
color: #ffffff;
border-color: #e89145 !important;
}
        .subscription-dashboard-grid {
            display: grid;
            grid-template-columns: minmax(0, 2fr) minmax(260px, .95fr);
            gap: 20px;
            align-items: stretch;
        }

        .current-plan-card,
        .payment-method-card {
            border: 1px solid #dce2e8;
            border-radius: 0px;
            background: #fff;
        }

        .current-plan-card {
            padding: 30px;
            color: #dbdbdb;
            background: #213f61;
            border-color: #213f61;
        }

        .current-plan-top {
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-size: 14px;
text-transform: uppercase;
            font-weight: 600;
        }

        .plan-status {
            border-radius: 50px;
            padding: 6px 13px;
            color: #176342;
            background: #d8f5e6;
            font-size: 14px;
        }

        .plan-status--inactive {
            color: #596675;
            background: #edf1f5;
        }

        .current-plan-main {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 20px;
            padding: 24px 0;
        }

        .current-plan-main h2 {
                margin: 0 0 2px;
    color: #fff;
    text-transform: capitalize;
    font-size: 25px;
    font-weight: 600;
        }

        .current-plan-main p {
                margin: 0px;
    margin-top: 6px;
    text-transform: uppercase;
    color: #d6e0eb;
    letter-spacing: .2px;
            font-size: 14px;
            max-width: 415px;

        }

        .current-plan-main>strong {
            flex: none;
            font-weight: 600;
            color: #fff;
            font-size: 24px;
        }

        .current-plan-main>strong small {
            font-size: 14px;
            font-weight: 400;
        }

        .current-plan-bottom {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            border-top: 1px solid #ffffff35;
            padding-top: 20px;
            font-size: 14px;
            color: #d6e0eb;
                text-transform: uppercase;
    font-weight: 500;
    letter-spacing: .5px;
        }

        .current-plan-bottom span strong {
            display: block;
            margin-top: 2px;
text-transform: uppercase;
font-weight: 600 !important;
            color: #fff;
            font-size: 15px;
        }

        .current-plan-actions {
            display: flex;
            flex-wrap: wrap;
            margin-right: auto;
            gap: 8px;
        }
.current-plan-bottom .current-plan-actions{
    margin-right:0px;
}
        .current-plan-bottom .btn {
           color: #213f61;
    max-width: fit-content;
    padding: 12px 16px;
    border-radius: 0px;
    text-transform: uppercase;
    font-size: 14px;
    font-weight: 600;
    letter-spacing: 1px;
        }
        .heder-subscr {
    max-width: 916px;
    width: 100%;
}

.account-summary .btn.btn-outline-light{
 color: #ffffff;
    max-width: fit-content;
    padding: 12px 16px;
    border-radius: 0px;
    text-transform: uppercase;
    font-size: 13px;
    font-weight: 600;
border: 1px solid #ffffff;
    letter-spacing: 1px;
}

.account-summary .btn.btn-outline-light:hover{
    background: #e89145;
    color: #ffffff;
    border-color: #e89145;
}
        .payment-method-card {
            padding: 30px;
    display: flex;
    flex-direction: column;
        }

        .payment-method-card h2 {
               margin: 0 0 25px;
    color: #213f61;
    font-size: 22px;
    text-transform: capitalize;
    font-weight: 500;
        }

        .saved-card-details {
            display: flex;
            align-items: center;
            gap: 11px;
            margin-bottom: 24px;
            min-width: 0;
        }

        .card-brand {
            display: grid;
            place-items: center;
            flex: none;
            min-width: 46px;
            height: 36px;
            padding: 0 5px;
            border: 1px solid #dce2e8;
            border-radius: 5px;
            color: #213f61;
            background: #eef3f7;
            font-size: 10px;
            font-weight: 700;
        }

.current-plan-bottom .btn:hover{
background: #e89145;
color: #ffffff;
border-color: #e89145;
}
        .saved-card-details strong,
        .saved-card-details div>span {
            display: block;
            overflow-wrap: anywhere;
        }

        .saved-card-details strong {
            color: #213f61;
            font-size: 14px;
        }

        .saved-card-details div>span {
            color: #687789;
            font-size: 12px;
        }

        .payment-method-empty { margin: 0 0 24px; color: #687789; font-size: 15px; }

        .payment-method-card .btn {
           color: #213f61;
           margin-top: auto;
    max-width: fit-content;
    padding: 12px 16px;
    border-radius: 0px;
    text-transform: uppercase;
    font-size: 13px;
    font-weight: 600;
    letter-spacing: 1px;
        }

.payment-method-card .btn:hover{
background: #e89145;
color: #ffffff;
border-color: #e89145;
}

        .billing-history-card {
            margin-top: 20px;
            overflow: hidden;
            border: 1px solid #dce2e8;
            border-radius: 0px;
            background: #fff;
        }

        .billing-history-card h2 {
                margin: 0;
    padding: 14px 20px;
    border-bottom: 1px solid #dce2e8;
    color: #213f61;
    font-size: 18px;
    text-transform: capitalize;
    font-weight: 600;
        }

        .billing-history-card table {
            width: 100%;
            border-collapse: collapse;
            font-size: 15px;
        }

        .billing-history-card th {
            padding: 14px 16px;
            background: #f6f8fa;
            color: #627184;
            text-align: left;
            font-weight: 600;
        }

        .billing-history-card td {
            padding: 14px 16px;
            border-top: 1px solid #e6eaee;
            color: #213f61;
        }

        .billing-history-card td a {
            color: #213f61;
            font-weight: 600;
            text-decoration: none;
        }

        .paid-status {
            display: inline-block;
            padding: 4px 14px;
            border-radius: 14px;
            background: #e3f3e9;
            color: #176342;
            font-size: 10px;
            font-weight: 600;
        }

        .billing-empty {
            margin: 0;
            padding: 18px 20px;
            color: #687789;
            font-size: 13px;
        }

        @media(max-width:640px) {
            .billing-history-card table {
                min-width: 650px;
            }
        }

        .account-summary>.mt-3 {
            margin-top: 12px !important;
            padding: 12px 16px;
            border: 1px solid #dce2e8;
            border-radius: 0px;
            background: #fff;
            font-size: 14px;
        }

        @media(max-width:720px) {
            .subscription-dashboard-grid {
                grid-template-columns: 1fr;
            }
.current-plan-top{
        gap: 16px;
        margin-bottom: 15px;
        align-items: flex-start;
        flex-direction: column;
}
.current-plan-bottom{
  gap: 16px;
        margin-bottom: 15px;
        align-items: flex-start;
        flex-direction: column;
}
        }

        @media(max-width:480px) {
            .current-plan-main {
                align-items: flex-start;
                flex-direction: column;
                gap: 8px;
            }

            .dashboard-tabs button {
                padding: 12px 10px;
                font-size: 13px;
            }
        }

        [hidden] {
            display: none !important;
        }

        .pricing-page {
            position: relative;
            padding: 48px 0 72px;
            background: #f5f5f5;
            color: #171d35;
            min-height: 75vh;
        }

        .pricing-heading {
            max-width: 760px;
            margin-bottom: 32px;
        }

        .pricing-heading h1 {
            font-size: clamp(32px, 4vw, 52px);
            font-weight: 750;
            letter-spacing: -1px;
            margin: 8px 0 16px;
        }

        .pricing-heading p,
        .format-description {
            color: #706762;
        }

        .pricing-heading a,
        .pricing-eyebrow {
            color: #8e2d26;
        }

        .pricing-eyebrow {
            font-size: 12px;
            text-transform: uppercase;
            font-weight: 700;
            letter-spacing: 1px;
            margin-bottom: 8px;
        }

        .pricing-section-heading {
            display: flex;
            align-items: end;
            justify-content: space-between;
            gap: 24px;
            margin-bottom: 24px;
        }

        .pricing-section-heading h2 {
                margin: 0 0 3px;
    font-size: 30px;
    font-weight: 700;
color:#213f61;
    letter-spacing: -.5px;
        }

        .pricing-section-heading>p,
        .pricing-section-heading>span {
            font-size: 14px;
            color: #666;
            margin: 0;
        }

        .selected-magazine {
            display: grid;
            grid-template-columns: 450px auto;
            gap: 16px 32px;
            border: 1px solid #d9cbc5;
            background: #ffffff;
            border-radius: 0px;
            padding: 0px;
            margin-bottom: 48px;
        }

        .selected-magazine h2 {
            font-size: 24px;
        }

        .selected-magazine p {
            margin-bottom: 8px;
        }

        .selected-magazine-action {
            align-self: center;
        }

        .selected-magazine-action .btn{
    border-radius: 0px;
    text-transform: uppercase;
    padding: 11px 16px;
    margin-top: 15px;
    letter-spacing: 1px;
    background: #213f61;
    color: #ffffff;
    border-color: #213f61;
        }

.selected-magazine-action .btn:hover{
background: #e89145;
color: #ffffff;
border-color: #e89145;
}
        .single-price {
            font-size: 28px;
            font-weight: 750;
        }

        .coverage-note {
            grid-column: 1/-1;
            font-size: 13px;
            color: #706762;
margin-top: 20px;
            border-top: 1px solid #e5dbd4;
            padding-top: 16px;
        }

        .format-tabs {
            display: inline-flex;
            flex-wrap: wrap;
            border-radius: 32px;
            background: #f1efed;
            padding: 6px;
            gap: 4px;
            margin: 4px 0 16px;
        }

        .format-tabs a {
            padding: 10px 24px;
            border-radius: 0px;
            color: #5d534d;
            text-decoration: none;
            font-weight: 600;
        }

        .format-tabs .active {
            background: #fff;
            color: #201918;
            box-shadow: 0 2px 6px #0000000c;
        }

        .format-description {
            font-size: 14px;
            min-height: 24px;
            margin-bottom: 32px;
        }

        .package-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 22px;
        }

        .package-card {
            display: flex;
            flex-direction: column;
            height: 100%;
            padding: 24px;
            border: 1px solid #dce1e8;
            border-radius: 0px;
            background: #fff;
            box-shadow: 0 8px 20px #17233a12;
            min-height: 420px;
            color: #171d35;
        }

        .package-card:hover {
            border-color: #b9c6d5;
        }

        .package-card-featured {
            position: relative;
            border: 2px solid #f58220;
            background: #fff9f0;
        }

        .package-card-featured::before {
            content: 'BEST VALUE';
            position: absolute;
            top: -13px;
            left: 50%;
            transform: translateX(-50%);
            padding: 5px 12px;
            border: 1px solid #f58220;
            border-radius: 0px;
            background: #fff0d8;
            color: #70400e;
            font-size: 10px;
            font-weight: 700;
            white-space: nowrap;
        }

        .package-badge {
            flex: 0 0 auto;
            border-radius: 0px;
            background: #ffebc9;
            color: #70400e;
            padding: 5px 10px;
            font-size: 11px;
            font-weight: 600;
        }

        .package-badge-muted {
            background: #edf1f5;
            color: #304663;
        }

        .trial-renewal {
            min-height: 42px;
            margin: 12px 0 20px;
            padding: 0;
            list-style: none;
            color: #252b3e;
            font-size: 13px;
            line-height: 1.8;
        }

        .trial-renewal li {
            position: relative;
            padding-left: 20px;
        }

        .trial-renewal li::before {
            content: '✓';
            position: absolute;
            left: 0;
            color: #16804a;
            font-weight: 700;
        }

        .package-card .btn {
            padding: 12px 16px;
            background-color: #213f61;
            border-radius: 0px;
            text-transform: none;
        }

        .package-card .btn:hover {
            /* padding: 12px 16px; */
            border-color: #e88939;
            background-color: #e88939;
            border-radius: 0px;
        }

        .package-format-tabs {
            display: flex;
            margin-top: auto;
            background: #f0f2f5;
            padding: 4px;
            border: 1px solid #dfe3e9;
            border-radius: 0px;
            gap: 4px;
            margin: 4px 0 8px;
        }

        .package-format-tabs button {
            flex: 1;
            min-width: 0;
            padding: 10px 4px;
            border: 1px solid transparent;
            border-radius: 0px;
            background: transparent;
            color: #213f61;
            font-size: 14px;
            font-weight: 600;
            text-align: center;
            cursor: pointer;
        }

        .package-format-tabs button[aria-selected="true"] {
            background: #fff;
            border-color: #e2e6ec;
            color: #213f61;
            box-shadow: 0 2px 5px #00000008;
        }

        .package-format-tabs button:focus-visible {
            outline: 2px solid #e89145;
            outline-offset: 2px;
        }

        .package-format-panel {
            flex: 1;
            display: flex;
            flex-direction: column;
        }

        .package-card.current {
            background: #fff9f0;
        }

        .package-card-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 16px;
        }

        .package-card h3 {
            text-transform: uppercase;
            font-size: 21px;
            font-weight: 700;
            letter-spacing: -.3px;
            margin: 0;
        }

        .package-description {
            color: #706762;
            min-height: 48px;
            font-size: 14px;
        }

        .package-price {
            font-size: 40px;
            font-weight: 700;
            letter-spacing: -1.5px;
            margin: 20px 0 0;
        }

        .package-price span {
            font-size: 18px;
            letter-spacing: 0;
            font-weight: 600;
        }

        .package-duration {
            color: #706762;
            border-bottom: 1px solid #e1e5eb;
            padding-bottom: 16px;
            margin-bottom: 14px;
            font-size: 13px;
        }

        .format-label {
            font-size: 0;
            margin: 0;
        }

        .package-card ul {
            padding-left: 0;
            list-style: none;
            line-height: 1.8;
            color: #252b3e;
            margin-bottom: 20px;
        }

        .package-coverage {
            font-size: 13px;
            line-height: 1.6;
        }

        .package-select {
            margin-top: auto;
            padding-top: 10px;
        }

        .package-select .btn {
            padding: 12px 20px;
            font-size: 14px;
            border-radius: 6px;
            font-weight: 600;
        }

        /* Plan cards */
        .pricing-subtitle {
            color: #737d88;
            margin: 4px 0 0;
            font-size: 14px;
        }

        .plan-selector {
            background: #fff;
            padding: clamp(20px, 4vw, 36px);
            border: 1px solid #e1e5e8;
            border-radius: 0px;
        }
.plan-selector p {
    max-width: 640px;
    font-size: 14px;
    color: #3d4f5f;
    margin-top: 3px;
}

        .subscription-layout {
            display: grid;
            grid-template-columns: minmax(220px, 280px) minmax(0, 1fr);
            gap: 32px;
            align-items: start;
        }

        .subscription-aside {
            min-width: 0;
        }

        .subscription-cover {
            display: block;
            width: 100%;
            /* height: 350px; */
            box-shadow: 0 8px 22px rgba(28, 47, 67, .12);
            object-fit: cover;
            background-size: cover;
        }

        .subscription-benefits {
            margin-top: 22px;
            padding: 24px;
            background: #f0ede8;
        }

        .subscription-benefits h3 {
                font-size: 20px;
    font-weight: 600;
   /*  letter-spacing: 1px; */
    text-transform: capitalize;
    margin: 0 0 24px;
    color: #213f61;
        }

        .subscription-benefit {
            display: flex;
            align-items: flex-start;
            gap: 12px;
            margin-top: 20px;
            color: #213f61;
        }

        .subscription-benefit i {
            width: 18px;
            padding-top: 3px;
            text-align: center;
        }

        .subscription-benefit strong {
            display: block;
            color: #213f61;
text-transform: capitalize;
font-weight: 600;
                font-size: 16px;
    letter-spacing: -.2px;
        }

        .subscription-benefit p {
            margin: 5px 0 0;
            font-size: 14px;
            line-height: 1.5;
            color: #5e6872;
        }

        .subscription-main {
            min-width: 0;
        }

        .founders-intro {
            margin-top: 20px;
            padding: 26px 30px;
            border-radius: 0px;
            background: #213f61;
            color: #fff;
        }

        .founders-intro h3 {
            font-size: 24px;
            color: #fff;
            margin: 0 0 9px;
        }

        .founders-intro p {
            margin: 0 0 10px;
        }

        .founders-eyebrow {
            text-transform: uppercase;
            letter-spacing: .12em;
            font-size: 11px;
            font-weight: 700;
            color: #f3b47d;
        }

        .founders-price {
            font-size: 17px;
        }

        .founders-price strong {
            font-size: 23px;
        }

        .founders-price span {
            color: #c5d0dc;
            padding: 0 8px;
            font-size: 13px;
        }

        .founders-note {
            color: #d1dae3;
            font-size: 13px;
        }

        .founders-periods {
            border: 0;
            padding: 0;
            margin: 14px 0 16px;
        }

        .founders-periods legend {
            float: none;
            width: auto;
            font-size: 16px;
            margin-bottom: 8px;
        }

        .founders-periods label {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 16px;
            margin: 0 10px 8px 0;
            border: 1px solid #aebfd0;
            border-radius: 6px;
            cursor: pointer;
        }

        .founders-periods label:has(input:checked) {
            background: #fff;
            color: #213f61;
            border-color: #fff;
        }

        .founders-periods input {
            accent-color: #e89145;
        }

        @media(max-width:767px) {
            .subscription-layout {
                grid-template-columns: 1fr;
            }

            .subscription-aside {
                display: grid;
                grid-template-columns: minmax(120px, 180px) minmax(0, 1fr);
                gap: 16px;
            }

            /* .subscription-cover {
                height: 225px;
            } */

            .subscription-benefits {
                margin-top: 0;
                padding: 18px;
            }
        }

        @media(max-width:480px) {
            .subscription-aside {
                grid-template-columns: 1fr;
            }

            /* .subscription-cover {
                max-width: 200px;
                height: 250px;
            } */
        }

        .plan-selector h3 {
                color: #213f61;
    font-size: 30px;
    text-transform: capitalize;
    font-weight: 600;
    margin: 0 0 10px;
      letter-spacing: -.2px;
        }

.plan-selector p.text-muted{
max-width: 659px;
color: #5e6872 !important;
margin-bottom: 20px;
font-size: 16px;

}
        .selector-format-fieldset {
            border: 0;
            padding: 0;
            margin: 0 0 30px;
            min-width: 0;
        }

        .selector-format-fieldset legend {
                float: none;
    width: auto;
    font-size: 20px;
    color: #213f61;
    text-transform: none;
    font-weight: 600;
    margin-bottom: 10px;
        }

        .selector-formats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 12px;
        }

        .selector-format,
        .selector-choice {
            border: 1px solid #d9dfe4;
            border-radius: 0px;
            background: #fff;
        }

        .selector-format {
            display: flex;
            align-items: flex-start;
            gap: 8px;
            padding: 20px;
            cursor: pointer;
            margin: 0;
        }

        .selector-format:has(input:checked),
        .selector-choice.is-selected {
            border-color: #d87931;
            background: #fff8f2;
        }

        .selector-format input,
        .selector-choice input {
            accent-color: #c56a28;
            margin-top: 8px;
            flex: none;
        }

        .selector-format strong,
        .selector-format small {
            display: block;
        }

        .selector-format strong {
            font-size: 20px;
font-weight: 600;
            color: #213f61;
        }

        .selector-format small {
            color: #697580;
            margin-top: 3px;
        }

        .selector-periods h4 {
                font-size: 21px;
    color: #213f61;
    text-transform: none;
    font-weight: 600;
    margin: 0 0 12px;
        }

        .selector-choice {
            margin-bottom: 12px;
        }

        .selector-choice-label {
            display: flex;
            gap: 8px;
            align-items: flex-start;
            padding: 18px 20px;
            margin: 0;
            cursor: pointer;
        }

        .selector-choice-name {
                flex: 1;
    color: #213f61;
    font-size: 19px;
    font-weight: 600;
        }

        .selector-choice-name small {
            display: block;
            color: #697580;
            font-size: 14px;
            font-weight: 400;
               text-transform: capitalize;
        }

        .selector-choice-price {
                color: #213f61;
    font-weight: 600;
    white-space: nowrap;
        font-size: 23px !important;
    letter-spacing: -.2px;

        }

        .selector-choice-price small {
            font-size: 0.7em;
        }

        .selector-details {
            border-top: 1px solid #e6e1dc;
            padding: 16px 20px 30px 49px;
        }
.selector-details p {
    padding: 10px;
    max-width: fit-content;
    border: 1px solid #213f618c;
}
        .selector-details .btn {
               border-radius: 0px;
    font-size: 14px;
    font-weight: 600;
    text-transform: uppercase;
    padding: 12px 16px;
    letter-spacing: 1px;
    background: #213f61;
    border-color: #213f61;
        }
.selector-details .btn:hover{
    background: #e89145;
    color: #ffffff;
    border-color: #e89145;
}
        .trial-plans {
            margin-top: 24px;
            max-width: 600px;
        }

        @media(max-width:640px) {
            .selector-formats {
                grid-template-columns: 1fr;
            }

            .selector-choice-label {
                flex-wrap: wrap;
            }

            .selector-choice-price {
                margin-left: 27px;
width:100%;
            }

            .selector-details {
                padding-left: 20px;
            }
        }

        .package-grid {
            align-items: stretch;
        }

        .package-card {
            position: relative;
            border: 1px solid #e4e9ed;
            border-radius: 10px;
            padding: 24px;
            color: #18243b;
            box-shadow: 0 8px 24px rgba(28, 47, 67, .08);
        }

        .package-card--annual {
            background: #fffaf0;
            border: 2px solid #e7a35b;
        }

        .package-card-header {
            margin-bottom: 18px;
            align-items: center;
        }

        .package-card h3 {
            font-size: 20px;
            font-weight: 700;
            letter-spacing: 0;
            text-transform: none;
        }

        .package-badge {
            flex: none;
            border-radius: 20px;
            padding: 4px 9px;
            background: #eff3f7;
            color: #375371;
            font-size: 10px;
            white-space: nowrap;
        }

        .package-card--annual .package-badge {
            background: #fbe7c5;
            color: #87511a;
        }

        .package-format-tabs {
            margin: 0 0 14px;
            border: 1px solid #e0e6eb;
            border-radius: 8px;
            background: #f3f6f8;
            padding: 3px;
        }

        .package-card--annual .package-format-tabs {
            background: #fff4e3;
            border-color: #efddbf;
        }

        .package-format-tabs button {
            border-radius: 6px;
            padding: 10px 4px;
        }

        .package-format-tabs button span {
            font-size: 11px;
            font-weight: 700;
            color: #18243b;
        }

        .package-format-tabs button[aria-selected="true"] {
            border-color: #e0e6eb;
            box-shadow: 0 2px 5px #00000010;
        }

        .package-price {
            color: #18243b;
            font-size: 36px;
            font-weight: 700;
            line-height: 1.1;
            margin: 14px 0 4px;
        }

        .package-price small {
            font-size: 15px;
            font-weight: 700;
        }

        .package-duration {
            color: #7b848b;
            font-size: 13px;
            padding: 0 0 12px;
            margin: 0 0 14px;
            border-bottom: 1px solid #e4e9ed;
        }

        .package-card--trial .package-duration {
            border: 0;
            margin-bottom: 12px;
            padding-bottom: 0;
        }

        .trial-billing-note {
            color: #697580;
            font-size: 13px;
            padding-bottom: 14px;
            border-bottom: 1px solid #e4e9ed;
        }

        .plan-rich-description {
            font-size: 13px;
             color: #4f575f;

            line-height: 1.5;
            margin-bottom: 14px;
        }

        .trial-badge, .plan-indicator { display: inline-block; margin-left: 8px; padding: 3px 8px; border-radius: 0px; font-size: 15px; font-weight: 600; vertical-align: middle; }
        .trial-badge { color: #213f61; background: #eaf0f6; border: 1px solid #cbd8e4; }
        .plan-indicator { color: #ffffff; background: #223f61; border: 1px solid #b5d9c0; }

        .plan-rich-description p {
            margin: 0 0 8px;
    font-size: 15px;
        }
        .plan-rich-description > p { position: relative; padding-left: 18px; }
        .plan-rich-description > p::before { content: '\2022'; position: absolute; left: 0; color: #213f61; font-weight: 700; }

        .plan-rich-description ul, .plan-rich-description ol {
            list-style: none;
            padding: 0;
            margin: 0 0 12px;
            line-height: 1.5;
            color: inherit;
        }
@media (max-width:450px){
.selector-choice-name small{
margin-top:10px;
}
}
        .plan-rich-description ul li, .plan-rich-description ol li {
            position: relative;
font-size: 15px;
            padding-left: 18px;
            margin: 7px 0;
        }

        .plan-rich-description ul li::before, .plan-rich-description ol li::before {
            content: '\2022';
            position: absolute;
            left: 0;
            color: #213f61;
            font-weight: 700;
        }

        .package-card .btn {
            text-transform: none;
            border-radius: 6px;
        }

        .package-card--trial form {
            display: flex;
            flex-direction: column;
            flex: 1;
        }

        .package-card--trial form .btn {
            margin-top: auto;
            background: #fff;
            border: 1px solid #213f61;
            color: #213f61;
        }

        .package-card--trial form .btn:hover {
            color: #fff;
            background: #213f61;
        }

        .pricing-empty {
            padding: 32px 0;
        }

        #memberships {
            scroll-margin-top: 32px;
            margin-bottom: 48px;
        }

        @media (prefers-reduced-motion: no-preference) {
            html {
                scroll-behavior: smooth;
            }
        }

        .single-magazine-section {
            scroll-margin-top: 32px;
        }

        .magazine-grid {
               display: flex;
    flex-wrap: wrap;
            gap: 20px;
        }

.card-body.d-flex.flex-column h3 {
    font-weight: 500 !important;
    font-size: 22px;
    color: #000000;
    line-height: 1.4;
    letter-spacing: -.2px;
}

.card-body.d-flex.flex-column .btn{
    text-transform: uppercase;
    display: inline-flex;
    /* flex: 1 1 130px; */
    align-items: center;
    justify-content: center;
    gap: 7px;
    padding: 10px 10px;
    min-height: 42px;
    border: 1px solid #243f63;
    border-radius: 0px;
    color: #243f63;
    background: #fff;
    font-size: 14px;
    font-weight: 600;
    text-align: center;
    text-decoration: none;
}

.card-body.d-flex.flex-column .btn:hover{
background: #e89145 !important;
border-color: #e89145 !important;
color: #ffffff !important;
}
        .single-magazine-card {
            display: flex;
            justify-content: end;
            flex-direction: column;
            gap: 8px;
            border: 1px solid #e6e1dc;
            border-radius: 0px;
            padding: 24px;
            background: #fff;
        }

        .library-cover {
            margin-bottom: 0px;
            width: 100%;
            max-width: 240px;
            /* aspect-ratio: 4 / 4; */
            object-fit: cover;
            border-radius: 0px;
            /* height: 400px; */
            max-width: 100%;
        }

        .single-magazine-card h3 {
            font-weight: 500 !important;
            font-size: 22px;
            color: #000000;
            margin-bottom: 0px;
            line-height: 1.4;
            letter-spacing: -.2px;
        }

        .single-magazine-card .btn {
            text-transform: uppercase;
            display: inline-flex;
            /* flex: 1 1 130px; */
            align-items: center;
            justify-content: center;
            gap: 7px;
            padding: 12px 10px;
            min-height: 42px;
            border: 1px solid #243f63;
            border-radius: 0px;
            color: #fff;
            background: #243f63;
            font-size: 14px;
            font-weight: 600;
            text-align: center;
            text-decoration: none;

        }

        .single-magazine-card .btn:hover {
            background: #e89145 !important;
            border-color: #e89145 !important;
            color: #ffffff !important;
        }

        .single-magazine-card p {
            font-size: 14px;
            color: #706762;
            margin-bottom: 0px;
            /* flex: 1; */
        }

        /* Purchased magazine rows */
        #panel-purchases {
            color: #202b42;
        }

        .purchased-heading {
            margin: 26px 0 20px;
        }

        .purchased-heading h2 {
            margin: 0 0 4px;
            color: #213f61;
            font-size: 25px;
            font-weight: 700;
            text-transform: lowercase;
        }

        .purchased-heading p {
            margin: 0;
            color: #5e6e82;
            font-size: 14px;
        }

        .library-progress { width: 100%; }
        .library-progress p { margin: 0 0 5px; color: #213f61; }
        .library-progress-track { height: 5px; background: #e0e4e8; border-radius: 0; overflow: hidden; margin: 6px 0; }
        .library-progress-track span { display: block; height: 100%; background: #213f61; }
        .dashboard-empty { width: 100%; padding: 60px 20px; text-align: center; background: #fff; border: 1px solid #ebdfda; box-shadow: 0 10px 35px rgba(66, 37, 30, .05); }
        .dashboard-empty-icon { display: inline-flex; align-items: center; justify-content: center; width: 52px; height: 52px; border-radius: 50%; background: #fff4e8; color: #e89145; font-size: 1.25rem; margin-bottom: 16px; }
        .dashboard-empty h3 { font-size: 18px; color: #213f61; font-weight: 600; text-transform: capitalize; }
        .dashboard-empty p { color: #627184; font-size: 16px; margin: 0; }

        .purchased-list {
            display: grid;
            gap: 18px;
        }

        .purchased-card {
            display: grid;
            grid-template-columns: minmax(180px, 276px) minmax(0, 1fr);
            gap: 20px;
            padding: 10px;
            border: 1px solid #dce1e6;
            background: #fff;
            box-shadow: 0 5px 16px rgba(26, 42, 58, .08);
        }

        .purchased-cover {
            display: block;
            width: 100%;
            height: 356px;
            object-fit: cover;
            background: #f2f3f5;
        }

        .purchased-cover--empty {
            display: grid;
            place-items: center;
            color: #213f61;
            font-size: 24px;
            font-weight: 700;
        }

        .purchased-card-content {
            display: flex;
            min-width: 0;
            flex-direction: column;
            align-items: flex-start;
            padding: 25px 20px 16px 0;
        }

        .purchased-format {
            display: inline-block;
            margin-bottom: 12px;
            padding: 4px 10px;
            border: 1px solid #e0e6eb;
            border-radius: 20px;
            color: #385676;
            background: #f6f8fa;
            font-size: 10px;
            line-height: 1.2;
            text-transform: uppercase;
        }

        .purchased-card-content h3 {
            margin: 0 0 5px;
            color: #19243c;
            font-size: 20px;
            font-weight: 700;
            line-height: 1.3;
        }

        .purchased-meta,
        .purchased-description,
        .purchased-delivery {
            color: #303a4b;
            font-size: 12px;
            line-height: 1.5;
        }

        .purchased-meta { margin: 0 0 16px; }
        .purchased-meta span { padding: 0 4px; }

        .purchased-description {
            width: 100%;
            margin: 0;
            padding-top: 12px;
            border-top: 1px solid #e3e6e9;
        }

        .purchased-delivery {
            margin: 12px 0 0;
            color: #5e6e82;
        }

        .purchased-actions {
            display: flex;
            justify-content: flex-end;
            gap: 8px;
            width: 100%;
            margin-top: auto;
            padding-top: 18px;
        }

        .purchased-button {
            display: inline-flex;
            min-height: 36px;
            align-items: center;
            justify-content: center;
            padding: 8px 16px;
            border: 1px solid #213f61;
            border-radius: 3px;
            font-size: 11px;
            font-weight: 600;
            text-decoration: none;
        }

        .purchased-button--primary { color: #fff; background: #213f61; }
        .purchased-button--secondary { color: #4b5159; border-color: #d8dde2; background: #fff; }
        .purchased-button:hover { color: #fff; border-color: #e89145; background: #e89145; }
        .purchased-access-note { margin-right: auto; align-self: center; color: #6d7783; font-size: 12px; }
        /* .purchased-empty { padding: 24px 0; } */

        @media(max-width:700px) {
            .purchased-card { grid-template-columns: minmax(95px, 34%) minmax(0, 1fr); gap: 14px; }
            .purchased-cover { height: 230px; }
            .purchased-card-content { padding: 10px 8px 8px 0; }
            .purchased-card-content h3 { font-size: 16px; }
            .purchased-meta { margin-bottom: 10px; }
            .purchased-actions { justify-content: flex-start; flex-wrap: wrap; }
        }

        @media(max-width:420px) {
            .purchased-card { grid-template-columns: 1fr; }
            .purchased-cover { height: auto; max-height: 390px; aspect-ratio: 3 / 4; }
            .purchased-card-content { padding: 6px 8px 8px; }
        }

        #delivery-dialog {
            width: min(95vw, 720px);
            max-height: 90vh;
            overflow-y: auto;
            border: 0;
            border-radius: 0px;
            padding: 28px;
        }

        #delivery-dialog::backdrop {
            background: #0008;
        }

        #delivery-dialog h2 {
            font-size: 24px;
      text-transform: capitalize;
            margin: 0 0 10px;
color: #213f61;
font-weight: 600;
        }
label.d-block.mb-2 {
    font-size: 14px;
    font-weight: 400;
    margin: 20px 0;
}
.form-control {
    margin-top: 6px;
}
        .delivery-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px 16px; }
        .delivery-grid label { font-size: 14px; font-weight: 400; min-width: 0; }
        .delivery-grid .delivery-full { grid-column: 1 / -1; }
        @media (max-width: 480px) { .delivery-grid { grid-template-columns: 1fr; } .delivery-grid .delivery-full { grid-column: auto; } }
form#delivery-form p {
    /* font-size: 16px; */
    margin-bottom: 16px;
}
form#delivery-form .btn {
        color: white;
    padding: 12px 16px;
    border-radius: 0px;
    text-transform: uppercase;
    font-size: 13px;
    font-weight: 400;
    letter-spacing: 1px;
    max-width: fit-content;
    border-color: #1e3a5f;
    background-color: #1e3a5f;
margin-top: 20px;
}
form#delivery-form .btn:hover {
    border-color: #e89145;
    background-color: #e89145;
}


        @media(max-width:991px) {

            .package-grid,
            .magazine-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media(max-width:640px) {
            .pricing-page {
                padding: 28px 0 48px;
            }
            .package-grid,
            .magazine-grid,
            .selected-magazine {
                grid-template-columns: 1fr;
            }

            .pricing-section-heading {
                align-items: start;
                flex-direction: column;
                gap: 12px;
            }

            .package-card {
                padding: 24px;
            }

            .format-tabs a {
                padding: 10px 16px;
            }
        }

label.d-block.mb-3 {
    font-size: 14px;
    display: flex !important;
    align-items: flex-start;
    color: #3d4f5f;
    margin-left: 0px;
    max-width: 630px;
}
label.d-block.mb-3 input {
    margin-right: 8px;
margin-top: 4px;
}
    </style>
@endpush
