@extends('layouts.frontend')

@section('title', $article->title)

@section('content')

<div class="container my-5 article-page">

    <div class="row g-5">

        {{-- LEFT IMAGE COLUMN --}}
        <div class="col-lg-5">

            <div class="position-sticky" style="top: 100px;">

                <img src="{{ \App\Support\VersionedAsset::url($article->featured_image_url) }}"
                     class="img-fluid w-100">

                @if($article->left_image_title)
                    <p class="text-muted mt-2 small">
                        {{ $article->left_image_title }}
                    </p>
                @endif

            </div>

        </div>


{{-- RIGHT CONTENT COLUMN --}}
        <div class="col-lg-7">
            @if($article->date_label)<p class="magazine-date-label">{{ $article->date_label }}</p>@endif
            <!-- @php
                $displayHeading = trim($article->summary ?: $article->title);
                $duplicateHeadings = array_filter([
                    trim($article->title),
                    trim($article->summary ?? ''),
                ]);
            @endphp

            @if($displayHeading)
                <h1 class="fw-bold mb-4">
                    {{ $displayHeading }}
                </h1>
            @endif -->


            {{-- ARTICLE BLOCKS --}}
            @if($canReadArticle)
            <div data-reading-progress>
            @foreach($article->blocks as $block)

                @php
                    $data = $block->block_data;
                    $content = $data['content'] ?? '';

                    if (!empty($content)) {
                        $content = preg_replace_callback(
                            '/<h[1-2][^>]*>(.*?)<\/h[1-2]>/is',
                            function ($matches) use ($duplicateHeadings) {
                                $headingText = trim(html_entity_decode(strip_tags($matches[1])));

                                foreach ($duplicateHeadings as $duplicateHeading) {
                                    if ($headingText === trim(html_entity_decode($duplicateHeading))) {
                                        return '';
                                    }
                                }

                                return $matches[0];
                            },
                            $content
                        );

                        $content = preg_replace('/<p>(?:\s|&nbsp;|<br\s*\/?>)*<\/p>/i', '', $content);
                    }
                @endphp

                 @if(!empty(trim(strip_tags($content))))
                    <div class="mb-4 article-editor-content" style="line-height: 1.8;">
                        {!! $content !!}
                    </div>
                @endif

                @if(!empty($data['image']))
                    <div class="my-4">
                        <img src="{{ \App\Support\VersionedAsset::url($data['image']) }}"
                             class="img-fluid w-100">
                    </div>
                @endif



            @endforeach
            @if($article->blocks->isEmpty() && $article->content)
                <div class="mb-4" style="line-height: 1.8;">{!! $article->content !!}</div>
            @endif
            </div>
            @include('partials.article-reading-progress')
            @else
                @php
                    $articleHtml = $article->blocks->pluck('block_data')->map(function ($data) {
                        $html = $data['content'] ?? '';
                        if (!empty($data['image'])) {
                            $caption = $data['caption'] ?? '';
                            $html .= '<figure class="article-block-image"><img src="'.e(\App\Support\VersionedAsset::url($data['image'])).'" alt="'.e($caption).'">';
                            if ($caption !== '') $html .= '<figcaption>'.e($caption).'</figcaption>';
                            $html .= '</figure>';
                        }
                        return $html;
                    })->filter()->implode(' ');
                    [$previewHtml, $remainingHtml] = \App\Support\ArticlePreview::split($articleHtml ?: ($article->content ?? ''));
                @endphp
                @if($previewHtml)
                    <div class="article-editor-content" style="line-height: 1.8">{!! $previewHtml !!}</div>
                @endif
                <div class="article-paywall" id="article-paywall" role="region" aria-label="Subscription required">
                    <div class="article-paywall-blur article-editor-content" aria-hidden="true">{!! $remainingHtml ?: $previewHtml !!}</div>

                <dialog id="subscription-popup" class="subscription-popup" aria-labelledby="subscription-popup-title" aria-describedby="subscription-popup-description">
                    <button type="button" class="subscription-popup-close" aria-label="Close" id="close-subscription-popup">&times;</button>
                    <h2 id="subscription-popup-title">Continue reading</h2>
                    <p id="subscription-popup-description">Subscribe to read the full article{{ $article->issue ? ' and explore the magazine' : '' }}.</p>
                    <a href="{{ route('user.subscriptions') }}" class="btn btn-dark">View subscriptions</a>
                    @guest <a href="{{ route('login') }}" class="btn btn-outline-dark">Sign in</a> @endguest
                </dialog>
                </div>
                <style>
                    .article-paywall { position: relative; overflow: hidden; min-height: 240px; }
                    .article-paywall-blur {position: relative; filter: blur(6px); opacity: .5; line-height: 1.8; user-select: none; pointer-events: none; }
                    .article-block-image { margin: 1.5rem 0; }
                    .article-block-image img { display: block; max-width: 100%; height: auto; }
                    .article-block-image figcaption { color: #6e625d; font-size: .875rem; margin-top: .5rem; }
                    .subscription-popup { border: 0; border-radius: 0px; padding: 36px; max-width: min(440px, 90vw); text-align: center; box-shadow: 0 12px 50px rgba(0,0,0,.25); }
                    .subscription-popup::backdrop { background: rgba(0,0,0,.55); }
                    .subscription-popup-close { position: absolute; top: 8px; right: 14px; border: 0; background: none; font-size: 28px; line-height: 1; }
h2#subscription-popup-title
 {
    font-family: 'Google Sans Flex';
    text-transform: capitalize;
    font-weight: 600;
    font-size: 27px;
color: #1e3a5f;
    margin-bottom: 5px;
}

.subscription-popup a.btn.btn-dark{
margin-right: 5px;
}
p#subscription-popup-description {
    font-weight: 400;
    color: #536477;
    margin-bottom: 20px;
    letter-spacing: 0;
    font-size: 18px;
}

