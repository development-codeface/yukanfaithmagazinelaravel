@extends('layouts.frontend')
@section('title', 'Search Articles')
@push('styles')
<style>
    .article-search .magazine-actions { display: flex; flex-wrap: wrap; gap: 8px; margin-top: auto; }
    .article-search .magazine-action { text-transform: uppercase; display: inline-flex; flex: 1 1 130px; align-items: center; justify-content: center; gap: 7px; padding: 10px 10px; min-height: 42px; border: 1px solid #243f63; border-radius: 0; color: #243f63; background: #fff; font-size: 13px; font-weight: 600; text-align: center; text-decoration: none; }
    .article-search .magazine-action--subscribe { background: #243f63; color: #fff; }
    .article-search .magazine-action:hover { background: #e89145; color: #fff; border-color: transparent; }
    .article-search .magazine-action:focus-visible { outline: 3px solid #e6ac4c; outline-offset: 3px; }
    .article-search .magazine-action[aria-disabled="true"] { opacity: .55; cursor: not-allowed; }

.card-body.d-flex.flex-column h2 {
    font-weight: 500 !important;
    font-size: 22px;
    color: #000000;
    line-height: 1.4;
    letter-spacing: -.2px;
}
.card-body {
    padding: 22px;
    border-top: 4px solid #d5a64b;
    background: #f4f4f4;
}
</style>
@endpush
@section('content')
<div class="container py-5 article-search">
    <h1 class="mb-3">Search Articles</h1>
    @if($search !== '')
        <p class="text-muted mb-4">Results for &ldquo;{{ $search }}&rdquo;</p>
    @else
        <p class="text-muted mb-4">Enter a search term to find articles.</p>
    @endif
    <div class="row">
        @forelse($articles as $article)
            <div class="col-lg-3 col-md-4 col-sm-6 mb-4">
                <article class="card h-100 shadow-sm border-0">
                    <img src="{{ \App\Support\VersionedAsset::url($article->article_featured_image_url ?: $article->featured_image_url ?: 'images/mag.jpg') }}" alt="" class="card-img-top" style="height: 350px; object-fit: cover;">
                    <div class="card-body d-flex flex-column">

                       <div class="date-sub">
@if($article->date_label)<p class="magazine-date-label">{{ $article->date_label }}</p>@endif
                    </div>
                        <h2 class="h6 fw-bold">{{ $article->title }}</h2>
                        @if($article->summary)<p class="text-muted small flex-grow-1">{{ \Illuminate\Support\Str::limit(strip_tags($article->summary), 90) }}</p>@endif
                        @include('partials.home-magazine-actions', ['article' => $article])
                    </div>
                </article>
            </div>
        @empty
            @if($search !== '')<p class="text-muted">No articles found for &ldquo;{{ $search }}&rdquo;.</p>@endif
        @endforelse
    </div>
    <div class="d-flex justify-content-center mt-4">{{ $articles->links('pagination::bootstrap-5') }}</div>
</div>
@endsection
