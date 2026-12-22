<h2 id="annual-upgrade-title">Confirm your upgrade</h2>
<p>Your annual {{ $upgrade->target_kind === 'founders' ? 'Founders Circle' : ($upgrade->target_type === 'both' ? 'Print + Digital' : 'Digital') }} plan starts after successful payment and keeps your existing access end date.</p>
<p><strong>Prorated amount due now: {{ strtoupper($upgrade->currency) }} {{ number_format($upgrade->amount_minor / 100, 2) }}</strong></p>
@if($upgrade->enrollment->cancel_requested)
    <p>Your renewal remains canceled. Your upgraded access ends on {{ $upgrade->period_end->format('d M Y') }} and no renewal will be charged.</p>
@else
    <p>Your next annual renewal on {{ $upgrade->period_end->format('d M Y') }} will be {{ strtoupper($upgrade->currency) }} {{ number_format($upgrade->target_amount_minor / 100, 2) }} until you cancel.</p>
@endif
<form method="POST" action="{{ route('user.magazine.annual-upgrade.checkout', $upgrade) }}" data-confirmed-upgrade>
    @csrf
    <label><input type="checkbox" name="accept_upgrade" value="1" required> I agree to the charge above{{ $upgrade->enrollment->cancel_requested ? '.' : ' and the annual renewal.' }}</label>
    <div class="annual-upgrade-actions">
        <button class="annual-upgrade-pay" type="submit">Continue to payment</button>
        <a class="annual-upgrade-back" href="{{ route('user.subscriptions') }}#memberships">Back</a>
    </div>
</form>
