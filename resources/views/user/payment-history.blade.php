@extends('layouts.frontend')
@section('title', 'Payment History')
@push('styles')
    <style>
        .history-page {
            background: #faf8f6;
            min-height: 55vh;
            padding: 60px 0 80px;
            color: #292120;
        }

        .history-heading {
                display: flex;
    margin-bottom: 30px;
    gap: 40px;
    align-items: center;
    justify-content: space-between;
        }
.history-heading .btn{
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

.history-heading .btn:hover{
background: #e89145;
    color: #fff;
    border-color: transparent;
}
        .history-heading .eyebrow {
            color: #e89145;
            font-size: .75rem;
            letter-spacing: .12em;
            font-weight: 700;
            text-transform: uppercase;
            margin-bottom: 8px;
        }

        .history-heading h1 {
            margin: 0 0 3px;
    font-size: 30px;
    color: #213f61;
    text-transform: capitalize;
    font-weight: 600;
    letter-spacing: -.5px;
        }

        .history-heading p {
              margin: 10px 0 0;
    color: #627184;
    font-size: 14px;
        }

        .history-card {
            background: #fff;
            border: 1px solid #ebdfda;
            border-radius: 0px;
            box-shadow: 0 10px 35px rgba(66, 37, 30, .05);
            overflow: hidden;
        }

        .history-card-header {
            padding: 22px 26px;
            border-bottom: 1px solid #eee5e1;
            display: flex;
            justify-content: space-between;
            gap: 12px;
            align-items: center;
        }

        .history-card-header h2 {
            margin: 0;
            font-size: 1.15rem;
            font-weight: 700;
        }

        .history-count {
            color: #746663;
            font-size: .9rem;
        }

        .history-table {
            margin: 0;
        }

        .history-table thead th {
            background: #f8f4f2;
            color: #746663;
            font-size: .75rem;
            letter-spacing: .04em;
            text-transform: uppercase;
            border: 0;
            padding: 15px 20px;
            white-space: nowrap;
        }

        .history-table tbody td {
            padding: 19px 20px;
            border-color: #f0eae7;
            vertical-align: middle;
        }

        .history-table tbody tr:last-child td {
            border-bottom: 0;
        }

        .history-type {
            color: #8e2d26;
            font-size: .82rem;
            font-weight: 600;
        }

        .history-amount {
            font-weight: 600;
            white-space: nowrap;
        }

        .history-status {
            display: inline-block;
            background: #eaf5ed;
            color: #27613a;
            border-radius: 0px;
            padding: 5px 11px;
            font-size: .78rem;
            font-weight: 700;
        }

        .history-transaction {
            color: #746663;
            font-size: .85rem;
            overflow-wrap: anywhere;
            min-width: 150px;
        }

        .history-empty {
            padding: 60px 20px;
            text-align: center;
        }

        .history-empty-icon {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 52px;
            height: 52px;
            border-radius: 50%;
            background: #f9efed;
            color: #e89145;
            font-size: 1.25rem;
            margin-bottom: 16px;
        }

        .history-empty h3 {
            font-size: 18px;
text-transform: capitalize;
color: #213f61;
            font-weight: 600;
        }

        .history-empty p {
color: #627184;
            font-size: 16px;
            margin: 0;
        }

        .history-pagination {
            margin-top: 24px;
        }

        @media(max-width: 767px) {
            .history-page {
                padding: 40px 0 60px;
            }

.history-heading{
        align-items: flex-start;
flex-direction:column;
}
            .history-card-header {
                padding: 20px;
            }

            .history-table {
                min-width: 900px;
            }
        }
    </style>
@endpush
@section('content')
    <div class="history-page">
        <div class="container">
            <header class="history-heading">
                {{-- <p class="eyebrow">My account</p> --}}
<div class="history-heder">
 <h1>Payment History</h1>
                <p>View your successful subscription, magazine, article, and apparel payments.</p>

</div>
                <a class="btn btn-outline-dark mt-3" href="{{ route('user.subscriptions') }}">Back to My Subscription</a>
            </header>
            <section class="history-card" aria-labelledby="history-heading">

                @if ($payments->count())
                    <div class="table-responsive">
                        <table class="table history-table">
                            <thead>
                                <tr>
                                    <th scope="col">Date</th>
                                    <th scope="col">Type</th>
                                    <th scope="col">Description / Order</th>
                                    <th scope="col">Total paid</th>
                                    <th scope="col">Status</th>
                                    <th scope="col">Transaction</th>
                                    <th scope="col">Receipt</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($payments as $payment)
                                    <tr>
                                        <td class="text-nowrap">{{ $payment->recorded_at ? \Carbon\Carbon::parse($payment->recorded_at)->format('d M Y') : 'Not available' }}</td>
                                        <td><span
                                                class="history-type">{{ ucwords(str_replace('_', ' ', $payment->type)) }}</span>
                                        </td>
                                        <td>{{ $payment->description }}</td>
                                        <td class="history-amount">{{ $payment->currency }} {{ $payment->amount }}</td>
                                        <td><span class="history-status">Paid</span></td>
                                        <td class="history-transaction">{{ $payment->transaction_id ?: 'Not available' }}
                                        </td>
                                        <td><a href="{{ route('user.payment-history.receipt', [$payment->type, $payment->source_id]) }}">Download receipt</a></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <div class="history-empty"><span class="history-empty-icon" aria-hidden="true"><i
                                class="fa-solid fa-receipt"></i></span>
                        <h3>No payments yet</h3>
                        <p>Your completed payments will appear here.</p>
                    </div>
                @endif
            </section>
            <div class="history-pagination">{{ $payments->links('pagination::bootstrap-4') }}</div>
        </div>
    </div>
@endsection
