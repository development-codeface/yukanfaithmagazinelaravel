@auth
<section id="my-library" class="single-magazine-section" aria-labelledby="reading-library-title">
    <div class="pricing-section-heading"><h2 id="reading-library-title">My Library</h2><span>Recently read</span></div>
    <div class="magazine-grid">
        @forelse($readingHistory as $entry)
            <article class="single-magazine-card">
                @if($entry['image_url'] ?? null)<img src="{{ $entry['image_url'] }}" alt="" class="library-cover">@endif
                <p class="text-muted small">{{ ucfirst($entry['type']) }}</p>
                <h3>{{ $entry['title'] }}</h3>
                @if($entry['type'] === 'article' && $entry['progress_percent'] !== null)
                    <div class="library-progress" aria-label="Reading progress">
                        <p class="small">{{ $entry['progress_percent'] >= 100 ? 'Completed' : $entry['progress_percent'].'% read' }}</p>
                        <div class="library-progress-track" role="progressbar" aria-label="{{ $entry['title'] }} reading progress" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $entry['progress_percent'] }}"><span style="width: {{ $entry['progress_percent'] }}%"></span></div>
                    </div>
                    @if($entry['reading_seconds'] > 0)<p class="text-muted small">Reading time: {{ $entry['reading_seconds'] < 60 ? 'Less than a minute' : floor($entry['reading_seconds'] / 60).' min' }}</p>@endif
                @elseif($entry['type'] === 'magazine')
                    <p class="text-muted small">Progress unavailable in the magazine reader.</p>
                @endif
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
@push('styles')
<style>
    .library-progress { width: 100%; }
    .library-progress p { margin: 0 0 5px; color: #213f61; }
    .library-progress-track { height: 5px; background: #e0e4e8; border-radius: 3px; overflow: hidden; }
    .library-progress-track span { display: block; height: 100%; background: #213f61; }
</style>
@endpush
