@php
    $current = auth()->user()?->hasCurrentPackage($plan->id, $type);
    $hasCurrentInFormat = auth()->check() && $paidPlans->contains(fn($candidate) => array_key_exists($type, $candidate->prices()) && auth()->user()->hasCurrentPackage($candidate->id, $type));
    $durationLabel = $plan->duration . ' ' . \Illuminate\Support\Str::plural(rtrim($plan->duration_type, 's'), (int) $plan->duration);
    $pricePeriodLabel = (int) $plan->duration === 1 ? ($plan->duration_type === 'years' ? 'yr' : rtrim($plan->duration_type, 's')) : $durationLabel;
    $recurringActive = isset($magazineEnrollment) && (($magazineEnrollment->stripe_subscription_id && in_array($magazineEnrollment->status, ['trialing', 'active', 'past_due', 'canceled']))
        || ($magazineEnrollment->status === 'prepaid' && $magazineEnrollment->starts_at?->lte(now()) && $magazineEnrollment->period_ends_at?->isFuture()));
    $otherCheckoutPending = isset($magazineEnrollment) && $magazineEnrollment->status === 'pending' && ((int) $magazineEnrollment->plan_id !== (int) $plan->id || $magazineEnrollment->delivery_type !== $type);
    $foundersInProgress = isset($foundersEnrollment) && (!$foundersEnrollment->cancel_requested || $foundersEnrollment->period_ends_at?->isFuture());
    $targetInterval = ((int) $plan->duration === 1 && $plan->duration_type === 'months') ? 'month' : (((int) $plan->duration === 1 && $plan->duration_type === 'years') ? 'year' : null);
    $isScheduledTarget = $prepaidMagazineChange && $prepaidMagazineChange->status === 'scheduled'
        && (int) $prepaidMagazineChange->target_plan_id === (int) $plan->id
        && ($prepaidMagazineChange->target_delivery_type ?? 'both') === $type
        && $prepaidMagazineChange->starts_at?->isFuture();
    $sameTrialPlan = $upgradeSource && $upgradeSource->kind === 'magazine' && (int) $upgradeSource->plan_id === (int) $plan->id && $upgradeSource->delivery_type === $type && $upgradeSource->interval === $targetInterval;
    $canUpgradeTrial = $trialUpgradeAvailable && $targetInterval && !$sameTrialPlan
        && ($upgradeSource->interval === 'month' || ($targetInterval === 'year' && (int) round((float) $price * 100) > $upgradeSource->amount_minor && \App\Support\SubscriptionUpgradeRules::allowsAnnualTarget($upgradeSource, 'magazine', $type)));
    $needsTrialDeliveryAddress = $type === 'both' && (($upgradeSource?->delivery_type ?? null) !== 'both' || !$upgradeSource?->delivery_address);
    $trialUpgradeRenewal = $canUpgradeTrial ? \App\Support\RecurringBillingSchedule::forStart(\Carbon\CarbonImmutable::instance($upgradeSource->starts_at), $targetInterval)['first_renewal'] : null;
