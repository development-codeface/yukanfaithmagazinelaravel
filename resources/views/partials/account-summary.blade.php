<section class="account-summary" aria-label="My subscription">
    <header class="subscription-dashboard-heading">
        <h1>My Subscription</h1>
        <p>Manage your magazine plan and billing in one place.</p>
    </header>

    <!-- <a href="{{ route('user.payment-history') }}" class="btn btn-outline-light mb-2">Payment History</a> -->
<div class="subscription-dashboard-grid">
    <article class="current-plan-card">
        <div class="current-plan-top"><span>Current plan</span>
            @if(isset($magazineEnrollment) && in_array($magazineEnrollment->status, ['trialing', 'active', 'past_due', 'canceled']))
                <span class="plan-status">{{ ucfirst(str_replace('_', ' ', $magazineEnrollment->status)) }}</span>
            @elseif($subscription || ($foundersEnrollment && auth()->user()->activeFoundersEnrollments()->whereKey($foundersEnrollment->id)->exists()))
                <span class="plan-status">Active</span>
            @else <span class="plan-status plan-status--inactive">No plan</span> @endif
        </div>
        @if(isset($magazineEnrollment) && $magazineEnrollment->stripe_subscription_id && in_array($magazineEnrollment->status, ['trialing', 'active', 'past_due', 'canceled']))
            <div class="current-plan-main"><div><h2>{{ $magazineEnrollment->plan?->name ?? 'Magazine subscription' }}</h2><p>{{ $magazineEnrollment->delivery_type === 'both' ? 'Digital + Print access' : 'Unlimited reading across our digital magazines.' }}</p></div><strong>{{ strtoupper($magazineEnrollment->currency) }} {{ number_format($magazineEnrollment->amount_minor / 100, 2) }} <small>/ {{ $magazineEnrollment->interval }}</small></strong></div>
            <div class="current-plan-bottom"><span>{{ $magazineEnrollment->status === 'trialing' ? 'Trial ends' : ($magazineEnrollment->cancel_requested ? 'Access until' : 'Next renewal') }}<strong>{{ ($magazineEnrollment->status === 'trialing' ? $magazineEnrollment->trial_ends_at : $magazineEnrollment->period_ends_at)?->format('F j, Y') ?? '—' }}</strong></span>@if(!$magazineEnrollment->cancel_requested && in_array($magazineEnrollment->status, ['trialing', 'active', 'past_due']))<form method="POST" action="{{ route('user.magazine-subscription.cancel', $magazineEnrollment) }}">@csrf<button class="btn btn-outline-light" type="submit">Cancel Plan</button></form>@elseif($magazineEnrollment->cancel_requested)<span class="cancel-confirmation">Renewal canceled</span>@endif</div>
        @elseif($foundersEnrollment && auth()->user()->activeFoundersEnrollments()->whereKey($foundersEnrollment->id)->exists())
            <div class="current-plan-main"><div><h2>Founders Circle</h2><p>Digital magazine access and support for our mission.</p></div><strong>{{ strtoupper($foundersEnrollment->currency) }} {{ number_format($foundersEnrollment->amount_minor / 100, 2) }} <small>/ {{ $foundersEnrollment->interval }}</small></strong></div>
            <div class="current-plan-bottom"><span>{{ $foundersEnrollment->status === 'trialing' ? 'Trial ends' : ($foundersEnrollment->cancel_requested ? 'Access until' : 'Next renewal') }}<strong>{{ ($foundersEnrollment->status === 'trialing' ? $foundersEnrollment->trial_ends_at : $foundersEnrollment->period_ends_at)?->format('F j, Y') ?? '—' }}</strong></span>@if(!$foundersEnrollment->cancel_requested)<form method="POST" action="{{ route('user.founders.cancel', $foundersEnrollment) }}">@csrf<button class="btn btn-outline-light" type="submit">Cancel Plan</button></form>@else<span class="cancel-confirmation">Renewal canceled</span>@endif</div>
        @elseif($subscription)
            <div class="current-plan-main"><div><h2>{{ $subscription->plan?->name ?? 'Active plan' }}</h2><p>{{ ['digital' => 'Unlimited reading across our digital magazines.', 'print' => 'Print magazine access.', 'both' => 'Digital + Print access.'][$subscription->delivery_type ?? 'digital'] }}</p></div><strong>{{ strtoupper($subscription->currency ?? config('services.stripe.currency', 'usd')) }} {{ number_format((float) ($subscription->amount_paid ?? $subscription->plan?->price ?? 0), 2) }} <small>/ {{ $subscription->plan?->duration }} {{ \Illuminate\Support\Str::plural(rtrim($subscription->plan?->duration_type ?? 'month', 's'), (int) ($subscription->plan?->duration ?? 1)) }}</small></strong></div>
            <div class="current-plan-bottom"><span>Access until<strong>{{ $subscription->end_date?->format('F j, Y') ?? 'No expiry date' }}</strong></span><div class="current-plan-actions"><a class="btn btn-light" href="#memberships">Manage plan</a>@if($trialEnrollment && !$trialAnnualPaid && $trialEnrollment->stripe_subscription_id && !$trialEnrollment->cancel_requested && in_array($trialEnrollment->status, ['trialing', 'active', 'past_due']))<form method="POST" action="{{ route('user.trial.cancel') }}">@csrf<button class="btn btn-outline-light" type="submit">Cancel Plan</button></form>@endif</div></div>
        @else
            <div class="current-plan-main"><div><h2>No active subscription</h2><p>Choose a magazine plan to get started.</p></div></div>
            <div class="current-plan-bottom"><span>Explore available plans<strong>Digital and print options</strong></span><a class="btn btn-light" href="#memberships">Choose a plan</a></div>
        @endif
    </article>
    <article class="payment-method-card">
        <h2>Payment method</h2>
        @if(is_array($paymentMethod) && !empty($paymentMethod['card']))
            <div class="saved-card-details">
                <span class="card-brand">{{ strtoupper($paymentMethod['card']['brand'] ?? 'CARD') }}</span>
                <div><strong>{{ ucfirst($paymentMethod['card']['brand'] ?? 'Card') }} ending in {{ $paymentMethod['card']['last4'] ?? '••••' }}</strong><span>Expires {{ sprintf('%02d', $paymentMethod['card']['exp_month'] ?? 0) }}/{{ substr((string) ($paymentMethod['card']['exp_year'] ?? ''), -2) }}</span></div>
            </div>
        @else
            <p class="payment-method-empty">No saved card is available.</p>
        @endif
        <a href="{{ route('user.payment-history') }}" class="btn btn-outline-dark">View payment history</a>
    </article>
