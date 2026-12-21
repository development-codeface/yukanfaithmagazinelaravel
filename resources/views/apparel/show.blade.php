@extends('apparel.layout')
@section('title', $product->name)
@section('content')
@php
    $gallery = $product->images->concat($product->variants->flatMap->images)->unique('id')->values();
    $firstVariant = $product->variants->first(fn ($v) => $v->stock > 0) ?? $product->variants->first();
    $initialImage = $firstVariant?->images->first() ?? $gallery->first();
    $variantData = $product->variants->map(fn ($variant) => [
        'id' => $variant->id, 'stock' => $variant->stock, 'price' => $variant->price ?? $product->price,
        'options' => collect($variant->selectionOptions())->map(function ($option) use ($variant) {
            if ($option['type'] === 'color') $option['hex'] = $variant->colorSwatch()['hex'] ?? null;
            return $option;
        })->all(),
        'images' => $variant->images->map(fn ($image) => $image->id)->values()->all(),
    ])->values();
@endphp
<div class="product-layout">
    <section class="gallery" aria-label="Product images">
        <div class="main-image">@if($initialImage)<img id="main-image" src="{{ \App\Support\VersionedAsset::url($initialImage->image_path) }}" alt="{{ $initialImage->alt_text ?: $product->name }}">@else<span>Image coming soon</span>@endif</div>
        <div class="thumbnails">
            @foreach($gallery as $image)<button type="button" class="thumbnail" data-image-id="{{ $image->id }}" data-variant-id="{{ $image->apparel_product_variant_id }}" data-image="{{ \App\Support\VersionedAsset::url($image->image_path) }}" data-alt="{{ $image->alt_text ?: $product->name }}" aria-label="View product image {{ $loop->iteration }}" aria-pressed="{{ $image->id === $initialImage?->id ? 'true' : 'false' }}"><img src="{{ \App\Support\VersionedAsset::url($image->image_path) }}" alt="" loading="lazy"></button>@endforeach
        </div>
    </section>
    <section class="product-info">
        <h1>{{ $product->name }}</h1>
        <p class="product-price" id="product-price">{{ \App\Support\ApparelMoney::prefix() }}{{ number_format($firstVariant?->price ?? $product->price, 2) }}</p>
        <form method="post" action="{{ route('apparel.cart.add', $product->slug) }}" id="purchase-form">
            @csrf
            @if($product->variants->isNotEmpty())
                <script type="application/json" id="product-variants">{!! json_encode($variantData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
<div class="product-purchase-details">
                <div id="variant-selectors"></div>
                <fieldset class="variant-options"><legend>Choose an option</legend>
                @foreach($product->variants as $variant)
                    @php($label = $variant->optionValues->map(fn ($v) => $v->option->name.': '.$v->value)->implode(' / ') ?: ($variant->option_value ?: trim(($variant->color_name ?? '').' '.($variant->size ?? ''))) ?: 'Standard')
                    <label class="variant-option"><input type="radio" name="variant_id" value="{{ $variant->id }}" data-price="{{ $variant->price ?? $product->price }}" data-stock="{{ $variant->stock }}" data-image="{{ $variant->images->first() ? \App\Support\VersionedAsset::url($variant->images->first()->image_path) : ($gallery->first() ? \App\Support\VersionedAsset::url($gallery->first()->image_path) : '') }}" @checked($variant->id === $firstVariant?->id) @disabled($variant->stock < 1) required><span>{{ $label }}{{ $variant->stock < 1 ? ' — Sold out' : '' }}</span></label>
                @endforeach
                </fieldset>
            @endif
            @include('apparel.partials.size-guide')
<div class="quantity">
            <label for="quantity" class="quantity-label">Quantity</label>
            <div class="quantity-control"><button type="button" data-step="-1" aria-label="Decrease quantity">&minus;</button><input type="number" name="quantity" id="quantity" value="1" min="1" max="{{ min(99, max(1, $firstVariant?->stock ?? $product->stock)) }}" required><button type="button" data-step="1" aria-label="Increase quantity">+</button></div>
</div>
</div>
            <button class="add-button" type="submit" @disabled(($firstVariant?->stock ?? $product->stock) < 1)>{{ ($firstVariant?->stock ?? $product->stock) < 1 ? 'Sold out' : 'Add to cart' }}</button>
        </form>
        @if($product->return_policy)<a class="return-link" href="#return-policy">&#8634; Return policy &middot; See details</a>@endif
        @if($product->description || $product->short_description)<section class="about-product"><h2>About the product</h2><div class="prose">{{ strip_tags($product->description ?: $product->short_description) }}</div></section>@endif
        @if($product->detail_sections)
        <details class="product-detail product-detail-sections" open><summary id="product-details-heading">Product details</summary>
            <div class="product-details-grid">
            @foreach($product->detail_sections as $detail)
            <article class="product-detail-row">
                @if(!empty($detail['icon_image_path']))
                    <img class="product-detail-icon product-detail-icon-image" src="{{ \App\Support\VersionedAsset::url($detail['icon_image_path']) }}" alt="" loading="lazy" width="60" height="60">
                @else
                    @include('apparel.partials.detail-icon', ['icon' => $detail['icon'] ?? 'info'])
                @endif
                <div><h3>{{ $detail['title'] }}</h3><div class="prose">{{ $detail['content'] }}</div></div>
            </article>
            @endforeach
            </div>
        </details>
        @endif
        @foreach(['product_details' => 'Product details', 'care_instructions' => 'Care Instructions', 'shipping_delivery' => 'Shipping & delivery', 'return_policy' => 'Return policy'] as $field => $heading)
            @if($product->$field && ($field !== 'product_details' || !$product->detail_sections))<details class="product-detail" id="{{ str_replace('_', '-', $field) }}" @if($loop->first) open @endif><summary>{{ $heading }}</summary><div class="prose">{{ strip_tags($product->$field) }}</div></details>@endif
        @endforeach
    </section>
</div>
@endsection
