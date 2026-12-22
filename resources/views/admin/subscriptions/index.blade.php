@extends('layouts.admin')
@section('content')

<div class="card">
    <div class="card-header">
        <h4>User Subscription List</h4>
    </div>

    <div class="card-body">
        @include('admin.subscriptions.filters')
        @if($recurringSubscriptions)
            <h5> Subscriptions</h5>
            <!-- <p class="text-muted">{{ $recurringSubscriptions->total() }} recurring subscription(s) found.</p> -->
            <div class="table-responsive">
                <table class="table table-bordered table-striped">
                    <thead><tr><th>User</th><th>Plan</th><th>Billing cycle</th><th>Start date</th><th>Access until</th><th>Subscription</th><th>Payment</th><th>Plan price</th></tr></thead>
                    <tbody>
                        @forelse($recurringSubscriptions as $enrollment)
                            <tr>
                                <td>{{ $enrollment->user?->name ?? '-' }}<br><small>{{ $enrollment->user?->email }}</small></td>
                                <td>{{ $enrollment->kind === 'founders' ? 'Founders Circle' : ($enrollment->plan?->name ?? 'Magazine subscription') }}<div><small>{{ $enrollment->delivery_type === 'both' ? 'Print + Digital' : 'Digital' }}</small></div></td>
                                <td>{{ $enrollment->interval === 'year' ? 'Annual' : 'Monthly' }}</td>
                                <td>{{ $enrollment->starts_at?->format('d M Y') ?? '-' }}</td>
                                <td>{{ ($enrollment->status === 'trialing' ? $enrollment->trial_ends_at : $enrollment->period_ends_at)?->format('d M Y') ?? '-' }}</td>
                                <td>{{ ucfirst(str_replace('_', ' ', $enrollment->status)) }}@if($enrollment->cancel_requested)<br><small>Renewal canceled</small>@endif</td>
                                <td>@if(in_array($enrollment->status, ['past_due', 'unpaid', 'incomplete'])) Payment issue @elseif($enrollment->payments_count > 0) Payment recorded @else No payment recorded @endif</td>
                                <td>{{ strtoupper($enrollment->currency) }} {{ number_format($enrollment->amount_minor / 100, 2) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="text-center">No recurring subscriptions found.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            {{ $recurringSubscriptions->links('pagination::bootstrap-4') }}
        @endif
    </div>
</div>

@endsection
