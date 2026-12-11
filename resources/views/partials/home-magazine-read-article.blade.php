<div class="magazine-actions">
    <a class="magazine-action magazine-action--read" href="{{ auth()->check() ? route('user.article', $article) : route('frontend.article', $article) }}">
        <span>Read Article</span>
    </a>
</div>
