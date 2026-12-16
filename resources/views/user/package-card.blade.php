@php
    $prices = $plan->prices();
    $initialType = array_key_exists($selectedType, $prices) ? $selectedType : array_key_first($prices);
@endphp
<article class="package-card {{ str_contains(strtolower($plan->name), 'annual') ? 'package-card-featured' : '' }}" id="package-{{ $plan->id }}">
    <div class="package-card-header"><h3>{{ $plan->name }}</h3>@if(str_contains(strtolower($plan->name), 'annual'))<span class="package-badge">Most Popular</span>@elseif(str_contains(strtolower($plan->name), 'quarter'))<span class="package-badge package-badge-muted">Digital Access</span>@endif</div>
    <div class="package-format-tabs" role="tablist" aria-label="{{ $plan->name }} format">
        @foreach($prices as $type => $price)
            <button type="button" role="tab" id="format-{{ $plan->id }}-{{ $type }}" aria-controls="price-{{ $plan->id }}-{{ $type }}" aria-selected="{{ $type === $initialType ? 'true' : 'false' }}" tabindex="{{ $type === $initialType ? '0' : '-1' }}">
                {{ ['digital' => 'Digital Only', 'print' => 'Print Only', 'both' => 'Digital + Print'][$type] }}
            </button>
        @endforeach
    </div>
    @foreach($prices as $type => $price)
        @php
            $coversSelected = $type !== 'print';
            $current = auth()->user()?->hasCurrentPackage($plan->id, $type);
        @endphp
        <div class="package-format-panel" role="tabpanel" id="price-{{ $plan->id }}-{{ $type }}" aria-labelledby="format-{{ $plan->id }}-{{ $type }}" tabindex="0" @if($type !== $initialType) hidden @endif>
            <div class="package-price">USD {{ number_format((float) $price, 2) }}</div>
            <p class="package-duration">for {{ $plan->duration }} {{ \Illuminate\Support\Str::plural(rtrim($plan->duration_type, 's'), (int) $plan->duration) }}</p>
            <p class="format-label">{{ $plan->formatContent($type)['title'] }}</p>
            @if($selectedMagazine && !$selectedMagazineCanRead)
                <p class="package-coverage {{ $coversSelected ? 'text-success' : 'text-muted' }}">{{ $coversSelected ? 'Includes online reading.' : 'Print only.' }}</p>
            @endif
            @auth
            @php $formatUpgrades = isset($upgradeOptions[$plan->id]) ? $upgradeOptions[$plan->id]->where('to_type', $type) : collect(); @endphp
            @if($formatUpgrades->isNotEmpty())
                @foreach($formatUpgrades as $upgradeOption)
                    <div class="package-select">
                        <a class="btn btn-dark w-100" href="{{ $upgradeOption['upgrade_url'] }}">{{ $type === 'print' ? 'Switch to Print' : 'Upgrade' }} — {{ $upgradeOption['currency'] }} {{ $upgradeOption['upgrade_amount'] }}</a>
                    </div>
                @endforeach
            @elseif($type === 'print' && auth()->user()->hasCurrentPackage($plan->id, 'digital'))
                <div class="package-select"><button class="btn btn-dark w-100" type="button" disabled>Print switch unavailable</button><p class="text-muted mt-2">A print switch requires an available higher print price and no other pending format change. Please contact support if you need help.</p></div>
            @else
            <form method="POST" action="{{ route('user.subscribe', $plan) }}" class="package-select" @if($type !== 'digital') onsubmit="return openDeliveryDialog(this)" @endif>
                @csrf
                <input type="hidden" name="delivery_type" value="{{ $type }}">
                @if((float) $plan->support_amount > 0)
                    <label class="d-block mb-3"><input type="checkbox" name="include_support" value="1" @disabled($current)> Add optional support: {{ strtoupper(config('services.stripe.currency', 'usd')) }} {{ number_format((float) $plan->support_amount, 2) }} (one-time)</label>
                @endif
                <button class="btn btn-dark w-100" type="submit" @if($current) disabled aria-disabled="true" @endif>@if($current) Current package @else Choose {{ ['digital' => 'Digital', 'print' => 'Print', 'both' => 'Digital + Print'][$type] }}  @endif</button>
            </form>
            @endif
            @else
                @if((float) $plan->support_amount > 0)<p>Optional support: {{ number_format((float) $plan->support_amount, 2) }}</p>@endif
                <a class="btn btn-dark" href="{{ route('user.package.select', $plan) }}">Sign in to choose {{ ['digital' => 'Digital', 'print' => 'Print', 'both' => 'Digital + Print'][$type] }}</a>
            @endauth
        </div>
    @endforeach
</article>
