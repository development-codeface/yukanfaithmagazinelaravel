<section class="account-summary" aria-label="My subscription">
    <header class="subscription-dashboard-heading">
<div class="heder-subscr">
        <h1>My Subscription</h1>
    <p>Manage your subscription, review your plan details and access your billing history in one place.</p>
</div>
@if(auth()->user()->hasActiveDigitalSubscription())
            <div class="current-plan-actions mt-3"><a class="btn btn-light" href="{{ route('home') }}#read-magazines">Read Magazines / Articles</a></div>
        @endif

</header>

    <!-- <a href="{{ route('user.payment-history') }}" class="btn btn-outline-light mb-2">Payment History</a> -->
<div class="subscription-dashboard-grid">
    <article class="current-plan-card">
        <div class="current-plan-top"><span>Current plan</span>
            @if(isset($magazineEnrollment) && $changeSource?->id === $magazineEnrollment->id && in_array($magazineEnrollment->status, ['trialing', 'active', 'past_due', 'canceled', 'prepaid']))
                <span class="plan-status">{{ auth()->user()->activeMagazineEnrollments()->whereKey($magazineEnrollment->id)->exists() ? ($magazineEnrollment->status === 'trialing' ? 'Free Trial Active' : 'Active') : 'Inactive' }}</span>
            @elseif($subscription || ($foundersEnrollment && auth()->user()->activeFoundersEnrollments()->whereKey($foundersEnrollment->id)->exists()))
                <span class="plan-status">{{ $foundersEnrollment?->status === 'trialing' ? 'Free Trial Active' : 'Active' }}</span>
            @else <span class="plan-status plan-status--inactive">Inactive</span> @endif
        </div>
        @if(isset($magazineEnrollment) && $changeSource?->id === $magazineEnrollment->id && ($magazineEnrollment->stripe_subscription_id || $magazineEnrollment->status === 'prepaid') && in_array($magazineEnrollment->status, ['trialing', 'active', 'past_due', 'canceled', 'prepaid']))
          <div class="current-plan-main">
                <div>
                    <h2>{{ $magazineEnrollment->plan?->name ?? 'Magazine subscription' }}</h2>
                    <p>{{ $magazineEnrollment->interval === 'year' ? 'Annual Subscription' : 'Monthly subscription' }}</p>
                </div>
                <strong>
                    {{ strtoupper($magazineEnrollment->currency) }}
                    {{ number_format($magazineEnrollment->amount_minor / 100, 2) }}
                    <small>/ {{ $magazineEnrollment->interval === 'year' ? 'yr' : 'month' }}</small>
                </strong>
            </div>
        <div class="current-plan-bottom"><span>{{ $magazineEnrollment->status === 'trialing' ? 'Trial ends' : ($magazineEnrollment->cancel_requested ? 'Access until' : 'Next renewal') }}<strong>{{ ($magazineEnrollment->status === 'trialing' ? $magazineEnrollment->trial_ends_at : $magazineEnrollment->period_ends_at)?->format('F j, Y') ?? '—' }}</strong></span><div class="current-plan-actions">@if(($trialUpgradeAvailable || $paidUpgradeAvailable) && !$paidTrialUpgrade && !$annualMagazineUpgrade && !$prepaidMagazineChange && !$prepaidFoundersChange && !$scheduledFoundersChange)<a class="btn btn-light" href="#memberships">Upgrade Plan</a>@endif @if(!$paidTrialUpgrade && !$annualMagazineUpgrade && !$magazineEnrollment->cancel_requested && in_array($magazineEnrollment->status, ['trialing', 'active', 'past_due', 'prepaid']))<form method="POST" action="{{ route('user.magazine-subscription.cancel', $magazineEnrollment) }}">@csrf<button class="btn btn-outline-light" type="submit">Cancel Plan</button></form>@elseif($magazineEnrollment->cancel_requested)<span class="cancel-confirmation">Renewal canceled</span>@endif</div></div>
        @elseif($foundersEnrollment && auth()->user()->activeFoundersEnrollments()->whereKey($foundersEnrollment->id)->exists())
           <div class="current-plan-main">
                <div>
                    <h2>Founders Circle</h2>
                    <p>{{ $foundersEnrollment->interval === 'year' ? 'Annual Subscription' : 'Monthly subscription' }}</p>
                </div>
                <strong>
                    {{ strtoupper($foundersEnrollment->currency) }}
                    {{ number_format($foundersEnrollment->amount_minor / 100, 2) }}
                    <small>/ {{ $foundersEnrollment->interval === 'year' ? 'yr' : 'month' }}</small>
                </strong>
            </div>

        <div class="current-plan-bottom"><span>{{ $foundersEnrollment->status === 'trialing' ? 'Trial ends' : ($foundersEnrollment->cancel_requested ? 'Access until' : 'Next renewal') }}<strong>{{ ($foundersEnrollment->status === 'trialing' ? $foundersEnrollment->trial_ends_at : $foundersEnrollment->period_ends_at)?->format('F j, Y') ?? '—' }}</strong></span><div class="current-plan-actions">@if(($trialUpgradeAvailable || $paidUpgradeAvailable) && !$paidTrialUpgrade && !$annualMagazineUpgrade && !$prepaidMagazineChange && !$prepaidFoundersChange && !$scheduledFoundersChange)<a class="btn btn-light" href="#memberships">Upgrade Plan</a>@endif @if(!$paidTrialUpgrade && !$foundersEnrollment->cancel_requested)<form method="POST" action="{{ route('user.founders.cancel', $foundersEnrollment) }}">@csrf<button class="btn btn-outline-light" type="submit">Cancel Plan</button></form>@elseif($foundersEnrollment->cancel_requested)<span class="cancel-confirmation">Renewal canceled</span>@endif</div></div>
        @elseif($subscription)
            <div class="current-plan-main"><div><h2>{{ $subscription->plan?->name ?? 'Active plan' }}</h2><p>{{ ['digital' => 'Unlimited reading across our digital magazines.', 'print' => 'Print magazine access.', 'both' => 'Digital + Print access.'][$subscription->delivery_type ?? 'digital'] }}</p></div><strong>{{ strtoupper($subscription->currency ?? config('services.stripe.currency', 'usd')) }} {{ number_format((float) ($subscription->amount_paid ?? $subscription->plan?->price ?? 0), 2) }} <small>/ {{ $subscription->plan?->duration }} {{ \Illuminate\Support\Str::plural(rtrim($subscription->plan?->duration_type ?? 'month', 's'), (int) ($subscription->plan?->duration ?? 1)) }}</small></strong></div>
            <div class="current-plan-bottom"><span>Access until<strong>{{ $subscription->end_date?->format('F j, Y') ?? 'No expiry date' }}</strong></span><div class="current-plan-actions"><a class="btn btn-light" href="#memberships">Manage plan</a>@if($trialEnrollment && !$trialAnnualPaid && $trialEnrollment->stripe_subscription_id && !$trialEnrollment->cancel_requested && in_array($trialEnrollment->status, ['trialing', 'active', 'past_due']))<form method="POST" action="{{ route('user.trial.cancel') }}">@csrf<button class="btn btn-outline-light" type="submit">Cancel Plan</button></form>@endif</div></div>
        @else
            <div class="current-plan-main"><div><h2>No subscription yet</h2><p>Choose a magazine plan to get started.</p></div></div>
            <div class="current-plan-bottom"><span>Explore available plans<strong>Digital and print options</strong></span><a class="btn btn-light" href="#memberships">Choose a plan</a></div>
        @endif

        @if($paidTrialUpgrade ?? false)
            @if($paidTrialUpgrade->status === 'paid')
                <p class="mt-3">Your upgrade payment was received. Your plan change is being finalized.</p>
            @else
                <p class="mt-3">Your upgrade checkout is pending for {{ strtoupper($paidTrialUpgrade->currency) }} {{ number_format($paidTrialUpgrade->amount_minor / 100, 2) }} / {{ $paidTrialUpgrade->interval }}. Your plan changes only after successful payment.</p>
                <div class="current-plan-actions">
                    <form method="POST" action="{{ route('user.paid-trial.resume', $paidTrialUpgrade) }}" data-confirm-upgrade>@csrf<button class="btn btn-light" type="submit">Continue checkout</button></form>
                    <form method="POST" action="{{ route('user.paid-trial.abandon', $paidTrialUpgrade) }}" data-confirm-upgrade>@csrf<button class="btn btn-outline-light" type="submit">Cancel pending upgrade</button></form>
                </div>
            @endif
        @elseif($annualMagazineUpgrade ?? false)
            @if($annualMagazineUpgrade->status === 'paid')
                <p class="mt-3">Your annual upgrade payment was received. Your plan change is being finalized.</p>
            @else
                <p class="mt-3">Your annual upgrade is awaiting confirmation or payment. The quoted difference is {{ strtoupper($annualMagazineUpgrade->currency) }} {{ number_format($annualMagazineUpgrade->amount_minor / 100, 2) }}.</p>
                <a class="btn btn-light" href="{{ route('user.magazine.annual-upgrade.review', $annualMagazineUpgrade) }}">Upgrade</a>
                <form class="mt-2" method="POST" action="{{ route('user.magazine.annual-upgrade.cancel', $annualMagazineUpgrade) }}">@csrf<button class="btn btn-outline-light" type="submit">Cancel pending upgrade</button></form>
            @endif
        @elseif($prepaidMagazineChange ?? false)
            @if($prepaidMagazineChange->status === 'pending')
                <p class="mt-3">Your plan checkout is pending. Your new plan will begin {{ $prepaidMagazineChange->starts_at->format('F j, Y') }} after payment is complete.</p>
                <a href="#package-{{ $prepaidMagazineChange->target_plan_id }}-{{ $prepaidMagazineChange->target_delivery_type ?? 'both' }}" class="btn btn-light">Continue checkout</a>
                <form class="mt-2" method="POST" action="{{ route('user.magazine.prepaid.cancel', $prepaidMagazineChange) }}">@csrf<button class="btn btn-outline-light" type="submit">Cancel pending checkout</button></form>
            @elseif($prepaidMagazineChange->status === 'paid')
                <p class="mt-3">Payment received. Your plan change for {{ $prepaidMagazineChange->starts_at->format('F j, Y') }} is being finalized.</p>
                @if($prepaidMagazineTarget && !$prepaidMagazineTarget->cancel_requested)
                    <form method="POST" action="{{ route('user.magazine-subscription.cancel', $prepaidMagazineTarget) }}">@csrf<button class="btn btn-outline-light" type="submit">Cancel annual renewal</button></form>
                @endif
            @else
                <p class="mt-3">Your new plan is paid and begins {{ $prepaidMagazineChange->starts_at->format('F j, Y') }}. Your paid period ends {{ $prepaidMagazineChange->ends_at->format('F j, Y') }}.</p>
                @if($prepaidMagazineTarget && !$prepaidMagazineTarget->cancel_requested)
                    <form method="POST" action="{{ route('user.magazine-subscription.cancel', $prepaidMagazineTarget) }}">@csrf<button class="btn btn-outline-light" type="submit">Cancel annual renewal</button></form>
                @elseif($prepaidMagazineTarget)
                    <p>Renewal is canceled. Your paid period will remain available.</p>
                @endif
            @endif
        @elseif($scheduledFoundersChange ?? false)
            <p class="mt-3">@if($scheduledFoundersChange->status === 'canceling') Cancellation of your scheduled Founders Circle change is pending. @else Founders Circle is {{ $scheduledFoundersChange->status === 'scheduled' ? 'scheduled to start' : 'being scheduled' }} on {{ $scheduledFoundersChange->starts_at?->format('F j, Y') }}. @endif
                @if($scheduledFoundersChange->target) The price will be {{ strtoupper($scheduledFoundersChange->target->currency) }} {{ number_format($scheduledFoundersChange->target->amount_minor / 100, 2) }} per {{ $scheduledFoundersChange->target->interval }}. @endif
            </p>
            @if(in_array($scheduledFoundersChange->status, ['pending', 'scheduled'], true))
                <p>Canceling this change also leaves your current plan's renewal canceled; your current access continues until it ends.</p>
                <form method="POST" action="{{ route('user.membership.founders-upgrade.cancel', $scheduledFoundersChange) }}">@csrf
                    <button class="btn btn-outline-light" type="submit">Cancel scheduled Founders Circle</button>
                </form>
            @endif
        @elseif($prepaidFoundersChange ?? false)
            @if($prepaidFoundersChange->status === 'pending')
                <p class="mt-3">Founders Circle checkout is pending for {{ $prepaidFoundersChange->starts_at->format('F j, Y') }}. No plan change is confirmed until payment is complete.</p>
                <a href="#founders-{{ $prepaidFoundersChange->target_interval ?? 'year' }}" class="btn btn-light">Continue checkout</a>
                <form class="mt-2" method="POST" action="{{ route('user.founders.prepaid.cancel', $prepaidFoundersChange) }}">@csrf
                    <button class="btn btn-outline-light" type="submit">Cancel pending checkout</button>
                </form>
            @else
                @if($prepaidFoundersChange->status === 'paid')
                    <p class="mt-3">Founders Circle payment received. Your change for {{ $prepaidFoundersChange->starts_at->format('F j, Y') }} is being finalized; your current plan's renewal has not yet been confirmed as canceled.</p>
                @else
                <p class="mt-3">Founders Circle is paid and begins {{ $prepaidFoundersChange->starts_at->format('F j, Y') }}. Your paid period ends {{ $prepaidFoundersChange->ends_at->format('F j, Y') }}.</p>
                @endif
                @if($prepaidFoundersTarget && !$prepaidFoundersTarget->cancel_requested)
                    <form method="POST" action="{{ route('user.founders.cancel', $prepaidFoundersTarget) }}">@csrf
                        <button class="btn btn-outline-light" type="submit">Cancel Founders Circle renewal</button>
                    </form>
                @elseif($prepaidFoundersTarget)
                    <p>Founders Circle renewal is canceled. Your paid period will remain available.</p>
                @endif
            @endif
        @endif
    </article>
    <article class="payment-method-card">
        <h2>Billing history</h2>
        <p>View your previous payments, transaction details and receipts.</p>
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

