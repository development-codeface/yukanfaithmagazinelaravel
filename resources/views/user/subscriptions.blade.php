@extends('layouts.frontend')
@section('title', 'Subscriptions & Magazines')
@section('content')
    <div class="pricing-page">
        <div class="container">
            @if (session('success'))
                <div class="alert alert-success">{{ session('success') }}</div>
            @endif
            @if (session('error'))
                <div class="alert alert-danger">{{ session('error') }}</div>
            @endif
            @if ($errors->any())
                <div class="alert alert-danger" role="alert">
                    @foreach ($errors->all() as $error)
                        <p class="mb-1">{{ $error }}</p>
                    @endforeach
                </div>
            @endif
            @auth
                <nav class="dashboard-tabs" role="tablist" aria-label="Account sections">
                    <button type="button" role="tab" id="tab-subscription" aria-controls="panel-subscription" aria-selected="true">My Subscription</button>
                    <button type="button" role="tab" id="tab-library" aria-controls="panel-library" aria-selected="false" tabindex="-1">My Library</button>
                    <button type="button" role="tab" id="tab-purchases" aria-controls="panel-purchases" aria-selected="false" tabindex="-1">Purchased Magazines</button>
                </nav>
                <div id="panel-subscription" role="tabpanel" aria-labelledby="tab-subscription">
                    @include('partials.account-summary')
            @endauth
            {{-- @guest<header class="pricing-heading">
                    <h1>Subscriptions</h1>
            </header>@endguest --}}
            @if ($selectedMagazine)
                <section class="selected-magazine" aria-labelledby="selected-title">
                    <div>
                        <p class="pricing-eyebrow">Your selected magazine</p>
                        <h2 id="selected-title">{{ $selectedMagazine->title }}</h2>
                        @if($selectedMagazine->cover_image)<img src="{{ asset($selectedMagazine->cover_image) }}" alt="" class="library-cover">@endif
                        <p>{{ $selectedMagazine->issue_date?->format('F Y') }}</p>
                    </div>
                    <div class="selected-magazine-action">
                        @if ($selectedMagazineCanRead)
                            <p>Already included in your library</p>
                            <a class="btn btn-dark" href="{{ route('user.magazine.reader', $selectedMagazine) }}" target="_blank" rel="noopener noreferrer">Read
                                Magazine</a>
                        @elseif(!$selectedMagazine->prices())
                            <p>Available with an eligible digital package.</p>
                            <a href="#memberships" class="btn btn-outline-dark">Subscribe</a>
                        @endif
                        @if ($selectedMagazine->prices() && auth()->check() && !auth()->user()->hasActiveSubscription())
                            @include('partials.magazine-payment', [
                                'magazineIssue' => $selectedMagazine,
                                'showSubscribe' => true,
                            ])
                        @elseif($selectedMagazine->prices() && auth()->guest())
                            <a class="btn btn-dark" href="{{ route('login') }}">Sign in</a>
                        @endif
                    </div>
                    @unless ($selectedMagazineCanRead)
                        <p class="coverage-note">Digital packages include all magazines while active. Print-only purchases do
                            not include online access.</p>
                    @endunless
                </section>
            @endif

            <section id="memberships">
                @if ($trialEnrollment && !$trialEnrollment->cancel_requested && in_array($trialEnrollment->status, ['pending', 'trialing']))
                    <p class="small text-muted">Choosing another package automatically cancels trial auto-debit.</p>
                @endif
                <div class="pricing-section-heading">
                    <h2>Choose a plan</h2>
                    <span>All prices in USD.</span>
                </div>
                <div class="package-grid">
                    @forelse ($plans->filter(fn ($plan) => count($plan->prices())) as $plan)
                        @if ($plan->isTrial() && (!auth()->check() || !auth()->user()->hasPaidSubscription()))
                            @include('user.trial-card')
                        @elseif (!$plan->isTrial())
                            @include('user.package-card')
                        @endif
                    @empty
                        <p class="pricing-empty">No subscription packages are available yet.</p>
                    @endforelse
                </div>
            </section>
            @auth
                </div>
                <div id="panel-library" role="tabpanel" aria-labelledby="tab-library">@include('user.reading-library')</div>
                <div id="panel-purchases" role="tabpanel" aria-labelledby="tab-purchases">@include('user.purchased-magazines')</div>
            @endauth
        </div>
    </div>
    <dialog id="delivery-dialog" aria-labelledby="delivery-title">
        <form method="POST" id="delivery-form">
            @csrf
            <input type="hidden" name="delivery_type" id="delivery-type">
            <input type="hidden" name="include_support" id="delivery-support" value="0">
            <h2 id="delivery-title">Print delivery address</h2>
            <p>Delivery is included in your selected package price.</p>
            @foreach (\App\Support\PrintDelivery::FIELDS as $field)
                <label class="d-block mb-2">
                    {{ ['name' => 'Recipient name', 'phone' => 'Phone', 'line1' => 'Address line 1', 'line2' => 'Address line 2 (optional)', 'city' => 'City', 'state' => 'State / Province', 'postal_code' => 'Postal code', 'country' => 'Country'][$field] }}
                    <input class="form-control" name="delivery_address[{{ $field }}]"
                        value="{{ old('delivery_address.' . $field) }}" maxlength="200"
                        {{ $field !== 'line2' ? 'required' : '' }}
                        autocomplete="{{ ['name' => 'shipping name', 'phone' => 'shipping tel', 'line1' => 'shipping address-line1', 'line2' => 'shipping address-line2', 'city' => 'shipping address-level2', 'state' => 'shipping address-level1', 'postal_code' => 'shipping postal-code', 'country' => 'shipping country-name'][$field] }}">
                </label>
            @endforeach
            <button class="btn btn-dark" type="submit">Continue to checkout</button>
            <button class="btn btn-outline-secondary" type="button"
                onclick="document.getElementById('delivery-dialog').close()">Cancel</button>
        </form>
    </dialog>
    <script>
        (() => {
            const tablist = document.querySelector('.dashboard-tabs');
            if (!tablist) return;
            const tabs = [...tablist.querySelectorAll('[role="tab"]')];
            const select = (tab, updateHash = false) => {
                tabs.forEach(item => {
                    const active = item === tab;
                    item.setAttribute('aria-selected', String(active));
                    item.tabIndex = active ? 0 : -1;
                    document.getElementById(item.getAttribute('aria-controls')).hidden = !active;
                });
                if (updateHash) history.replaceState(null, '', tab === tabs[1] ? '#my-library' : tab === tabs[2] ? '#magazines' : '#memberships');
            };
            const selectHash = () => {
                const hash = location.hash;
                select(hash === '#my-library' ? tabs[1] : hash === '#magazines' ? tabs[2] : tabs[0]);
            };
            tabs.forEach((tab, index) => {
                tab.addEventListener('click', () => select(tab, true));
                tab.addEventListener('keydown', event => {
                    let next;
                    if (event.key === 'ArrowRight') next = (index + 1) % tabs.length;
                    if (event.key === 'ArrowLeft') next = (index + tabs.length - 1) % tabs.length;
                    if (event.key === 'Home') next = 0;
                    if (event.key === 'End') next = tabs.length - 1;
                    if (next === undefined) return;
                    event.preventDefault();
                    select(tabs[next], true);
                    tabs[next].focus();
                });
            });
            window.addEventListener('hashchange', selectHash);
            selectHash();
        })();
        function openDeliveryDialog(form) {
            document.getElementById('delivery-form').action = form.action;
            document.getElementById('delivery-type').value = form.querySelector('[name="delivery_type"]').value;
            document.getElementById('delivery-support').value = form.querySelector('[name="include_support"]')?.checked ?
                '1' : '0';
            document.getElementById('delivery-dialog').showModal();
            return false;
        }
        document.querySelectorAll('.package-format-tabs').forEach(tablist => {
            const tabs = [...tablist.querySelectorAll('[role="tab"]')];

            function select(tab) {
                tabs.forEach(button => {
                    const active = button === tab;
                    button.setAttribute('aria-selected', String(active));
                    button.tabIndex = active ? 0 : -1;
                    document.getElementById(button.getAttribute('aria-controls')).hidden = !active;
                });
            }
            tabs.forEach((tab, index) => {
                tab.addEventListener('click', () => select(tab));
                tab.addEventListener('keydown', event => {
                    let next;
                    if (event.key === 'ArrowRight') next = (index + 1) % tabs.length;
                    if (event.key === 'ArrowLeft') next = (index - 1 + tabs.length) % tabs.length;
                    if (event.key === 'Home') next = 0;
                    if (event.key === 'End') next = tabs.length - 1;
                    if (next === undefined) return;
                    event.preventDefault();
                    select(tabs[next]);
                    tabs[next].focus();
                });
            });
        });
    </script>
