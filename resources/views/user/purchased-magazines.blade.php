<section id="magazines" class="single-magazine-section" aria-labelledby="library-title">
    <div class="pricing-section-heading"><h2 id="library-title">My purchased magazines</h2></div>
    <div class="magazine-grid">
        @forelse($purchasedMagazines as $magazine)
            <article class="single-magazine-card">
                @if($magazine->cover_image)<img src="{{ asset($magazine->cover_image) }}" alt="" class="library-cover">@endif
                <h3>{{ $magazine->title }}</h3>
                <p>{{ $magazine->issue_date?->format('F Y') }}</p>
                <p class="text-muted small">Print purchase. Online reading requires a digital subscription.</p>
                @foreach($magazine->purchases->whereIn('delivery_type', ['print', 'both']) as $purchase)
                    <p>Print delivery: {{ $purchase->print_acknowledged_at ? 'acknowledged' : 'received' }}</p>
                @endforeach
            </article>
        @empty
            <p class="text-muted">Your purchased magazines will appear here.</p>
        @endforelse
    </div>
</section>
