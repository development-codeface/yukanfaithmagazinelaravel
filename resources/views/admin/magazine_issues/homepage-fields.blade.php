<fieldset class="form-group">
    <legend style="font-size: 1rem">Homepage magazine section</legend>
    @foreach(['latest' => 'Latest magazine', 'past' => 'Past magazine'] as $value => $label)
        <label class="mr-3"><input type="radio" name="homepage_section" value="{{ $value }}" @checked(old('homepage_section', $magazineIssue->homepage_section ?? null) === $value)> {{ $label }}</label>
    @endforeach
    @error('homepage_section')<div class="text-danger">{{ $message }}</div>@enderror
</fieldset>
<div class="form-group">
    <label for="homepage_article_id">Article for Read Article button</label>
    <select name="homepage_article_id" id="homepage_article_id" class="form-control select2">
        <option value="">Select an article</option>
        @foreach($articles as $article)
            <option value="{{ $article->id }}" @selected((string) old('homepage_article_id', $magazineIssue->homepage_article_id ?? '') === (string) $article->id)>{{ $article->title }}{{ $article->status !== 'published' ? ' ('.$article->status.')' : '' }}</option>
        @endforeach
    </select>
    <small>The Read Article button appears when the selected article is published.</small>
    @error('homepage_article_id')<div class="text-danger">{{ $message }}</div>@enderror
</div>
