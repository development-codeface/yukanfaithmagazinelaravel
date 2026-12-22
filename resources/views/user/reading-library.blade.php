@auth
<section id="my-library" class="single-magazine-section" aria-labelledby="reading-library-title">
    <header class="subscription-dashboard-heading">
        <!-- <h2 id="reading-library-title">My Library</h2> -->

        {{-- <span>Recently read</span> --}}
    </header>
    <div class="magazine-grid ">
<div class='container category-content-wrap'>
<div class="row">
        @forelse($readingHistory as $entry)
<div class="col-12 col-sm-6 col-md-4 col-lg-3 mb-4">
            <article class="card h-100 shadow-sm border-0">
                @if($entry['image_url'] ?? null)<img src="{{ $entry['image_url'] }}" alt="" class="library-cover">@endif
<div class='card-body d-flex flex-column'>
                <p class="text-muted small">{{ ucfirst($entry['type']) }}</p>
                @if($entry['date_label'] ?? null)<p class="magazine-date-label">{{ $entry['date_label'] }}</p>@endif
                <h3>{{ $entry['title'] }}</h3>
                @if($entry['type'] === 'article')
                    @php $progress = max(0, min(100, (int) ($entry['progress_percent'] ?? 0))); @endphp
                    <div class="library-progress" aria-label="Reading progress">
                        <p class="small">{{ $progress >= 100 ? 'Completed' : $progress.'% read' }}</p>
                        <div class="library-progress-track" role="progressbar" aria-label="{{ $entry['title'] }} reading progress" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $progress }}"><span style="width: {{ $progress }}%"></span></div>
                    </div>
                @elseif($entry['type'] === 'magazine')
                    <p class="text-muted small">Progress unavailable in the magazine reader.</p>
                @endif
                <p class="text-muted small">Last read {{ \Carbon\Carbon::parse($entry['last_read_at'])->diffForHumans() }}</p>
                <a href="{{ $entry['url'] }}" class="btn btn-outline-dark">{{ $entry['can_read'] ? 'Continue reading' : 'Subscribe to read' }}</a>
            </div>
            </article>
</div>
        @empty
            <div class="col-12">
                @include('partials.dashboard-empty', ['icon' => 'fa-solid fa-book-open', 'title' => 'No reading history yet', 'description' => 'Articles and magazines you read will appear here.'])
            </div>
        @endforelse
    </div>
    </div>
</div>
    @if($readingHistory->hasPages())<div class="mt-3">{{ $readingHistory->fragment('my-library')->links('pagination::bootstrap-5') }}</div>@endif
</section>
@endauth
