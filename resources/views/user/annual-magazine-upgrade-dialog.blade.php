<dialog id="annual-upgrade-dialog" class="annual-upgrade-dialog" aria-labelledby="annual-upgrade-title">
    <div class="annual-upgrade-content">
        @include('user.annual-magazine-upgrade-details', ['upgrade' => $upgrade])
    </div>
</dialog>
<noscript>
    <section class="annual-upgrade-content" aria-label="Confirm your upgrade">
        @include('user.annual-magazine-upgrade-details', ['upgrade' => $upgrade])
    </section>
</noscript>
<style>
    .annual-upgrade-dialog { width: min(90vw, 560px); max-height: 90vh; border: 0; padding: 0; color: #17243a; box-shadow: 0 20px 60px rgba(0,0,0,.25); }
    .annual-upgrade-dialog::backdrop { background: rgba(12,23,38,.65); }
    .annual-upgrade-content { padding: 30px; background: #fff; }
    .annual-upgrade-content h2 { font-size: 25px; margin: 0 0 15px; }
    .annual-upgrade-content p { font-size: 15px; line-height: 1.5; }
    .annual-upgrade-actions { display: flex; flex-wrap: wrap; gap: 10px; margin-top: 24px; }
    .annual-upgrade-actions .annual-upgrade-pay { background: #213f61; border: 1px solid #213f61; color: #fff; padding: 10px 18px; font-weight: 600; }
    .annual-upgrade-actions .annual-upgrade-pay:hover { background: #172d47; color: #fff; }
    .annual-upgrade-actions .annual-upgrade-back { background: #fff; border: 1px solid #8191a0; color: #213f61; padding: 10px 18px; }
</style>
<script>
    (() => {
        const dialog = document.getElementById('annual-upgrade-dialog');
        if (typeof dialog.showModal === 'function') dialog.showModal();
        else dialog.setAttribute('open', '');
    })();
</script>
