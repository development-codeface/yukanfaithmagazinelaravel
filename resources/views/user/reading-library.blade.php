@auth
<section id="my-library" class="single-magazine-section" aria-labelledby="reading-library-title">
    <div class="pricing-section-heading"><h2 id="reading-library-title">My Library</h2><span>Recently read</span></div>
    <div class="magazine-grid">
        @forelse($readingHistory as $entry)
            <article class="single-magazine-card">
                @if($entry['image_url'] ?? null)<img src="{{ $entry['image_url'] }}" alt="" class="library-cover">@endif
                <p class="text-muted small">{{ ucfirst($entry['type']) }}</p>
                <h3>{{ $entry['title'] }}</h3>
                <p class="text-muted small">Last read {{ \Carbon\Carbon::parse($entry['last_read_at'])->diffForHumans() }}</p>
                <a href="{{ $entry['url'] }}" class="btn btn-outline-dark">{{ $entry['can_read'] ? 'Continue reading' : 'Subscribe to read' }}</a>
            </article>
        @empty
            <p class="text-muted">Articles and magazines you read will appear here.</p>
        @endforelse
    </div>
    @if($readingHistory->hasPages())<div class="mt-3">{{ $readingHistory->fragment('my-library')->links('pagination::bootstrap-5') }}</div>@endif
</section>
@endauth
