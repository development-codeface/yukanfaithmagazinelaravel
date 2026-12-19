@php
    $current = auth()->user()?->hasCurrentPackage($plan->id, $type);
    $durationLabel = $plan->duration . ' ' . \Illuminate\Support\Str::plural(rtrim($plan->duration_type, 's'), (int) $plan->duration);
    $pricePeriodLabel = (int) $plan->duration === 1 ? rtrim($plan->duration_type, 's') : $durationLabel;
    $recurringActive = isset($magazineEnrollment) && (($magazineEnrollment->stripe_subscription_id && in_array($magazineEnrollment->status, ['trialing', 'active', 'past_due', 'canceled']))
        || ($magazineEnrollment->status === 'prepaid' && $magazineEnrollment->starts_at?->lte(now()) && $magazineEnrollment->period_ends_at?->isFuture()));
    $otherCheckoutPending = isset($magazineEnrollment) && $magazineEnrollment->status === 'pending' && ((int) $magazineEnrollment->plan_id !== (int) $plan->id || $magazineEnrollment->delivery_type !== $type);
    $foundersInProgress = isset($foundersEnrollment) && (!$foundersEnrollment->cancel_requested || $foundersEnrollment->period_ends_at?->isFuture());
    $targetInterval = ((int) $plan->duration === 1 && $plan->duration_type === 'months') ? 'month' : (((int) $plan->duration === 1 && $plan->duration_type === 'years') ? 'year' : null);
    $canUpgradeTrial = !$paidTrialUpgrade && $recurringActive && $magazineEnrollment->status === 'trialing' && !$magazineEnrollment->cancel_requested
        && $magazineEnrollment->stripe_schedule_id && $magazineEnrollment->starts_at && $magazineEnrollment->trial_ends_at?->isFuture() && $targetInterval
        && !\App\Models\RecurringPayment::where('recurring_enrollment_id', $magazineEnrollment->id)->where('amount_minor', '>', 0)->exists()
        && (($magazineEnrollment->interval === 'month' && (($magazineEnrollment->delivery_type === 'digital'
                && ($targetInterval === 'year' || ($targetInterval === 'month' && $type === 'both' && (int) round((float) $price * 100) > $magazineEnrollment->amount_minor)))
            || ($magazineEnrollment->delivery_type === 'both' && $type === 'both' && $targetInterval === 'year')))
            || ($magazineEnrollment->interval === 'year' && $magazineEnrollment->delivery_type === 'digital'
                && $targetInterval === 'year' && $type === 'both' && (int) round((float) $price * 100) > $magazineEnrollment->amount_minor));
    $needsTrialDeliveryAddress = $type === 'both' && (($magazineEnrollment?->delivery_type ?? null) !== 'both' || !$magazineEnrollment?->delivery_address);
    $trialUpgradeRenewal = $canUpgradeTrial ? \App\Support\RecurringBillingSchedule::forStart(\Carbon\CarbonImmutable::instance($magazineEnrollment->starts_at), $targetInterval)['first_renewal'] : null;