@endsection
@push('styles')
    <style>
        .dashboard-tabs { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 24px; border-bottom: 1px solid #d9e1e8; }
        .dashboard-tabs button { border: 0; border-bottom: 3px solid transparent; background: transparent; color: #536477; font-weight: 600; padding: 14px 18px; cursor: pointer; }
        .dashboard-tabs button[aria-selected="true"] { color: #213f61; border-bottom-color: #213f61; }
        .dashboard-tabs button:focus-visible { outline: 2px solid #213f61; outline-offset: -2px; }
        .account-summary {
            padding: 32px;
            margin-bottom: 32px;
            border-radius: 0px;
            background: #213f61;
            color: #fff;
        }

        .account-summary h1 {
               text-transform: uppercase;
    margin: 0 0 12px;
    letter-spacing: -.2px;
            font-size: 33px;
            font-weight: 600;
        }


        .ac-details{
    display: flex;
    /* margin-bottom: 35px; */
    gap: 16px;
}

        .account-summary p {
            margin: 6px 0;
    background-color: #e89145;
    border: 1px solid #e89145;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    padding: 30px 40px;
        }
.account-summary p span {
    font-size: 19px;
    font-weight: 600;
}

        [hidden] {
            display: none !important;
        }

        .pricing-page {
            padding: 48px 0 72px;
            background: #f5f5f5;
            color: #171d35;
            min-height: 75vh;
        }

        .pricing-heading {
            max-width: 760px;
            margin-bottom: 32px;
        }

        .pricing-heading h1 {
            font-size: clamp(32px, 4vw, 52px);
            font-weight: 750;
            letter-spacing: -1px;
            margin: 8px 0 16px;
        }

        .pricing-heading p,
        .format-description {
            color: #706762;
        }

        .pricing-heading a,
        .pricing-eyebrow {
            color: #8e2d26;
        }

        .pricing-eyebrow {
            font-size: 12px;
            text-transform: uppercase;
            font-weight: 700;
            letter-spacing: 1px;
            margin-bottom: 8px;
        }

        .pricing-section-heading {
            display: flex;
            align-items: end;
            justify-content: space-between;
            gap: 24px;
            margin-bottom: 24px;
        }

        .pricing-section-heading h2 {
            text-transform: uppercase;
            font-size: clamp(28px, 3vw, 34px);
            font-weight: 700;
            margin: 0;
        }

        .pricing-section-heading>p,
        .pricing-section-heading>span {
            font-size: 14px;
            color: #666;
            margin: 0;
        }

        .selected-magazine {
            display: grid;
            grid-template-columns: 1fr auto;
            gap: 16px 32px;
            border: 1px solid #d9cbc5;
            background: #fcf8f5;
            border-radius: 12px;
            padding: 28px;
            margin-bottom: 48px;
        }

        .selected-magazine h2 {
            font-size: 24px;
        }

        .selected-magazine p {
            margin-bottom: 8px;
        }

        .selected-magazine-action {
            align-self: center;
        }

        .single-price {
            font-size: 28px;
            font-weight: 750;
        }

        .coverage-note {
            grid-column: 1/-1;
            font-size: 13px;
            color: #706762;
            border-top: 1px solid #e5dbd4;
            padding-top: 16px;
        }

        .format-tabs {
            display: inline-flex;
            flex-wrap: wrap;
            border-radius: 32px;
            background: #f1efed;
            padding: 6px;
            gap: 4px;
            margin: 4px 0 16px;
        }

        .format-tabs a {
            padding: 10px 24px;
            border-radius: 28px;
            color: #5d534d;
            text-decoration: none;
            font-weight: 600;
        }

        .format-tabs .active {
            background: #fff;
            color: #201918;
            box-shadow: 0 2px 6px #0000000c;
        }

        .format-description {
            font-size: 14px;
            min-height: 24px;
            margin-bottom: 32px;
        }

        .package-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 22px;
        }

        .package-card {
            display: flex;
            flex-direction: column;
            height: 100%;
            padding: 24px;
            border: 1px solid #dce1e8;
            border-radius: 0px;
            background: #fff;
            box-shadow: 0 8px 20px #17233a12;
            min-height: 420px;
            color: #171d35;
        }

        .package-card:hover {
            border-color: #b9c6d5;
        }

        .package-card-featured {
            position: relative;
            border: 2px solid #f58220;
            background: #fff9f0;
        }

        .package-card-featured::before {
            content: 'BEST VALUE';
            position: absolute;
            top: -13px;
            left: 50%;
            transform: translateX(-50%);
            padding: 5px 12px;
            border: 1px solid #f58220;
            border-radius: 0px;
            background: #fff0d8;
            color: #70400e;
            font-size: 10px;
            font-weight: 700;
            white-space: nowrap;
        }

        .package-badge {
            flex: 0 0 auto;
            border-radius: 0px;
            background: #ffebc9;
            color: #70400e;
            padding: 5px 10px;
            font-size: 11px;
            font-weight: 600;
        }

        .package-badge-muted {
            background: #edf1f5;
            color: #304663;
        }

        .trial-renewal {
            min-height: 42px;
            margin: 12px 0 20px;
            padding: 0;
            list-style: none;
            color: #252b3e;
            font-size: 13px;
            line-height: 1.8;
        }

        .trial-renewal li {
            position: relative;
            padding-left: 20px;
        }

        .trial-renewal li::before {
            content: '✓';
            position: absolute;
            left: 0;
            color: #16804a;
            font-weight: 700;
        }

.package-card .btn{
    padding: 12px 16px;
    background-color: #213f61;
    border-radius: 0px;
    text-transform: none;
}
.package-card .btn:hover{
    /* padding: 12px 16px; */
border-color: #e88939;
background-color: #e88939;
border-radius: 0px;
}

        .package-format-tabs {
            display: flex;
            margin-top: auto;
            background: #f0f2f5;
            padding: 4px;
            border: 1px solid #dfe3e9;
            border-radius: 0px;
            gap: 4px;
            margin: 4px 0 8px;
        }

        .package-format-tabs button {
            flex: 1;
            min-width: 0;
            padding: 10px 4px;
            border: 1px solid transparent;
            border-radius: 0px;
            background: transparent;
            color: #213f61;
            font-size: 14px;
            font-weight: 600;
            text-align: center;
            cursor: pointer;
        }

        .package-format-tabs button[aria-selected="true"] {
            background: #fff;
            border-color: #e2e6ec;
            color: #213f61;
            box-shadow: 0 2px 5px #00000008;
        }

        .package-format-tabs button:focus-visible {
            outline: 2px solid #e89145;
            outline-offset: 2px;
        }

        .package-format-panel {
            flex: 1;
            display: flex;
            flex-direction: column;
        }

        .package-card.current {
            background: #fff9f0;
        }

        .package-card-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 16px;
        }

        .package-card h3 {
            text-transform: uppercase;
            font-size: 21px;
            font-weight: 700;
            letter-spacing: -.3px;
            margin: 0;
        }

        .package-description {
            color: #706762;
            min-height: 48px;
            font-size: 14px;
        }

        .package-price {
            font-size: 40px;
            font-weight: 700;
            letter-spacing: -1.5px;
            margin: 20px 0 0;
        }

        .package-price span {
            font-size: 18px;
            letter-spacing: 0;
            font-weight: 600;
        }

        .package-duration {
            color: #706762;
            border-bottom: 1px solid #e1e5eb;
            padding-bottom: 16px;
            margin-bottom: 14px;
            font-size: 13px;
        }

        .format-label {
            font-size: 0;
            margin: 0;
        }

        .package-card ul {
            padding-left: 0;
            list-style: none;
            line-height: 1.8;
            color: #252b3e;
            margin-bottom: 20px;
        }

        .package-coverage {
            font-size: 13px;
            line-height: 1.6;
        }

        .package-select {
            margin-top: auto;
            padding-top: 10px;
        }

        .package-select .btn {
            padding: 12px 20px;
            font-size: 14px;
            border-radius: 6px;
            font-weight: 600;
        }

        .pricing-empty {
            padding: 32px 0;
        }

        #memberships {
            scroll-margin-top: 32px;
            margin-bottom: 48px;
        }

        @media (prefers-reduced-motion: no-preference) {
            html {
                scroll-behavior: smooth;
            }
        }

        .single-magazine-section {
            scroll-margin-top: 32px;
        }

        .magazine-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 20px;
        }

        .single-magazine-card {
            display: flex;
            justify-content: end;
            flex-direction: column;
            gap: 8px;
            border: 1px solid #e6e1dc;
            border-radius: 0px;
            padding: 24px;
            background: #fff;
        }
        .library-cover {
            margin-bottom: 10px;
            width: 100%; max-width: 240px; aspect-ratio: 4 / 4; object-fit: cover; border-radius: 0px;    height: 400px;
    max-width: 100%; }

        .single-magazine-card h3 {
                font-weight: 500 !important;
    font-size: 22px;
    color: #000000;
    margin-bottom: 0px;
    line-height: 1.4;
    letter-spacing: -.2px;
        }
