<dialog id="subscription-alert-dialog" class="subscription-alert-dialog" aria-labelledby="subscription-alert-title" aria-describedby="subscription-alert-message">
    <div class="subscription-alert-content">
        <h2 id="subscription-alert-title"></h2>
        <div id="subscription-alert-message"></div>
        <div class="subscription-alert-actions">
            <button type="button" class="subscription-alert-secondary" id="subscription-alert-cancel">Cancel</button>
            <button type="button" class="subscription-alert-primary" id="subscription-alert-confirm">OK</button>
        </div>
    </div>
</dialog>
<noscript>
    @if(session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="alert alert-danger" role="alert">{{ session('error') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger" role="alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
</noscript>
<style>
    .subscription-alert-dialog { width: min(90vw, 480px); border: 0; border-radius: 12px; padding: 0; color: #17243a; box-shadow: 0 20px 60px rgba(0,0,0,.25); }
    .subscription-alert-dialog::backdrop { background: rgba(12, 23, 38, .65); }
    .subscription-alert-content { padding: 30px; }
    .subscription-alert-content h2 { font-size: 23px; font-weight: 700; margin: 0 0 14px; }
    .subscription-alert-content p { margin: 0 0 10px; line-height: 1.5; overflow-wrap: anywhere; }
    .subscription-alert-actions { display: flex; justify-content: flex-end; gap: 10px; margin-top: 24px; }
    .subscription-alert-actions button { border-radius: 5px; padding: 10px 18px; font-weight: 600; cursor: pointer; }
    .subscription-alert-primary { background: #213f61; border: 1px solid #213f61; color: #fff; }
    .subscription-alert-secondary { background: #fff; border: 1px solid #8191a0; color: #213f61; }
    .subscription-alert-secondary[hidden] { display: none; }
</style>
<script>
(() => {
    const dialog = document.getElementById('subscription-alert-dialog');
    const title = document.getElementById('subscription-alert-title');
    const message = document.getElementById('subscription-alert-message');
    const cancel = document.getElementById('subscription-alert-cancel');
    const confirm = document.getElementById('subscription-alert-confirm');
    const approved = new WeakSet();
    const flashSuccess = @json(session('success'));
    const flashError = @json(session('error'));
    const validationErrors = @json($errors->all());
    let onConfirm = null;

    function showPopup(heading, messages, confirmation, callback) {
        if (typeof dialog.showModal !== 'function') {
            const text = messages.join('\n');
            if (confirmation ? window.confirm(text) : (window.alert(text), false)) callback?.();
            return;
        }
        title.textContent = heading;
        message.replaceChildren();
        messages.forEach(text => { const line = document.createElement('p'); line.textContent = text; message.appendChild(line); });
        cancel.hidden = !confirmation;
        confirm.textContent = confirmation ? 'Confirm' : 'OK';
        onConfirm = callback || null;
        dialog.showModal();
        (confirmation ? cancel : confirm).focus();
    }
    cancel.addEventListener('click', () => { onConfirm = null; dialog.close(); });
    dialog.addEventListener('cancel', () => { onConfirm = null; });
    confirm.addEventListener('click', () => { const callback = onConfirm; onConfirm = null; dialog.close(); callback?.(); });

    document.addEventListener('submit', event => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || form.id === 'delivery-form') return;
        if (approved.has(form)) { approved.delete(form); return; }
        const path = new URL(form.action, location.href).pathname;
        const isCancel = /cancel/.test(path);
        const isUpgrade = form.hasAttribute('data-confirm-upgrade') || /upgrade|trial-change|\/prepaid(?:\/|$)/.test(path);
        if (!isCancel && !isUpgrade) return;
        event.preventDefault();
        event.stopImmediatePropagation();
        const submitter = event.submitter;
        showPopup(isCancel ? 'Confirm cancellation' : 'Confirm plan change', [isCancel
            ? 'Do you want to cancel this plan or scheduled change? Check the dates shown on your account.'
            : 'Do you want to continue with this plan change? Please review the price and billing dates shown.'], true, () => {
                approved.add(form);
                if (submitter && submitter.form === form) form.requestSubmit(submitter);
                else form.requestSubmit();
            });
    }, true);

    const messages = [flashError, ...validationErrors, flashSuccess].filter(Boolean);
    if (messages.length) showPopup(flashError || validationErrors.length ? 'Please check' : 'Success', messages, false);
})();
</script>
