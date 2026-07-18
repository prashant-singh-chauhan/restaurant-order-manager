<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: DejaVu Sans, sans-serif; color: #111; font-size: 12px; }
        h1 { font-size: 18px; margin: 0; }
        .muted { color: #666; }
        .right { text-align: right; }
        .head { margin-bottom: 16px; }
        table { width: 100%; border-collapse: collapse; }
        .lines th { text-align: left; border-bottom: 1px solid #999; padding: 6px 4px; }
        .lines td { padding: 6px 4px; border-bottom: 1px solid #eee; }
        .totals { margin-top: 12px; width: 55%; margin-left: 45%; }
        .totals td { padding: 3px 4px; }
        .grand td { border-top: 1px solid #999; font-weight: bold; font-size: 14px; }
    </style>
</head>
<body>
    <div class="head">
        <table>
            <tr>
                <td>
                    <h1>{{ $invoice->restaurant->name }}</h1>
                    @if ($invoice->restaurant->gstin)
                        <div class="muted">GSTIN: {{ $invoice->restaurant->gstin }}</div>
                    @endif
                </td>
                <td class="right">
                    <strong>Tax Invoice</strong><br>
                    <span class="muted">No:</span> {{ $invoice->invoice_no }}<br>
                    <span class="muted">Date:</span> {{ $invoice->created_at->format('d M Y, H:i') }}<br>
                    <span class="muted">Table:</span> {{ $invoice->session->table->name }}
                </td>
            </tr>
        </table>
    </div>

    <table class="lines">
        <thead>
            <tr>
                <th>Item</th>
                <th class="right">Qty</th>
                <th class="right">Rate</th>
                <th class="right">Amount</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($lines as $line)
                @php
                    $addons = collect($line->addons ?? [])->reduce(fn ($c, $a) => bcadd($c, bcmul((string) $a['price'], (string) ($a['qty'] ?? 1), 2), 2), '0');
                    $unit = bcadd((string) $line->unit_price, $addons, 2);
                    $amount = bcmul($unit, (string) $line->qty, 2);
                @endphp
                <tr>
                    <td>
                        {{ $line->item_name_snapshot }}
                        @if (! empty($line->addons))
                            <div class="muted">+ {{ collect($line->addons)->pluck('name')->join(', ') }}</div>
                        @endif
                    </td>
                    <td class="right">{{ $line->qty }}</td>
                    <td class="right">{{ $unit }}</td>
                    <td class="right">{{ $amount }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="totals">
        <tr><td>Subtotal</td><td class="right">₹{{ $invoice->subtotal }}</td></tr>
        @if ((float) $invoice->discount > 0)
            <tr><td>Discount</td><td class="right">−₹{{ $invoice->discount }}</td></tr>
        @endif
        @if ((float) $invoice->service_charge > 0)
            <tr><td>Service charge</td><td class="right">₹{{ $invoice->service_charge }}</td></tr>
        @endif
        @if (! empty($invoice->tax_breakup))
            <tr><td>CGST ({{ $invoice->tax_breakup['rate'] / 2 }}%)</td><td class="right">₹{{ $invoice->tax_breakup['cgst'] }}</td></tr>
            <tr><td>SGST ({{ $invoice->tax_breakup['rate'] / 2 }}%)</td><td class="right">₹{{ $invoice->tax_breakup['sgst'] }}</td></tr>
        @endif
        @if ((float) $invoice->rounding != 0)
            <tr><td>Rounding</td><td class="right">₹{{ $invoice->rounding }}</td></tr>
        @endif
        <tr class="grand"><td>Total</td><td class="right">₹{{ $invoice->total }}</td></tr>
    </table>
</body>
</html>
