@extends('layouts.frontend')

@section('title', $article->title)

@push('styles')
<style>
    .reader-shell {
        user-select: none;
        min-width: 0;
        max-width: 100%;
    }

    .reader-shell img {
        pointer-events: none;
    }

    .reader-page {
        background: #fbfaf8;
    }

    .reader-toolbar {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 16px;
        margin-bottom: 28px;
    }

    .reader-media {
        position: sticky;
        top: 104px;
    }

    .reader-media img {
        width: 100%;
        aspect-ratio: 4 / 5;
        object-fit: cover;
        border-radius: 0px;
        box-shadow: 0 18px 45px rgba(39, 27, 23, .14);
    }

    .reader-content {
        padding-bottom: 40px;
    }

.reader-content .btn{
    color: #213f61;
    max-width: fit-content;
    padding: 12px 16px;
    border-radius: 0px;
    text-transform: uppercase;
    font-size: 13px;
    background: #fff;
    border: 1px solid #213f61;
    font-weight: 600;
    letter-spacing: 1px;
}

.reader-content .btn:hover{
background: #e89145;
    color: #fff;
    border-color: transparent;
}
    .reader-content > h1 {
        color: #201918;
        font-size: 39px;
        line-height: 1.04;
        font-weight: 600;
        letter-spacing: 0;
        margin-bottom: 18px;
    }

    .reader-summary {
        color: #6e625d;
        font-size: 20px;
        line-height: 1.65;
        margin-bottom: 4px;
    }

    .reader-block {
        color: #2d2623;
        font-size: 17px;
        line-height: 1.9;
        margin-bottom: 28px;
        min-width: 0;
        overflow-wrap: anywhere;
    }

    .reader-content,
    .reader-content > *,
    .reader-block * {
        max-width: 100%;
    }

    .reader-block img,
    .reader-block video,
    .reader-block iframe {
        height: auto;
    }

    .reader-block table {
        display: block;
        width: 100%;
        overflow-x: auto;
    }

    .reader-block img,
    .reader-content > img {
        border-radius: 0px;
    }

    @media print {
        body * {
            visibility: hidden !important;
        }
    }

    @media (max-width: 991.98px) {
        .reader-media {
            position: static;
            margin-bottom: 28px;
        }

        .reader-media img {
            aspect-ratio: 16 / 10;
        }
    }
</style>
@endpush

@section('content')
<div class="reader-page py-5">
<div class="container reader-shell" oncontextmenu="return false">
    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    @if(session('error'))
        <div class="alert alert-danger">{{ session('error') }}</div>
    @endif

    <article class="row g-5">
        <div class="col-lg-5">
            <div class="reader-media">
                @if($article->featured_image_url)
                    <img src="{{ \App\Support\VersionedAsset::url($article->featured_image_url) }}" alt="{{ $article->title }}">
                @else
                    <img src="{{ \App\Support\VersionedAsset::url('images/mag.jpg') }}" alt="{{ $article->title }}">
                @endif

                @if($article->left_image_title)
                    <p class="text-muted mt-3 small">{{ $article->left_image_title }}</p>
                @endif
            </div>
        </div>

        <div class="col-lg-7">
            <div class="reader-content" data-reading-progress>
                @if($article->date_label)
                    <p class="magazine-date-label" style="margin-bottom: 20px;";>{{ $article->date_label }}</p>
                @endif
                <!-- <h1>{{ $article->title }}</h1> -->

                <!-- @if($article->summary)
                    <p class="class="article-editor-content"">{{ $article->summary }}</p>
                @endif -->

                @foreach($article->blocks as $block)
                    @php $data = $block->block_data; @endphp

                    @if(!empty($data['content']))
                        <div class="reader-block">
                            {!! $data['content'] !!}
                        </div>
                    @endif

                    @if(!empty($data['image']))
                        <img src="{{ \App\Support\VersionedAsset::url($data['image']) }}" class="img-fluid w-100 my-4" alt="">
                    @endif
                @endforeach
                @if($article->issue && auth()->user()->canReadMagazine($article->issue))
                    <a href="{{ route('user.magazine.reader', $article->issue) }}" target="_blank" rel="noopener noreferrer" class="btn btn-dark mt-4">Read Magazine</a>
                @endif
                @if($article->issue && $article->issue->prices() && !auth()->user()->hasActiveSubscription())
                    @include('partials.magazine-purchase-popup', ['magazineIssue' => $article->issue])
                @endif
            </div>
        </div>
    </article>
</div>
</div>
@endsection

@push('scripts')
@include('partials.article-reading-progress')
<script>
    document.addEventListener('keydown', function (event) {
        const key = event.key.toLowerCase();
        if ((event.ctrlKey || event.metaKey) && ['s', 'p'].includes(key)) {
            event.preventDefault();
        }
    });
</script>
@endpush
