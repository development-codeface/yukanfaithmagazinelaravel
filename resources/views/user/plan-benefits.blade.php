@php
    $benefits = collect(preg_split('/\R/u', (string) $plan->features))->map(fn ($line) => trim($line))->filter(fn ($line) => $line !== '');
@endphp
@if($benefits->isNotEmpty())
    <ul class="package-features">
        @foreach($benefits as $benefit)
            <li><span class="package-feature-tick" aria-hidden="true">&#10003;</span><span>{{ $benefit }}</span></li>
        @endforeach
    </ul>
@endif
