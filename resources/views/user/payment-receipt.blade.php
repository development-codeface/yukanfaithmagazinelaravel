<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Payment receipt | YuKanFaith Magazine</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 48px 20px; background: #f0f3f5; color: #1c2c3a; font: 15px/1.5 Arial, sans-serif; }
        .receipt { max-width: 760px; margin: auto; background: #fff; box-shadow: 0 12px 40px rgba(26, 49, 71, .1); border-radius: 12px; overflow: hidden; }
        .receipt-header { background: #213f61; color: #fff; padding: 36px 44px; }
        .brand { font-size: 13px; font-weight: 700; letter-spacing: .13em; text-transform: uppercase; }
        .brand span { color: #efb66d; }
        .header-main { display: flex; justify-content: space-between; align-items: end; gap: 20px; margin-top: 36px; }
        h1 { margin: 0; font-size: 32px; line-height: 1.2; }
        .header-note { color: #d5e1ed; margin: 8px 0 0; }
        .status { flex: none; border: 1px solid #93cdb3; border-radius: 30px; color: #d7f5e6; font-weight: 700; padding: 5px 13px; font-size: 12px; letter-spacing: .06em; text-transform: uppercase; }
        .receipt-body { padding: 38px 44px 44px; }
        .meta { display: flex; flex-wrap: wrap; gap: 24px 60px; padding-bottom: 30px; border-bottom: 1px solid #e4e9ed; }
        .label { display: block; color: #72808d; font-size: 11px; font-weight: 700; letter-spacing: .09em; text-transform: uppercase; margin-bottom: 6px; }
        .value { color: #203448; font-weight: 600; overflow-wrap: anywhere; }
        .section-title { margin: 32px 0 16px; color: #213f61; font-size: 17px; }
        .item { display: flex; justify-content: space-between; gap: 20px; padding: 20px; background: #f6f8fa; border-radius: 8px; }
        .item-name { font-weight: 700; color: #203448; }
        .item-type { color: #72808d; font-size: 13px; margin-top: 3px; }
        .amount { white-space: nowrap; font-weight: 700; color: #203448; }
        .total { display: flex; justify-content: space-between; align-items: baseline; gap: 16px; padding: 25px 0; border-bottom: 1px solid #e4e9ed; }
        .total strong { color: #213f61; font-size: 24px; white-space: nowrap; }
        .transaction { margin-top: 28px; }
        .transaction .value { font-size: 13px; font-weight: 400; }
        .footer { padding: 22px 44px; background: #f8f9fa; color: #72808d; font-size: 13px; }
        .footer p { margin: 0; }
        @media (max-width: 520px) { body { padding: 16px; } .receipt-header, .receipt-body { padding: 26px 22px; } .footer { padding: 20px 22px; } .header-main { margin-top: 26px; } h1 { font-size: 26px; } .item { flex-wrap: wrap; } }
        @media print { body { background: #fff; padding: 0; } .receipt { max-width: none; box-shadow: none; border: 1px solid #dfe5e9; } .receipt-header { print-color-adjust: exact; -webkit-print-color-adjust: exact; } }
    </style>
</head>
<body>
    <main class="receipt">
        <header class="receipt-header">
            <div class="brand">YuKanFaith <span>Magazine</span></div>
            <div class="header-main">
                <div><h1>Payment receipt</h1><p class="header-note">Thank you for your purchase.</p></div>
                <span class="status">Paid</span>
            </div>
        </header>
        <div class="receipt-body">
            <div class="meta">
                <div><span class="label">Customer</span><span class="value">{{ $user->name }}</span></div>
                <div><span class="label">Payment date</span><span class="value">{{ $payment->recorded_at ? \Carbon\Carbon::parse($payment->recorded_at)->format('d M Y') : 'Not available' }}</span></div>
            </div>
            <h2 class="section-title">Payment details</h2>
            <div class="item">
                <div><div class="item-name">{{ $payment->description }}</div><div class="item-type">{{ ucwords(str_replace('_', ' ', $payment->type)) }}</div></div>
                <div class="amount">{{ strtoupper($payment->currency) }} {{ number_format((float) $payment->amount, 2) }}</div>
            </div>
            @if((float) $payment->support_amount > 0)
                <p class="item-type">Includes optional support of {{ strtoupper($payment->currency) }} {{ number_format((float) $payment->support_amount, 2) }}.</p>
            @endif
            <div class="total"><span>Total paid</span><strong>{{ strtoupper($payment->currency) }} {{ number_format((float) $payment->amount, 2) }}</strong></div>
            <div class="transaction"><span class="label">Transaction reference</span><span class="value">{{ $payment->transaction_id ?: 'Not available' }}</span></div>
        </div>
        <footer class="footer"><p>Thank you for being part of the YuKanFaith community.</p></footer>
    </main>
</body>
</html>