</div>

{{-- <div class="ac-details">
    <p><span> {{ auth()->user()->name }} </span>  {{ auth()->user()->email }}</p>
    @if(isset($magazineEnrollment) && $magazineEnrollment->stripe_subscription_id && in_array($magazineEnrollment->status, ['trialing', 'active', 'past_due', 'canceled']))
        <p><span>{{ $magazineEnrollment->plan?->name ?? 'Magazine subscription' }}</span> {{ $magazineEnrollment->delivery_type === 'both' ? 'Digital + Print' : 'Digital' }} · {{ ucfirst(str_replace('_', ' ', $magazineEnrollment->status)) }}</p>
        <p><span>{{ $magazineEnrollment->status === 'trialing' ? 'Trial ends' : 'Access until' }}</span> {{ ($magazineEnrollment->status === 'trialing' ? $magazineEnrollment->trial_ends_at : $magazineEnrollment->period_ends_at)?->format('d M Y') }}</p>
    @elseif($foundersEnrollment && auth()->user()->activeFoundersEnrollments()->whereKey($foundersEnrollment->id)->exists())
        <p><span>Founders Circle</span> Digital access · {{ ucfirst(str_replace('_', ' ', $foundersEnrollment->status)) }}</p>
        <p><span>Access until</span> {{ ($foundersEnrollment->status === 'trialing' ? $foundersEnrollment->trial_ends_at : $foundersEnrollment->period_ends_at)?->format('d M Y') }}</p>
    @elseif($subscription)
        <p><span>{{ $subscription->plan?->name ?? 'Active plan' }} </span> {{ ['digital' => 'Digital', 'print' => 'Print', 'both' => 'Digital + Print'][$subscription->delivery_type ?? 'digital'] }}  {{ ucfirst($subscription->status) }}</p>
        <p> <span> Valid until </span> {{ $subscription->end_date?->format('d M Y') ?? 'No expiry date' }}</p>
    @else
        <p>No active subscription. Choose a package below.</p>
    @endif
</div> --}}

<section class="billing-history-card" aria-labelledby="billing-history-title">
    <h2 id="billing-history-title">Billing history</h2>
    @php
        $recentPayments = auth()->user()->subscriptions()->with('plan')->where('payment_status', 1)->where('amount_paid', '>', 0)->latest('created_at')->limit(5)->get();
    @endphp
    @if($recentPayments->isNotEmpty())
        <div class="table-responsive"><table><thead><tr><th>Date</th><th>Description</th><th>Amount</th><th>Status</th><th>Invoice</th></tr></thead><tbody>
            @foreach($recentPayments as $payment)
                <tr><td>{{ $payment->created_at?->format('F j, Y') }}</td><td>{{ $payment->plan?->name ?? 'Subscription' }} · {{ ucfirst($payment->delivery_type ?? 'digital') }}</td><td>{{ strtoupper($payment->currency ?? config('services.stripe.currency', 'usd')) }} {{ number_format((float) $payment->amount_paid, 2) }}</td><td><span class="paid-status">Paid</span></td><td><a href="{{ route('user.payment-history.receipt', ['subscription', $payment->id]) }}">View invoice</a></td></tr>
            @endforeach
        </tbody></table></div>
    @else
        <p class="billing-empty">No payments recorded yet. Completed subscription payments will appear here.</p>
    @endif
