@php
    $current = auth()->user()?->hasCurrentPackage($plan->id, $type);
    $formatUpgrades = isset($upgradeOptions[$plan->id]) ? $upgradeOptions[$plan->id]->where('to_type', $type) : collect();
    $durationLabel = $plan->duration . ' ' . \Illuminate\Support\Str::plural(rtrim($plan->duration_type, 's'), (int) $plan->duration);
@endphp
<article class="selector-choice" id="package-{{ $plan->id }}-{{ $type }}">
    <label class="selector-choice-label">
        <input type="radio" name="plan_period_{{ $type }}" value="{{ $plan->id }}" @checked($loop->first)>
        <span class="selector-choice-name">{{ $plan->offering_key ? ($plan->duration_type === 'months' ? 'Monthly' : 'Annual') : $plan->name }}<small>{{ $plan->offering_key ? $plan->name : $durationLabel }}</small></span>
        <span class="selector-choice-price">{{ strtoupper(config('services.stripe.currency', 'usd')) }} {{ number_format((float) $price, 2) }} / {{ $durationLabel }}</span>
    </label>
    <div class="selector-details">
        <div class="plan-rich-description">{!! \App\Support\PlanDescription::render($plan->formatContent($type)['description']) !!}</div>
        @auth
            @if($formatUpgrades->isNotEmpty())
                @foreach($formatUpgrades as $upgradeOption)
                    <a class="btn btn-dark" href="{{ $upgradeOption['upgrade_url'] }}">Upgrade — {{ $upgradeOption['currency'] }} {{ $upgradeOption['upgrade_amount'] }}</a>
                @endforeach
            @else
                <form method="POST" action="{{ route('user.subscribe', $plan) }}" @if($type === 'both') onsubmit="return openDeliveryDialog(this)" @endif>
                    @csrf
                    <input type="hidden" name="delivery_type" value="{{ $type }}">
                    @if((float) $plan->support_amount > 0)
                        <label class="d-block mb-3"><input type="checkbox" name="include_support" value="1" @disabled($current)> Add optional support: {{ strtoupper(config('services.stripe.currency', 'usd')) }} {{ number_format((float) $plan->support_amount, 2) }} (one-time)</label>
                    @endif
                    <button class="btn btn-dark" type="submit" @if($current) disabled aria-disabled="true" @endif>{{ $current ? 'Current package' : 'Choose ' . $plan->name }}</button>
                </form>
            @endif
        @else
            @if((float) $plan->support_amount > 0)<p>Optional one-time support: {{ strtoupper(config('services.stripe.currency', 'usd')) }} {{ number_format((float) $plan->support_amount, 2) }}</p>@endif
            <a class="btn btn-dark" href="{{ route('user.package.select', ['plan' => $plan, 'type' => $type]) }}">Sign in to choose {{ $plan->name }}</a>
        @endauth
    </div>
</article>
