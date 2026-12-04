@extends('layouts.frontend')

@section('title', $article->title)

@push('styles')
<style>
    .reader-shell {
        user-select: none;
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
                    <img src="{{ asset($article->featured_image_url) }}" alt="{{ $article->title }}">
                @else
                    <img src="{{ asset('images/mag.jpg') }}" alt="{{ $article->title }}">
                @endif

                @if($article->left_image_title)
                    <p class="text-muted mt-3 small">{{ $article->left_image_title }}</p>
                @endif
            </div>
        </div>

        <div class="col-lg-7">
            <div class="reader-content">
                <h1>{{ $article->title }}</h1>

                @if($article->summary)
                    <p class="reader-summary">{{ $article->summary }}</p>
                @endif

                @foreach($article->blocks as $block)
                    @php $data = $block->block_data; @endphp

                    @if(!empty($data['content']))
                        <div class="reader-block">
                            {!! $data['content'] !!}
                        </div>
                    @endif

                    @if(!empty($data['image']))
                        <img src="{{ asset($data['image']) }}" class="img-fluid w-100 my-4" alt="">
                    @endif
                @endforeach
                @if($article->issue && auth()->user()->canReadMagazine($article->issue))
                    <a href="{{ route('user.magazine.reader', $article->issue) }}" target="_blank" rel="noopener noreferrer" class="btn btn-dark mt-4">Read Magazine</a>
                @endif
                @if($article->issue && $article->issue->prices() && !auth()->user()->hasActiveSubscription())
                    <button type="button" class="btn btn-outline-dark mt-4" aria-haspopup="dialog" onclick="document.getElementById('print-purchase-dialog').showModal()">Buy Print Magazine</button>
                    <dialog id="print-purchase-dialog" aria-labelledby="print-purchase-title">
                        <div class="print-purchase-heading">
                            <div><p class="print-purchase-eyebrow">PRINT EDITION</p><h2 id="print-purchase-title">{{ $article->issue->title }}</h2></div>
                            <form method="dialog"><button type="submit" class="print-purchase-close" aria-label="Close">&times;</button></form>
                        </div>
                        <p class="print-purchase-intro">Get this magazine delivered to your door.</p>
                        @include('partials.magazine-payment', ['magazineIssue' => $article->issue])
                    </dialog>
                    <style>
                        #print-purchase-dialog { width: min(480px, calc(100vw - 32px)); max-height: 90vh; overflow: auto; border: 0; border-radius: 16px; padding: 32px; box-shadow: 0 20px 70px #0004; }
                        #print-purchase-dialog::backdrop { background: #10243bb3; }
                        .print-purchase-heading { display: flex; justify-content: space-between; gap: 20px; align-items: start; }
                        .print-purchase-heading h2 { font-size: 24px; margin: 0; }
                        .print-purchase-eyebrow { color: #963624; font-size: 12px; font-weight: 700; letter-spacing: .12em; margin: 0 0 8px; }
                        .print-purchase-close { border: 0; background: transparent; font-size: 30px; line-height: 1; cursor: pointer; }
                        .print-purchase-intro { color: #66717d; margin: 12px 0 24px; }
                        body:has(#print-purchase-dialog[open]) { overflow: hidden; }
                    </style>
                @endif
            </div>
        </div>
    </article>
</div>
</div>
@endsection

@push('scripts')
<script>
    document.addEventListener('keydown', function (event) {
        const key = event.key.toLowerCase();
        if ((event.ctrlKey || event.metaKey) && ['s', 'p'].includes(key)) {
            event.preventDefault();
        }
    });
</script>
@endpush