@endphp
<article class="selector-choice" id="package-{{ $plan->id }}-{{ $type }}">
    <label class="selector-choice-label">
        <input type="radio" name="plan_period_{{ $type }}" value="{{ $plan->id }}" @checked($current || (!$hasCurrentInFormat && $loop->first))>
        <span class="selector-choice-name">{{ $plan->offering_key ? ($plan->duration_type === 'months' ? 'Monthly subscription' : 'Annual Subscription') : $plan->name }} @if($current)<span class="plan-indicator">Active</span>@elseif($isScheduledTarget)<span class="plan-indicator">Scheduled</span>@elseif($trialEligible && !$recurringActive && !$foundersInProgress)<span class="trial-badge">7-day trial</span>@endif<small>{{ $plan->offering_key ? $plan->name : $durationLabel }}</small></span>
        <span class="selector-choice-price">{{ strtoupper(config('services.stripe.currency', 'usd')) }} {{ number_format((float) $price, 2) }} <small>/ {{ $pricePeriodLabel }}</small></span>
    </label>
    <div class="selector-details">
        <div class="plan-rich-description">{!! \App\Support\PlanDescription::render($plan->formatContent($type)['description']) !!}</div>
        @auth
            @if($current)
                <button class="btn btn-dark" type="button" disabled>Current Plan</button>
            @elseif($canUpgradeTrial)
                <form method="POST" action="{{ route('user.recurring-upgrade.trial', $upgradeSource) }}" @if($needsTrialDeliveryAddress) onsubmit="return openDeliveryDialog(this)" @endif>
                    @csrf
                    <input type="hidden" name="plan_id" value="{{ $plan->id }}">
                    <input type="hidden" name="delivery_type" value="{{ $type }}">
                    <input type="hidden" name="expected_amount_minor" value="{{ (int) round((float) $price * 100) }}">
                    <label class="d-block mb-3"><input type="checkbox" name="accept_recurring_billing" value="1" required> I agree to pay {{ strtoupper($upgradeSource->currency) }} {{ number_format((float) $price, 2) }} today and authorize automatic {{ $targetInterval === 'year' ? 'annual' : 'monthly' }} renewals beginning on {{ $trialUpgradeRenewal->format('F j, Y') }}, until I cancel my subscription.</label>
                    <button class="btn btn-dark" type="submit">Upgrade plan</button>
                </form>
            @elseif($paidTrialUpgrade)
                <p>Your trial upgrade is being processed. Review its status above before choosing another plan.</p>
            @elseif($prepaidMagazineChange)
                @if($prepaidMagazineChange->status === 'pending' && (int) $prepaidMagazineChange->target_plan_id === (int) $plan->id && ($prepaidMagazineChange->target_delivery_type ?? 'both') === $type)
                    <p>Your checkout is pending. The new plan starts on {{ $prepaidMagazineChange->starts_at->format('d M Y') }} after your current period ends.</p>
                    <form method="POST" action="{{ route('user.magazine.prepaid.start', $upgradeSource) }}" data-confirm-upgrade @if($type === 'both') onsubmit="return openDeliveryDialog(this)" @endif>
                        @csrf
                        <input type="hidden" name="target_plan_id" value="{{ $plan->id }}">
                        <input type="hidden" name="target_delivery_type" value="{{ $type }}">
                        <input type="hidden" name="consented_amount" value="{{ $prepaidMagazineChange->amount_minor }}">
                        <label class="d-block mb-3"><input type="checkbox" name="accept_recurring" value="1" required> I agree to pay {{ strtoupper($prepaidMagazineChange->currency) }} {{ number_format($prepaidMagazineChange->amount_minor / 100, 2) }} now and to automatic renewal until I cancel.</label>
                        <button class="btn btn-dark" type="submit">Continue checkout</button>
                    </form>
                @elseif($isScheduledTarget)
                    <p>Your new plan is paid and will start on {{ $prepaidMagazineChange->starts_at->format('F j, Y') }}, after your current plan ends.</p>
                @endif
            @elseif($prepaidFoundersChange || $scheduledFoundersChange)
            @elseif($annualMagazineUpgrade && $annualMagazineUpgrade->status === 'paid')
                <p>Your annual upgrade payment has been received and the change is being processed.</p>
            @elseif($annualMagazineUpgrade && $annualMagazineUpgrade->status === 'pending')
                <p>Complete or cancel your pending annual upgrade before choosing another plan.</p>
            @elseif($paidUpgradeAvailable && !$annualMagazineUpgrade && !$prepaidMagazineChange && !$prepaidFoundersChange && !$scheduledFoundersChange
                && $targetInterval && !$sameTrialPlan && $upgradeSource->interval === 'month')
                <!-- <p>Pay the full {{ $targetInterval === 'year' ? 'annual' : 'monthly' }} price now. The new plan starts on {{ $upgradeSource->period_ends_at->format('d M Y') }}, after your current paid period ends.</p> -->
                <form method="POST" action="{{ route('user.magazine.prepaid.start', $upgradeSource) }}" data-confirm-upgrade @if($type === 'both') onsubmit="return openDeliveryDialog(this)" @endif>
                    @csrf
                    <input type="hidden" name="target_plan_id" value="{{ $plan->id }}">
                    <input type="hidden" name="target_delivery_type" value="{{ $type }}">
                    <input type="hidden" name="consented_amount" value="{{ (int) round((float) $price * 100) }}">
                    <label class="d-block mb-3"><input type="checkbox" name="accept_recurring" value="1" required> I agree to pay {{ strtoupper($upgradeSource->currency) }} {{ number_format((float) $price, 2) }} now and to automatic {{ $targetInterval === 'year' ? 'annual' : 'monthly' }} renewal after the new plan starts until I cancel.</label>
                    <button class="btn btn-dark" type="submit">Upgrade plan</button>
                </form>
            @elseif($paidUpgradeAvailable && !$annualMagazineUpgrade && !$prepaidMagazineChange && !$prepaidFoundersChange && !$scheduledFoundersChange
                && $upgradeSource->interval === 'year' && $upgradeSource->status !== 'past_due' && $upgradeSource->starts_at && $targetInterval === 'year'
                && !$sameTrialPlan && (int) round((float) $price * 100) > $upgradeSource->amount_minor && \App\Support\SubscriptionUpgradeRules::allowsAnnualTarget($upgradeSource, 'magazine', $type))
                <p>Your new plan starts after payment. Review the prorated difference for the rest of your current period.</p>
                <form method="POST" action="{{ route('user.magazine.annual-upgrade.prepare', $upgradeSource) }}" data-confirm-upgrade @if($type === 'both') onsubmit="return openDeliveryDialog(this)" @endif>
                    @csrf
                    <input type="hidden" name="target_kind" value="magazine">
                    <input type="hidden" name="target_type" value="{{ $type }}">
                    <input type="hidden" name="target_plan_id" value="{{ $plan->id }}">
                    <input type="hidden" name="consented_amount" value="{{ (int) round((float) $price * 100) }}">
                    <button class="btn btn-dark" type="submit">Upgrade</button>
                </form>
            @elseif($foundersInProgress)
                <p>@if($foundersEnrollment->status === 'trialing' && $foundersEnrollment->trial_ends_at?->lte(now()->addMinutes(95))) This trial is close to ending; please choose a plan after it ends or after canceling it. @elseif($foundersEnrollment->interval === 'year') Annual plans can change only to a higher-priced annual plan. @else This change is unavailable close to the end of the current period. You can choose a plan after it ends. @endif</p>
            @elseif($recurringActive)
                <p>@if($magazineEnrollment->status === 'trialing' && $magazineEnrollment->trial_ends_at?->lte(now()->addMinutes(95))) This trial is close to ending; please choose a plan after it ends or after canceling it. @elseif($magazineEnrollment->interval === 'year') Annual plans can change only to a higher-priced annual plan. @else This change is unavailable close to the end of the current period. You can choose a plan after it ends. @endif</p>
            @elseif($otherCheckoutPending)
                <p>Cancel your pending checkout above before choosing a different plan.</p>
            @else
                <form method="POST" action="{{ route('user.subscribe', $plan) }}" @if($type === 'both') onsubmit="return openDeliveryDialog(this)" @endif>
                    @csrf
                    <input type="hidden" name="delivery_type" value="{{ $type }}">
                    <label class="d-block mb-3"><input type="checkbox" name="accept_recurring_billing" value="1" required> @if($trialEligible) I agree to pay {{ strtoupper(config('services.stripe.currency', 'usd')) }} {{ number_format((float) $price, 2) }} after my seven-day free trial and authorize automatic {{ $targetInterval === 'year' ? 'annual' : 'monthly' }} renewals beginning on {{ ($targetInterval === 'year' ? now()->addYearNoOverflow() : now()->addMonthNoOverflow())->format('F j, Y') }}, until I cancel my subscription. @else I agree to pay {{ strtoupper(config('services.stripe.currency', 'usd')) }} {{ number_format((float) $price, 2) }} today and authorize automatic {{ $targetInterval === 'year' ? 'annual' : 'monthly' }} renewals beginning on {{ ($targetInterval === 'year' ? now()->addYearNoOverflow() : now()->addMonthNoOverflow())->format('F j, Y') }}, until I cancel my subscription. @endif</label>
                    <button class="btn btn-dark" type="submit">{{ $targetInterval === 'year' ? 'Get annually' : 'Get monthly' }}</button>
                </form>
            @endif
        @else
            <a class="btn btn-dark" href="{{ route('register') }}">Sign up</a>
        @endauth
    </div>
</article>
