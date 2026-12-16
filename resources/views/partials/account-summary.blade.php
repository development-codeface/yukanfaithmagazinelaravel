<section class="account-summary" aria-label="My subscriptions">
    <h1>My Subscriptions</h1>

    <!-- <a href="{{ route('user.payment-history') }}" class="btn btn-outline-light mb-2">Payment History</a> -->
<div class="ac-details">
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
</div>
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
