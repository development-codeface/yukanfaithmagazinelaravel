@extends('layouts.frontend')

@section('content')
<section class="container py-5">
    <div class="mx-auto" style="max-width: 680px">
        <h1>Confirm your upgrade</h1>
        <p>Your annual Print + Digital plan starts immediately and keeps your existing renewal date.</p>
        <p><strong>Prorated amount due now: {{ strtoupper($upgrade->currency) }} {{ number_format($upgrade->amount_minor / 100, 2) }}</strong></p>
        <p>Your next annual renewal on {{ $upgrade->period_end->format('d M Y') }} will be {{ strtoupper($upgrade->currency) }} {{ number_format($upgrade->target_amount_minor / 100, 2) }} until you cancel.</p>
        <p>The renewal will use the payment method already saved for your current subscription. The card you use for this upgrade payment does not change it.</p>
        <form method="POST" action="{{ route('user.magazine.annual-upgrade.checkout', $upgrade) }}">
            @csrf
            <label><input type="checkbox" name="accept_upgrade" value="1" required> I agree to the charge above and the annual renewal.</label>
            <div class="mt-3"><button class="btn btn-primary" type="submit">Continue to Payment</button>
                <a class="btn btn-link" href="{{ route('user.subscriptions') }}#memberships">Back</a></div>
        </form>
    </div>
</section>
@endsection
