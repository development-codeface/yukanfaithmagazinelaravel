<!doctype html>
<html lang="en"><head><meta charset="utf-8"><title>Payment receipt</title>
<style>body{font:16px Arial,sans-serif;color:#202b35;max-width:650px;margin:50px auto;padding:0 20px}h1{color:#213f61}table{width:100%;border-collapse:collapse}th,td{text-align:left;padding:12px;border-bottom:1px solid #ddd}th{width:35%}</style></head>
<body><h1>Payment receipt</h1><p>{{ config('app.name') }}</p><table>
<tr><th>Customer</th><td>{{ $user->name }}</td></tr>
<tr><th>Date</th><td>{{ $payment->recorded_at ? \Carbon\Carbon::parse($payment->recorded_at)->format('d M Y') : 'Not available' }}</td></tr>
<tr><th>Item</th><td>{{ $payment->description }}</td></tr>
<tr><th>Type</th><td>{{ ucwords(str_replace('_', ' ', $payment->type)) }}</td></tr>
<tr><th>Amount paid</th><td>{{ strtoupper($payment->currency) }} {{ number_format((float) $payment->amount, 2) }}</td></tr>
<tr><th>Transaction</th><td>{{ $payment->transaction_id ?: 'Not available' }}</td></tr>
</table></body></html>
