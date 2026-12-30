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
    @if(session('subscription_notice') === 'trial_started')<div class="alert alert-success" role="status"><strong>You’re All Set! <br>Free Trial Activated</strong><p>Your payment method has been successfully added, and your 7-day free trial has begun. Enjoy unlimited access to our magazines.</p><a href="{{ route('home') }}">Start reading</a></div>@endif
    @if(session('subscription_notice') === 'upgraded')<div class="alert alert-success" role="status">Your subscription has been successfully updated. You can review your updated plan details in your account.</div>@endif
    @if(session('subscription_notice') === 'activated')<div class="alert alert-success" role="status">Your subscription is active. <a href="{{ route('home') }}">Start reading</a></div>@endif
    @if(session('subscription_notice') === 'canceled')<div class="alert alert-success" role="status">Your automatic renewal has been canceled. Thank you for being part of the YuKanFaith family. We hope to welcome you back soon.</div>@endif
    @if(session('subscription_notice') === 'checkout_canceled')<div class="alert alert-success" role="status">Your pending checkout has been canceled. <a href="{{ route('user.subscriptions') }}">Back to Subscription</a></div>@endif
    @if(session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="alert alert-danger" role="alert">{{ session('error') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger" role="alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
</noscript>
<style>
    .subscription-alert-dialog { width: min(90vw, 480px); border: 0; border-radius: 0px; padding: 0; color: #17243a; box-shadow: 0 20px 60px rgba(0,0,0,.25); }
    .subscription-alert-dialog::backdrop { background: rgba(12, 23, 38, .65); }
    .subscription-alert-content { padding: 30px; }
    .subscription-alert-content h2 { font-size: 25px;     width: 71%; font-weight: 600; margin: 0 0 10px; }
    .subscription-alert-content p { margin: 0 0 10px;     font-size: 15px;
    width: 85%;line-height: 1.5; overflow-wrap: anywhere; }
    .subscription-alert-actions { display: flex; justify-content: flex-start; gap: 10px; margin-top: 24px; }
    .subscription-alert-actions button { border-radius: 0px; padding: 10px 14px; font-weight: 600; cursor: pointer; text-transform: uppercase;
    font-size: 13px;
    letter-spacing: .5px;}
    .subscription-alert-primary { background: #213f61; border: 1px solid #213f61; color: #fff; }
    .subscription-alert-secondary { background: #fff; border: 1px solid #8191a0; color: #213f61; }
    .subscription-alert-secondary[hidden] { display: none; }
.subscription-alert-actions button:hover { background: #e88939; border-color: #e88939; color: #fff; }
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
    const subscriptionNotice = @json(session('subscription_notice'));
    const subscriptionAction = @json(session('subscription_action'));
    const readingUrl = @json(route('home'));
    const subscriptionUrl = @json(route('user.subscriptions'));
    const validationErrors = @json($errors->all());
    let onConfirm = null;

    function showPopup(heading, messages, confirmation, callback, confirmLabel = null, cancelLabel = null) {
        if (typeof dialog.showModal !== 'function') {
            const text = messages.join('\n');
            if (confirmation) { if (window.confirm(text)) callback?.(); }
            else { window.alert(text); callback?.(); }
            return;
        }
        title.textContent = heading;
        message.replaceChildren();
        messages.forEach(text => { const line = document.createElement('p'); line.textContent = text; message.appendChild(line); });
        cancel.hidden = !confirmation;
        confirm.textContent = confirmLabel || (confirmation ? 'Confirm' : 'OK');
        cancel.textContent = cancelLabel || 'Cancel';
        onConfirm = callback || null;
        dialog.showModal();
        (confirmation ? cancel : confirm).focus();
    }
    cancel.addEventListener('click', () => { onConfirm = null; dialog.close(); });
    dialog.addEventListener('cancel', () => { onConfirm = null; });
    confirm.addEventListener('click', () => { const callback = onConfirm; onConfirm = null; dialog.close(); callback?.(); });

    document.addEventListener('submit', event => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || form.id === 'delivery-form' || form.hasAttribute('data-confirmed-upgrade')) return;
        if (approved.has(form)) { approved.delete(form); return; }
        const path = new URL(form.action, location.href).pathname;
        const isCancel = /cancel/.test(path);
        const isUpgrade = form.hasAttribute('data-confirm-upgrade') || /upgrade|trial-change|\/prepaid(?:\/|$)/.test(path);
        if (!isCancel && !isUpgrade) return;
        event.preventDefault();
        event.stopImmediatePropagation();
        const submitter = event.submitter;
        const isPlanCancellation = /\/(?:magazine-subscription|founders-circle)\/[^/]+\/cancel$/.test(path);
        showPopup(isPlanCancellation ? 'Confirm Cancellation' : (isCancel ? 'Confirm cancellation' : 'Confirm Plan Upgrade'), [isPlanCancellation
            ? 'Are you sure you want to cancel your subscription? Your subscription will no longer renew automatically.'
            : (isCancel ? 'Do you want to cancel this plan or scheduled change? Check the dates shown on your account.'
                : 'Are you sure you want to upgrade your subscription? Your new plan benefits and updated billing terms will apply once the upgrade takes effect.')], true, () => {
                approved.add(form);
                if (submitter && submitter.form === form) form.requestSubmit(submitter);
                else form.requestSubmit();
            }, isPlanCancellation ? 'Confirm Cancellation' : (isCancel ? 'Confirm' : 'Confirm Upgrade'),
            isPlanCancellation ? 'Keep My Subscription' : (isCancel ? 'Keep current plan' : 'Keep Current Plan'));
    }, true);

    const messages = [flashError, ...validationErrors, flashSuccess].filter(Boolean);
    if (messages.length) {
        const action = !flashError && !validationErrors.length ? subscriptionAction : null;
        showPopup(flashError || validationErrors.length ? 'Please check' : 'Success', messages, false,
            action === 'upgraded' ? () => { window.location.href = readingUrl; } : (action === 'canceled' ? () => { window.location.href = subscriptionUrl; } : null),
            action === 'upgraded' ? 'START READING' : (action === 'canceled' ? 'BACK TO SUBSCRIPTION' : null));
    }
    else if (subscriptionNotice === 'trial_started') showPopup('You’re All Set ! Free Trial Activated',
        ['Your payment method has been successfully added, and your 7-day free trial has begun. Enjoy unlimited access to our magazines.'],
        false, () => { window.location.href = readingUrl; }, 'START READING');
    else if (subscriptionNotice === 'upgraded') showPopup('You’re All Set! Subscription Updated',
        ['Your subscription has been successfully updated. You can review your updated plan details in your account.'], false, () => { window.location.href = readingUrl; }, 'START READING');
    else if (subscriptionNotice === 'activated') showPopup('You’re All Set! Subscription Active',
        ['Your subscription is active. Enjoy access to our magazines.'], false, () => { window.location.href = readingUrl; }, 'START READING');
    else if (subscriptionNotice === 'canceled') showPopup('We’ll Miss You!',
        ['Your automatic renewal has been canceled. Thank you for being part of the YuKanFaith family. We hope to welcome you back soon.'], false, () => { window.location.href = subscriptionUrl; }, 'BACK TO SUBSCRIPTION');
    else if (subscriptionNotice === 'checkout_canceled') showPopup('Checkout canceled',
        ['Your pending checkout has been canceled.'], false, () => { window.location.href = subscriptionUrl; }, 'BACK TO SUBSCRIPTION');
})();
</script>
