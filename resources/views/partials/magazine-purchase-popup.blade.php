<button type="button" class="btn btn-outline-dark mt-4" aria-haspopup="dialog" onclick="document.getElementById('print-purchase-dialog').showModal()">Buy this Magazine</button>
@guest
    <a class="btn btn-dark mt-4 ms-2" href="{{ route('user.subscriptions') }}#memberships">Subscribe</a>
    <a class="btn btn-dark mt-4 ms-2" href="{{ route('register') }}">Sign up</a>
@endguest
<dialog id="print-purchase-dialog" aria-labelledby="print-purchase-title">
    <div class="print-purchase-heading">
        <div><p class="print-purchase-eyebrow">PRINT EDITION</p><h2 id="print-purchase-title">{{ $magazineIssue->title }}</h2></div>
        <form method="dialog"><button type="submit" class="print-purchase-close" aria-label="Close">&times;</button></form>
    </div>
    @if($magazineIssue->cover_image)<img src="{{ \App\Support\VersionedAsset::url($magazineIssue->cover_image) }}" alt="" style="display:block;max-width:150px;max-height:200px;object-fit:cover;margin:16px 0;border-radius:8px">@endif
    <p class="print-purchase-intro">Get this magazine delivered to your door.</p>
    @include('partials.magazine-payment', ['magazineIssue' => $magazineIssue])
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