:focus-visible{
outline: none;
}
a.btn.btn-dark
 {
    border-radius: 0px;
    background-color: #1e3a5f;
    border-color: #1e3a5f;
    text-transform: uppercase;
        display: inline-flex;
        flex: 1 1 130px;
        align-items: center;
        justify-content: center;
        gap: 9px;
        /* min-height: 46px; */
        padding: 12px 18px;
        border: 1px solid #243f63;
        border-radius: 0px;
        font-size: 13px;
letter-spacing: .5px;
        font-weight: 600;
        line-height: 1.35;
        text-align: center;
        text-decoration: none;
        transition: background .18s ease, border-color .18s ease, box-shadow .18s ease;
}
a.btn:hover,
a.btn.btn-outline-dark:hover {
background: #e89145 !important;
    border-color: #e89145 !important;
color: #ffffff !important;
}
a.btn.btn-outline-dark {
    text-transform: uppercase;
        display: inline-flex;
        flex: 1 1 130px;
        align-items: center;
        justify-content: center;
        gap: 9px;
        /* min-height: 46px; */
        padding: 12px 18px;
        border: 1px solid #243f63;
        border-radius: 0px;
        background: #fff;
        color: #243f63;
        font-size: 13px;
letter-spacing: .5px;
        font-weight: 600;
        line-height: 1.35;
        text-align: center;
        text-decoration: none;
        transition: background .18s ease, border-color .18s ease, box-shadow .18s ease;
}
p.magazine-date-label{
margin-bottom: 20px;
}
@media (max-width:405px){
.subscription-popup a.btn.btn-dark{
margin-bottom:10px;
}
}


                </style>
                <script>
                    document.addEventListener('DOMContentLoaded', function () {
                        const popup = document.getElementById('subscription-popup');
                        const showPopup = () => { if (!popup.open) popup.showModal(); };
                        document.getElementById('close-subscription-popup').addEventListener('click', () => popup.close());
                        if ('IntersectionObserver' in window) {
                            const observer = new IntersectionObserver(entries => {
                                if (entries.some(entry => entry.isIntersecting)) { observer.disconnect(); showPopup(); }
                            }, { threshold: 0 });
                            observer.observe(document.getElementById('article-paywall'));
                        }
                    });
                </script>
            @endif


            {{-- BUY BUTTON --}}
            @if($article->issue)
                <div class="mt-5">
                    @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
                    @if(auth()->check() && auth()->user()->canReadMagazine($article->issue))
                        <a href="{{ route('user.subscriptions') }}" class="btn btn-outline-dark mb-3">Read from My Dashboard</a>
                    @endif
                    @if($article->issue->prices() && (auth()->guest() || !auth()->user()->hasActiveSubscription()))
                    @include('partials.magazine-purchase-popup', ['magazineIssue' => $article->issue])
                    @endif
                </div>
            @endif

        </div>

    </div>

</div>

<style>
    .article-page,
    .article-page .row,
    .article-page [class*="col-"] {
        min-width: 0;
    }

    .article-page {
        width: 100%;
        overflow-x: clip;
    }

    .article-page .article-editor-content,
    .article-page .article-editor-content * {
        max-width: 100%;
        overflow-wrap: anywhere;
    }

    .article-page .article-editor-content img,
    .article-page .article-editor-content video,
    .article-page .article-editor-content iframe {
        max-width: 100%;
        height: auto;
    }

    .article-page .article-editor-content table {
        display: block;
        width: 100%;
        max-width: 100%;
        overflow-x: auto;
    }
</style>

@endsection
