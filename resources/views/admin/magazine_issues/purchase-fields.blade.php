<div class="form-group">
    <label>Publication date</label>
    <input type="datetime-local" name="published_at" class="form-control" value="{{ old('published_at', isset($magazineIssue) ? $magazineIssue->published_at?->format('Y-m-d\TH:i') : '') }}">
</div>
<div class="form-group">
    <h5>Single magazine purchase ({{ strtoupper(config('services.stripe.currency', 'usd')) }})</h5>
    <!-- <label for="print_price">Print price</label> -->
    <input id="print_price" type="number" name="print_price" min="0.01" max="99999999.99" step="0.01" class="form-control mb-2" value="{{ old('print_price', $magazineIssue->print_price ?? '') }}" placeholder="Not offered">
</div>
@if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