<!-- <section class="billing-history-card" aria-labelledby="billing-history-title">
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
</section> -->
    @if (!$paidTrialUpgrade && $foundersEnrollment && !$foundersEnrollment->cancel_requested && ($foundersEnrollment->status === 'pending' || ($foundersEnrollment->stripe_subscription_id && in_array($foundersEnrollment->status, ['trialing', 'active', 'past_due', 'unpaid', 'incomplete']))))
        <div class="mt-3">
            <div>Founders Circle: {{ ucfirst(str_replace('_', ' ', $foundersEnrollment->status)) }}{{ $foundersEnrollment->status === 'pending' ? '' : ' · '.strtoupper($foundersEnrollment->currency).' '.number_format($foundersEnrollment->amount_minor / 100, 2).' / '.$foundersEnrollment->interval }}.</div>
            <form method="POST" action="{{ route('user.founders.cancel', $foundersEnrollment) }}" class="mt-2">@csrf
                <button class="btn btn-light founter-circle" type="submit">{{ $foundersEnrollment->status === 'pending' ? 'Cancel pending Founders Circle checkout' : ($foundersEnrollment->status === 'trialing' ? 'Cancel Founders Circle trial' : 'Cancel Founders Circle') }}</button>
            </form>
        </div>
   @elseif ($foundersEnrollment && $foundersEnrollment->cancel_requested && $foundersEnrollment->period_ends_at?->isFuture())
         <!-- <div class="mt-3">Founders Circle renewal canceled; access remains until {{ $foundersEnrollment->period_ends_at->format('d M Y') }}.</div>-->
    @endif
    @if (!$paidTrialUpgrade && isset($magazineEnrollment) && $magazineEnrollment->status === 'pending' && !$magazineEnrollment->cancel_requested)
        <div class="mt-3">
            <div>Your magazine checkout is pending. Cancel it to choose a different plan.</div>
            <form method="POST" action="{{ route('user.magazine-subscription.cancel', $magazineEnrollment) }}" class="mt-2">
                @csrf
                <button class="btn btn-light founter-circle" type="submit">Cancel pending checkout</button>
            </form>
        </div>
    @elseif (isset($magazineEnrollment) && $magazineEnrollment->stripe_subscription_id && !$magazineEnrollment->cancel_requested && $magazineEnrollment->status === 'past_due')
        <div class="mt-3">Your subscription payment is past due.</div>
    @endif
    @if ($trialEnrollment && !$trialAnnualPaid && $trialEnrollment->stripe_subscription_id && (!$trialEnrollment->cancel_requested || $subscription?->plan?->isTrial()))
        <div class="mt-3">
            <!-- <p>Trial ends: {{ $trialEnrollment->trial_ends_at?->format('d M Y') }}.</p> -->
            @if ($trialEnrollment->cancel_requested)
                <p>Auto-debit canceled.</p>
            @elseif (in_array($trialEnrollment->status, ['trialing', 'active', 'past_due']))
                <!-- <p>Then {{ strtoupper($trialEnrollment->currency) }} {{ $trialEnrollment->annual_amount }} for one year.</p> -->
                <!-- <form method="POST" action="{{ route('user.trial.cancel') }}" class="mt-2">
                    @csrf
                    <button class="btn btn-outline-light" type="submit">{{ $trialEnrollment->status === 'trialing' ? 'Cancel trial before billing' : 'Cancel subscription' }}</button>
                </form> -->
            @endif
        </div>
    @endif
    {{-- <a href="#my-library" class="text-white">My Library </a> --}}
    @if($purchasedMagazines->isNotEmpty())<a href="#magazines" class="text-white ms-3">Print orders </a>@endif
</section>


<style>
button.btn.btn-light.founter-circle{
    color: #213f61;
    max-width: fit-content;
    padding: 12px 16px;
    border-radius: 0px;
    text-transform: uppercase;
    font-size: 13px;
    border: 1px solid #213f61;
    font-weight: 600;
    letter-spacing: 1px;
}

button.btn.btn-light.founter-circle:hover{
background-color: #213f61;
color: #ffffff;
}

.current-plan-card .btn{
    background-color: #213f61;
    color: #ffffff;
    max-width: fit-content;
    padding: 12px 16px;
    border-radius: 0px;
    text-transform: uppercase;
    font-size: 13px;
    border: 1px solid #ffffff;
    font-weight: 600;
    letter-spacing: 1px;

}
.current-plan-card .btn:hover{
    background-color: #e88939;
    border-color: #e88939;
    color: #ffffff;


}
</style>