</section>
    @if ($foundersEnrollment && !$foundersEnrollment->cancel_requested && ($foundersEnrollment->status === 'pending' || ($foundersEnrollment->stripe_schedule_id && in_array($foundersEnrollment->status, ['trialing', 'active', 'past_due', 'unpaid', 'incomplete']))))
        <div class="mt-3">
            <div>Founders Circle: {{ ucfirst(str_replace('_', ' ', $foundersEnrollment->status)) }}{{ $foundersEnrollment->status === 'pending' ? '' : ' · '.strtoupper($foundersEnrollment->currency).' '.number_format($foundersEnrollment->amount_minor / 100, 2).' / '.$foundersEnrollment->interval }}.</div>
            <form method="POST" action="{{ route('user.founders.cancel', $foundersEnrollment) }}" class="mt-2">@csrf
                <button class="btn btn-outline-light" type="submit">{{ $foundersEnrollment->status === 'pending' ? 'Cancel pending Founders Circle checkout' : ($foundersEnrollment->status === 'trialing' ? 'Cancel Founders Circle trial' : 'Cancel Founders Circle') }}</button>
            </form>
        </div>
    @elseif ($foundersEnrollment && $foundersEnrollment->cancel_requested && $foundersEnrollment->period_ends_at?->isFuture())
        <div class="mt-3">Founders Circle renewal canceled; access remains until {{ $foundersEnrollment->period_ends_at->format('d M Y') }}.</div>
    @endif
    @if (isset($magazineEnrollment) && $magazineEnrollment->status === 'pending' && !$magazineEnrollment->cancel_requested)
        <div class="mt-3">
            <div>Your magazine checkout is pending. Cancel it to choose a different plan.</div>
            <form method="POST" action="{{ route('user.magazine-subscription.cancel', $magazineEnrollment) }}" class="mt-2">
                @csrf
                <button class="btn btn-outline-light" type="submit">Cancel pending checkout</button>
            </form>
        </div>
    @elseif (isset($magazineEnrollment) && $magazineEnrollment->stripe_schedule_id)
        <div class="mt-3">
            @if ($magazineEnrollment->cancel_requested)
                <div>Subscription renewal canceled{{ $magazineEnrollment->period_ends_at ? '; access remains until ' . $magazineEnrollment->period_ends_at->format('d M Y') : '' }}.</div>
            @elseif (in_array($magazineEnrollment->status, ['trialing', 'active', 'past_due']))
                @if ($magazineEnrollment->status === 'trialing')
                    <div>Trial ends {{ $magazineEnrollment->trial_ends_at?->format('d M Y') }}. Your first charge is due then.</div>
                @elseif ($magazineEnrollment->status === 'past_due')
                    <div>Your subscription payment is past due.</div>
                @endif
                <form method="POST" action="{{ route('user.magazine-subscription.cancel', $magazineEnrollment) }}" class="mt-2">
                    @csrf
                    <button class="btn btn-outline-light" type="submit">{{ $magazineEnrollment->status === 'trialing' ? 'Cancel trial before billing' : 'Cancel subscription renewal' }}</button>
                </form>
            @endif
        </div>
    @endif
    @if ($trialEnrollment && !$trialAnnualPaid && $trialEnrollment->stripe_subscription_id && (!$trialEnrollment->cancel_requested || $subscription?->plan?->isTrial()))
        <div class="mt-3">
            <!-- <p>Trial ends: {{ $trialEnrollment->trial_ends_at?->format('d M Y') }}.</p> -->
            @if ($trialEnrollment->cancel_requested)
                <p>Auto-debit canceled.</p>
            @elseif (in_array($trialEnrollment->status, ['trialing', 'active', 'past_due']))
                <!-- <p>Then {{ strtoupper($trialEnrollment->currency) }} {{ $trialEnrollment->annual_amount }} for one year.</p> -->
                <form method="POST" action="{{ route('user.trial.cancel') }}" class="mt-2">
                    @csrf
                    <button class="btn btn-outline-light" type="submit">{{ $trialEnrollment->status === 'trialing' ? 'Cancel trial before billing' : 'Cancel subscription' }}</button>
                </form>
            @endif
        </div>
    @endif
    {{-- <a href="#my-library" class="text-white">My Library </a> --}}
    @if($purchasedMagazines->isNotEmpty())<a href="#magazines" class="text-white ms-3">Print orders </a>@endif
</section>