@endphp
<article class="selector-choice" id="package-{{ $plan->id }}-{{ $type }}">
    <label class="selector-choice-label">
        <input type="radio" name="plan_period_{{ $type }}" value="{{ $plan->id }}" @checked($loop->first)>
        <span class="selector-choice-name">{{ $plan->offering_key ? ($plan->duration_type === 'months' ? 'Monthly' : 'Annual') : $plan->name }} @if($current)<span class="plan-indicator">Active</span>@elseif($trialEligible && !$recurringActive && !$foundersInProgress)<span class="trial-badge">7-day trial</span>@endif<small>{{ $plan->offering_key ? $plan->name : $durationLabel }}</small></span>
        <span class="selector-choice-price">{{ strtoupper(config('services.stripe.currency', 'usd')) }} {{ number_format((float) $price, 2) }} / {{ $pricePeriodLabel }}</span>
    </label>
    <div class="selector-details">
        <div class="plan-rich-description">{!! \App\Support\PlanDescription::render($plan->formatContent($type)['description']) !!}</div>
        @auth
            @if($current)
                <button class="btn btn-dark" type="button" disabled>Current Plan</button>
            @elseif($canUpgradeTrial)
                <p>Pay the full new plan price now. Your trial ends and your upgraded plan becomes active after payment.</p>
                <form method="POST" action="{{ route('user.recurring-upgrade.trial', $magazineEnrollment) }}" @if($needsTrialDeliveryAddress) onsubmit="return openDeliveryDialog(this)" @endif>
                    @csrf
                    <input type="hidden" name="plan_id" value="{{ $plan->id }}">
                    <input type="hidden" name="delivery_type" value="{{ $type }}">
                    <input type="hidden" name="expected_amount_minor" value="{{ (int) round((float) $price * 100) }}">
                    <label class="d-block mb-3"><input type="checkbox" name="accept_recurring_billing" value="1" required> I agree to pay {{ strtoupper($magazineEnrollment->currency) }} {{ number_format((float) $price, 2) }} now and to automatic renewal on {{ $trialUpgradeRenewal->format('d M Y') }}, then every {{ $durationLabel }} until I cancel.</label>
                    <button class="btn btn-dark" type="submit">Upgrade plan</button>
                </form>
            @elseif($paidTrialUpgrade)
                <p>Your trial upgrade is being processed. Review its status above before choosing another plan.</p>
            @elseif($annualMagazineUpgrade && $annualMagazineUpgrade->status === 'paid')
                <p>Your annual upgrade payment has been received and the change is being processed.</p>
            @elseif($annualMagazineUpgrade && $annualMagazineUpgrade->status === 'pending' && (int) $annualMagazineUpgrade->plan_id !== (int) $plan->id)
                <p>Complete or cancel your pending annual upgrade before choosing another plan.</p>
            @elseif($foundersInProgress)
                <p>{{ $foundersEnrollment->cancel_requested ? 'You can choose another plan when your current access ends.' : 'Cancel your Founders Circle subscription or pending checkout before choosing another plan.' }}</p>
            @elseif(($prepaidMagazineChange ?? null) && $type === 'both' && (int) $prepaidMagazineChange->target_plan_id === (int) $plan->id)
                @if($prepaidMagazineChange->status === 'pending')
                    <p>Your annual Print + Digital checkout is pending. Your annual plan will begin on {{ $prepaidMagazineChange->starts_at->format('d M Y') }} after your current paid period ends.</p>
                    <form method="POST" action="{{ route('user.magazine.prepaid.start', $magazineEnrollment) }}" @if(empty($magazineEnrollment->delivery_address)) onsubmit="return openDeliveryDialog(this)" @endif>
                        @csrf
                        <input type="hidden" name="target_plan_id" value="{{ $plan->id }}">
                        <input type="hidden" name="consented_amount" value="{{ $prepaidMagazineChange->amount_minor }}">
                        <label class="d-block mb-3"><input type="checkbox" name="accept_recurring" value="1" required> I agree to pay USD {{ number_format($prepaidMagazineChange->amount_minor / 100, 2) }} now for one year starting {{ $prepaidMagazineChange->starts_at->format('d M Y') }}, and to annual renewal until I cancel.</label>
                        <button class="btn btn-dark" type="submit">Continue annual checkout</button>
                    </form>
                @else
                    <p>Your annual Print + Digital payment is {{ $prepaidMagazineChange->status === 'paid' ? 'being finalized' : 'scheduled' }}. Your annual plan begins {{ $prepaidMagazineChange->starts_at->format('d M Y') }}.</p>
                @endif
            @elseif(($canPrepayAnnualMagazine ?? false) && $type === 'both' && $targetInterval === 'year' && $plan->offering_key && $plan->offering_key === $magazineEnrollment->plan?->offering_key)
                <p>Pay the full annual price now. Your annual plan begins on {{ $magazineEnrollment->period_ends_at->format('d M Y') }} after your current monthly period ends.</p>
                <form method="POST" action="{{ route('user.magazine.prepaid.start', $magazineEnrollment) }}" @if(empty($magazineEnrollment->delivery_address)) onsubmit="return openDeliveryDialog(this)" @endif>
                    @csrf
                    <input type="hidden" name="target_plan_id" value="{{ $plan->id }}">
                    <input type="hidden" name="consented_amount" value="{{ (int) round((float) $price * 100) }}">
                    <label class="d-block mb-3"><input type="checkbox" name="accept_recurring" value="1" required> I agree to pay USD {{ number_format((float) $price, 2) }} now for one year starting {{ $magazineEnrollment->period_ends_at->format('d M Y') }}, and to annual renewal until I cancel.</label>
                    <button class="btn btn-dark" type="submit">Upgrade to annual</button>
                </form>
            @elseif($type === 'both' && ($annualPrintUpgradePlans ?? collect())->contains('id', $plan->id))
                <p>Upgrade your annual Digital plan to Print + Digital. The prorated difference for your remaining period will be shown before payment. Your renewal date stays the same.</p>
                <form method="POST" action="{{ route('user.magazine.annual-upgrade.prepare', $magazineEnrollment) }}" data-confirm-upgrade onsubmit="return openDeliveryDialog(this)">
                    @csrf
                    <input type="hidden" name="target_plan_id" value="{{ $plan->id }}">
                    <input type="hidden" name="consented_amount" value="{{ (int) round((float) $price * 100) }}">
                    <button class="btn btn-dark" type="submit">Review upgrade</button>
                </form>
            @elseif($recurringActive)
                <p>{{ $magazineEnrollment->cancel_requested ? 'You can choose another plan when your current subscription ends.' : 'Cancel your current subscription renewal and wait until the current period ends before choosing another plan.' }}</p>
            @elseif($otherCheckoutPending)
                <p>Cancel your pending checkout above before choosing a different plan.</p>
            @else
                <form method="POST" action="{{ route('user.subscribe', $plan) }}" @if($type === 'both') onsubmit="return openDeliveryDialog(this)" @endif>
                    @csrf
                    <input type="hidden" name="delivery_type" value="{{ $type }}">
                    <label class="d-block mb-3"><input type="checkbox" name="accept_recurring_billing" value="1" required> @if($trialEligible) I agree to be charged {{ strtoupper(config('services.stripe.currency', 'usd')) }} {{ number_format((float) $price, 2) }} after the seven-day trial, then every {{ $durationLabel }} from my signup date until I cancel. The trial is included in the first billing period. @else I agree to pay {{ strtoupper(config('services.stripe.currency', 'usd')) }} {{ number_format((float) $price, 2) }} today and authorize automatic {{ $targetInterval === 'year' ? 'annual' : 'monthly' }} renewals beginning on {{ ($targetInterval === 'year' ? now()->addYearNoOverflow() : now()->addMonthNoOverflow())->format('F j, Y') }}, until I cancel my subscription. @endif</label>
                    <button class="btn btn-dark" type="submit">{{ $targetInterval === 'year' ? 'Get annually' : 'Get monthly' }}</button>
                </form>
            @endif
        @else
            <p>Seven days free, then {{ strtoupper(config('services.stripe.currency', 'usd')) }} {{ number_format((float) $price, 2) }} every {{ $durationLabel }}. Cancel anytime.</p>
            <a class="btn btn-dark" href="{{ route('register') }}">Sign up</a>
        @endauth
    </div>
</article>
