@php
    $current = auth()->user()?->hasCurrentPackage($plan->id, $type);
    $durationLabel = $plan->duration . ' ' . \Illuminate\Support\Str::plural(rtrim($plan->duration_type, 's'), (int) $plan->duration);
    $pricePeriodLabel = (int) $plan->duration === 1 ? rtrim($plan->duration_type, 's') : $durationLabel;
    $recurringActive = isset($magazineEnrollment) && $magazineEnrollment->stripe_schedule_id && in_array($magazineEnrollment->status, ['trialing', 'active', 'past_due', 'canceled']);
    $otherCheckoutPending = isset($magazineEnrollment) && $magazineEnrollment->status === 'pending' && ((int) $magazineEnrollment->plan_id !== (int) $plan->id || $magazineEnrollment->delivery_type !== $type);
    $foundersInProgress = isset($foundersEnrollment) && (!$foundersEnrollment->cancel_requested || $foundersEnrollment->period_ends_at?->isFuture());
@endphp
<article class="selector-choice" id="package-{{ $plan->id }}-{{ $type }}">
    <label class="selector-choice-label">
        <input type="radio" name="plan_period_{{ $type }}" value="{{ $plan->id }}" @checked($loop->first)>
        <span class="selector-choice-name">{{ $plan->offering_key ? ($plan->duration_type === 'months' ? 'Monthly' : 'Annual') : $plan->name }}<small>{{ $plan->offering_key ? $plan->name : $durationLabel }}</small></span>
        <span class="selector-choice-price">{{ strtoupper(config('services.stripe.currency', 'usd')) }} {{ number_format((float) $price, 2) }} / {{ $pricePeriodLabel }}</span>
    </label>
    <div class="selector-details">
        <div class="plan-rich-description">{!! \App\Support\PlanDescription::render($plan->formatContent($type)['description']) !!}</div>
        @auth
            @if($current)
                <button class="btn btn-dark" type="button" disabled>Current package</button>
            @elseif($foundersInProgress)
                <p>{{ $foundersEnrollment->cancel_requested ? 'You can choose another plan when your current access ends.' : 'Cancel your Founders Circle subscription or pending checkout before choosing another plan.' }}</p>
            @elseif($recurringActive)
                <p>{{ $magazineEnrollment->cancel_requested ? 'You can choose another plan when your current subscription ends.' : 'Cancel your current subscription renewal and wait until the current period ends before choosing another plan.' }}</p>
            @elseif($otherCheckoutPending)
                <p>Cancel your pending checkout above before choosing a different plan.</p>
            @else
                <form method="POST" action="{{ route('user.subscribe', $plan) }}" @if($type === 'both') onsubmit="return openDeliveryDialog(this)" @endif>
                    @csrf
                    <input type="hidden" name="delivery_type" value="{{ $type }}">
                    <label class="d-block mb-3"><input type="checkbox" name="accept_recurring_billing" value="1" required> I agree to be charged {{ strtoupper(config('services.stripe.currency', 'usd')) }} {{ number_format((float) $price, 2) }} after the seven-day trial, then every {{ $durationLabel }} from my signup date until I cancel. The trial is included in the first billing period.</label>
                    <button class="btn btn-dark" type="submit">Start 7-day trial</button>
                </form>
            @endif
        @else
            <p>Seven days free, then {{ strtoupper(config('services.stripe.currency', 'usd')) }} {{ number_format((float) $price, 2) }} every {{ $durationLabel }}. Cancel anytime.</p>
            <a class="btn btn-dark" href="{{ route('user.package.select', ['plan' => $plan, 'type' => $type]) }}">Sign in to choose {{ $plan->name }}</a>
        @endauth
    </div>
</article>
