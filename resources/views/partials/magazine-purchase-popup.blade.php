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
    #print-purchase-dialog { width: min(480px, calc(100vw - 32px)); max-height: 90vh; overflow: auto; border: 0; border-radius: 0px; padding: 32px; box-shadow: 0 20px 70px #0004; }
    #print-purchase-dialog::backdrop { background: #10243bb3; }
    .print-purchase-heading { display: flex; justify-content: space-between; gap: 20px; align-items: start; }
    .print-purchase-heading h2 { font-size: 24px; margin: 0; }
    .print-purchase-eyebrow { color: #e89145; font-size: 12px; font-weight: 600; letter-spacing: .12em; margin: 0 0 8px; }
    .print-purchase-close { border: 0; background: transparent; font-size: 30px; line-height: 1; cursor: pointer; }
    .print-purchase-intro { color: #66717d; margin: 12px 0 24px; }
    body:has(#print-purchase-dialog[open]) { overflow: hidden; }
.btn{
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
color: #fff;
}
.btn:hover{
background-color: #e89145;
    border-color: #e89145;
}
</style>
