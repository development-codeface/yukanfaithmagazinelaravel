@php
    $annual = \App\Models\Plan::find($plan->trial_conversion_plan_id);
@endphp
@if($annual && $annual->status && (float) $annual->digital_price > 0)
<<<<<<< HEAD
<article class="package-card trial-card" id="package-{{ $plan->id }}">
    <div class="package-card-header"><h3>{{ $plan->name }}</h3><span class="package-badge package-badge-muted">{{ $plan->trialDays() }}-day trial</span></div>
    <div class="package-price"><span>{{ strtoupper(config('services.stripe.currency', 'usd')) }}</span> 0.00</div>
    <p class="package-duration">/ {{ $plan->trialDays() }} day{{ $plan->trialDays() === 1 ? '' : 's' }}</p>
    <ul class="trial-renewal">
        <li>Unlimited digital access to all magazines</li>
        <li>Cancel before the trial ends to avoid a charge</li>
        <li>Then {{ strtoupper(config('services.stripe.currency', 'usd')) }} {{ number_format((float) $annual->digital_price, 2) }} for one year of Digital. No annual renewal.</li>
    </ul>
=======
<article class="package-card package-card--trial" id="package-{{ $plan->id }}">
    <div class="package-card-header"><h3>{{ $plan->name }}</h3><span class="package-badge">{{ $plan->trialDays() }}-day trial</span></div>
    <p class="package-price"><small>{{ strtoupper(config('services.stripe.currency', 'usd')) }}</small> 0.00</p>
    <p class="package-duration">/ {{ $plan->trialDays() }} {{ \Illuminate\Support\Str::plural('day', $plan->trialDays()) }}</p>
    <p class="trial-billing-note">Then {{ strtoupper(config('services.stripe.currency', 'usd')) }} {{ number_format((float) $annual->digital_price, 2) }} for one year of Digital. No annual renewal.</p>
    <div class="plan-rich-description">{!! \App\Support\PlanDescription::render($plan->formatContent('digital')['description']) !!}</div>
>>>>>>> f275f6868f0a326469b84ca83f97ce2d1ec075c0
    @auth
        @php
            $consent = auth()->user()->trial_billing_consent;
            $consentMatches = $consent && ($consent['trial_plan_id'] ?? null) == $plan->id && ($consent['annual_plan_id'] ?? null) == $annual->id && (float) ($consent['amount'] ?? -1) === (float) $annual->digital_price && ($consent['currency'] ?? '') === strtolower(config('services.stripe.currency', 'usd')) && ($consent['trial_days'] ?? null) == $plan->trialDays();
        @endphp
        @if(($trialEnrollment && $trialEnrollment->status !== 'pending') || auth()->user()->subscriptions()->whereHas('plan', fn ($q) => $q->where('is_trial', true))->exists())
            <p class="text-muted">{{ $trialEnrollment?->status === 'trialing' && !$trialEnrollment->cancel_requested ? 'Your free trial is active and auto-debit is enabled.' : 'You have already used your trial.' }}</p>
        @elseif(!config('services.stripe.secret'))
            <p class="text-muted">Trial payment setup is temporarily unavailable.</p>
        @else
            <form method="POST" action="{{ route('user.trial.checkout', $plan) }}">
                @csrf
                <label class="mb-3"><input type="checkbox" name="accept_trial_billing" value="1" @checked($consentMatches) required> I agree to the annual Digital charge after {{ $plan->trialDays() }} days unless I cancel.</label>
                @if($consentMatches)<p class="small text-muted">Your consent was recorded. Complete payment setup to activate your free trial.</p>@endif
                <button class="btn btn-dark w-100">Start trial and set up payment</button>
            </form>
        @endif
    @else
        <form method="POST" action="{{ route('trial.register', $plan) }}">
            @csrf
            <label class="mb-3"><input type="checkbox" name="accept_trial_billing" value="1" required> I agree to the annual Digital charge after {{ $plan->trialDays() }} days unless I cancel.</label>
            <p class="small text-muted">Create an account and complete payment setup to start your free trial.</p>
            <button class="btn btn-dark w-100">Create account to start trial</button>
        </form>
    @endauth
</article>
@endif
