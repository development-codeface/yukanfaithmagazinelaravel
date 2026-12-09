<section class="account-summary" aria-label="My subscriptions">
    <h1>My Subscriptions</h1>

    <!-- <a href="{{ route('user.payment-history') }}" class="btn btn-outline-light mb-2">Payment History</a> -->
<div class="ac-details">
    <p><span> {{ auth()->user()->name }} </span>  {{ auth()->user()->email }}</p>
    @if($subscription)
        <p><span>{{ $subscription->plan?->name ?? 'Active plan' }} </span> {{ ['digital' => 'Digital', 'print' => 'Print', 'both' => 'Digital + Print'][$subscription->delivery_type ?? 'digital'] }}  {{ ucfirst($subscription->status) }}</p>
        <p> <span> Valid until </span> {{ $subscription->end_date?->format('d M Y') ?? 'No expiry date' }}</p>
    @else
        <p>No active subscription. Choose a package below.</p>
    @endif
</div>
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
