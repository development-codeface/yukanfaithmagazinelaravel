<section id="magazines" class="purchased-magazines" aria-labelledby="library-title">
    <header class="subscription-dashboard-heading">
        <h2 id="library-title">Purchased magazines</h2>

    </header>

    <div class="purchased-list">
        @forelse($purchasedMagazines as $magazine)
            @php
                $magazinePurchases = $magazine->purchases->sortByDesc('created_at');
                $purchase = $magazinePurchases->first();
                $deliveryType = $purchase?->delivery_type ?? 'digital';
                $formatLabel = match ($deliveryType) {
                    'both' => 'Digital + Print',
                    'print' => 'Print',
                    default => 'Digital',
                };
                $canRead = auth()->user()?->canReadMagazine($magazine) ?? false;
            @endphp
            <article class="purchased-card">
                @if ($magazine->cover_image)
                    <img src="{{ asset($magazine->cover_image) }}" alt="{{ $magazine->title }} cover" class="purchased-cover" loading="lazy">
                @else
                    <div class="purchased-cover purchased-cover--empty" aria-hidden="true">YuKanFaith</div>
                @endif

                <div class="purchased-card-content">
                    <span class="purchased-format">{{ $formatLabel }}</span>
                    @if($magazine->date_label)<p class="magazine-date-label">{{ $magazine->date_label }}</p>@endif
                    <h3>{{ $magazine->title }}</h3>
                    <p class="purchased-meta">
                        Purchased {{ $purchase?->created_at?->format('M j, Y') ?? '—' }}
                        @if ($purchase?->transaction_id)
                            <span aria-hidden="true">•</span> Order {{ $purchase->transaction_id }}
                        @endif
                    </p>
                    <p class="purchased-description">{{ $magazine->description ?: 'Your purchased issue of YuKanFaith Magazine.' }}</p>

                    @if ($magazinePurchases->contains(fn ($item) => in_array($item->delivery_type, ['print', 'both'], true)))
                        @php $printPurchase = $magazinePurchases->first(fn ($item) => in_array($item->delivery_type, ['print', 'both'], true)); @endphp
                        <p class="purchased-delivery">Print delivery: {{ $printPurchase->print_acknowledged_at ? 'acknowledged' : 'received' }}</p>
                    @endif

                    <div class="purchased-actions">
                        @if ($canRead)
                            <a class="purchased-button purchased-button--primary" href="{{ route('user.magazine.reader', $magazine) }}" target="_blank" rel="noopener noreferrer">Read magazine</a>
                        @else
                            <span class="purchased-access-note">Online reading is unavailable for this purchase.</span>
                        @endif
                        @if ($purchase)
                            <a class="purchased-button purchased-button--secondary" href="{{ route('user.payment-history.receipt', ['type' => 'magazine', 'id' => $purchase->id]) }}">Order receipt</a>
                        @endif
                    </div>
                </div>
            </article>
        @empty
            @include('partials.dashboard-empty', ['icon' => 'fa-solid fa-book', 'title' => 'No magazines purchased yet', 'description' => 'Your purchased magazines will appear here.'])
        @endforelse
    </div>
</section>
