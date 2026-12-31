@extends('layouts.frontend')

@section('title', $category->category_name)

@section('content')

{{-- ========================= --}}
{{-- CATEGORY HERO IMAGE --}}
{{-- ========================= --}}
@php
    $bannerPath = $category->banner_image ? public_path($category->banner_image) : null;
    $hasBannerImage = $category->banner_image && file_exists($bannerPath);
@endphp

@if($hasBannerImage)
<div class="category-hero-wrap">
    <img src="{{ \App\Support\VersionedAsset::url($category->banner_image) }}"
         alt="{{ $category->category_name }}"
         class="category-hero-image">
</div>
@endif


{{-- ========================= --}}
{{-- CATEGORY TITLE + DESC --}}
{{-- ========================= --}}
<div class="category-page">
<div class="container category-title-wrap mb-5">

    @if($category->category_subtitle)
        <h1>
            {{ $category->category_subtitle }}
        </h1>
    @else
        <h1>
            {{ $category->category_name }}
        </h1>
    @endif

    @if($category->subtitle_description)
        <p>
            {{ $category->subtitle_description }}
        </p>
    @endif

</div>

</div>



{{-- ========================= --}}
{{-- ARTICLES GRID --}}
{{-- ========================= --}}
<div class="container category-content-wrap">

<div class="row">

@foreach($articles as $article)

<div class="col-lg-3 col-md-4 col-sm-6 mb-4">

    <div class="card h-100 shadow-sm border-0">

        <img src="{{ \App\Support\VersionedAsset::url($article->article_featured_image_url ?: $article->featured_image_url) }}"
             class="card-img-top"
             style="height:450px; object-fit:cover;">

        <div class="card-body d-flex flex-column">

            @if($article->date_label)<p class="magazine-date-label">{{ $article->date_label }}</p>@endif

            <h6 class="fw-bold">
                {{ $article->title }}
            </h6>

            <p class="text-muted small flex-grow-1">
                {{ \Illuminate\Support\Str::limit(strip_tags($article->summary), 90) }}
            </p>

            @include('partials.home-magazine-actions', ['article' => $article])

        </div>

    </div>

</div>

@endforeach

</div>


{{-- ========================= --}}
{{-- PAGINATION --}}
{{-- ========================= --}}
<div class="d-flex justify-content-center mt-4">
    {{ $articles->links('pagination::bootstrap-5') }}
</div>

</div>



{{-- ========================= --}}
{{-- CATEGORY SLIDER (BOTTOM) --}}
{{-- ========================= --}}
@if($category->bannerSliders->count())

<div class="container-fluid mt-5">

<div id="categorySlider"
     class="carousel slide"
     data-bs-ride="carousel" style="margin-top:10px">

<div class="carousel-inner">

@foreach($category->bannerSliders as $key=>$slider)

<div class="carousel-item {{ $key==0?'active':'' }}">

@if($slider->link)
<a href="{{ $slider->link }}">
@endif

<img src="{{ \App\Support\VersionedAsset::url($slider->image) }}"
     class="d-block w-100"
     style=" object-fit:cover;">

@if($slider->link)
</a>
@endif

</div>

@endforeach

</div>

<button class="carousel-control-prev"
        type="button"
        data-bs-target="#categorySlider"
        data-bs-slide="prev">
<span class="carousel-control-prev-icon"></span>
</button>

<button class="carousel-control-next"
        type="button"
        data-bs-target="#categorySlider"
        data-bs-slide="next">
<span class="carousel-control-next-icon"></span>
</button>

</div>

</div>

@endif

@push('styles')
<style>
    .category-hero-wrap {
        width: calc(100% - 102px);
        margin: 0 auto 96px;
padding-top: 35px;
    }

    .category-hero-image {
        display: block;
        width: 100%;
        height: auto;
    }

    .category-page {
        padding: 0 0 20px;
        background: #fff;
    }

    .category-title-wrap,
    .category-content-wrap {
        max-width: none;
        padding-left: 51px;
        padding-right: 51px;
    }

    .category-title-wrap {
        text-align: left;
    }

    .category-title-wrap h1 {
        margin: 0 0 24px;
        color: #000;
        font-size: 33px;
        font-weight: 600;
        letter-spacing: 0;
text-transform: uppercase;
        line-height: 1.18;
    }
.card-body.d-flex.flex-column {
    padding: 22px;
    border-top: 4px solid #d5a64b;
    background: linear-gradient(145deg, #f8f5ef 0%, #eee8df 100%);
}
ul.pagination {
    margin-left: 15px;
    gap: 9px;
}
    .category-title-wrap p {
        max-width: none;
        margin: 0;
        color: #000;
letter-spacing: -.2px;
        font-size: 17px;
        max-width: 1200px;
        line-height: 1.5;
    }
    .card-body.d-flex.flex-column h6 {
    font-weight: 500 !important;
    font-size: 22px;
color: #000000;
    line-height: 1.4;
letter-spacing: -.2px;
}

    .category-content-wrap .card {
        border-radius: 0px;
    border: 1px solid #e6ded4 !important;
        overflow: hidden;
    }
.card-img, .card-img-top{
    height:auto !important;
aspect-ratio: 3 / 4;
border-radius: 0px !important;
}
    .category-content-wrap .card .card-body {
        padding: 22px;
        border-top: 4px solid #d5a64b;
        background: #f4f4f4;
}
    .category-content-wrap .card  .btn {
    border: none;
    color: white;
    background-color: #213f61;
    border-radius: 0px;
    font-size: 17px;
    padding: 14px 20px;
}
 .category-content-wrap .card  .btn:hover {
    background-color: #e88939;
}
    .category-content-wrap .magazine-actions {
        display:flex; flex-wrap:wrap; gap:8px; margin-top:auto;
    }
    .category-content-wrap .magazine-action {
text-transform:uppercase;
        display:inline-flex; flex:1 1 130px; align-items:center; justify-content:center; gap:7px;
        padding:10px 10px;  border:1px solid #243f63; border-radius:0px;
        color:#243f63; background:#fff; font-size:14px; font-weight:600; text-align:center; text-decoration:none;
line-height:1.35;
    }
    .category-content-wrap .magazine-action--subscribe { background:#243f63; color:#fff; }
    .category-content-wrap .magazine-action:hover {
    background: #e89145;
    color: #ffffff;
    border-color: transparent;
     }
    .category-content-wrap .magazine-action:focus-visible { outline:3px solid #e6ac4c; outline-offset:3px; }
    .category-content-wrap .magazine-action[aria-disabled="true"] { opacity:.55; cursor:not-allowed; }

    @media (max-width: 575.98px) {
        .category-page {
            padding-top: 22px;
        }

        .category-hero-wrap {
            width: calc(100% - 24px);
            margin-bottom: 44px;
        }
        .category-title-wrap,
        .category-content-wrap {
            padding-left: 20px;
            padding-right: 20px;
        }
    }
</style>
@endpush

@endsection