.single-magazine-card .btn{
        text-transform: uppercase;
    display: inline-flex;
    /* flex: 1 1 130px; */
    align-items: center;
    justify-content: center;
    gap: 7px;
    padding: 12px 10px;
    min-height: 42px;
    border: 1px solid #243f63;
    border-radius: 0px;
    color: #fff;
    background: #243f63;
    font-size: 14px;
    font-weight: 600;
    text-align: center;
    text-decoration: none;

}
.single-magazine-card .btn:hover{
    background: #e89145 !important;
    border-color: #e89145 !important;
    color: #ffffff !important;
}
        .single-magazine-card p {
            font-size: 14px;
            color: #706762;
            margin-bottom: 0px;
            /* flex: 1; */
        }

        #delivery-dialog {
            width: min(95vw, 540px);
            max-height: 90vh;
            overflow-y: auto;
            border: 0;
            border-radius: 12px;
            padding: 28px;
        }

        #delivery-dialog::backdrop {
            background: #0008;
        }

        #delivery-dialog h2 {
            font-size: 24px;
        }

        @media(max-width:991px) {

            .package-grid,
            .magazine-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media(max-width:640px) {
            .pricing-page {
                padding: 28px 0 48px;
            }

            .package-grid,
            .magazine-grid,
            .selected-magazine {
                grid-template-columns: 1fr;
            }

            .pricing-section-heading {
                align-items: start;
                flex-direction: column;
                gap: 12px;
            }

            .package-card {
                padding: 24px;
            }

            .format-tabs a {
                padding: 10px 16px;
            }
        }
    </style>
@endpush
