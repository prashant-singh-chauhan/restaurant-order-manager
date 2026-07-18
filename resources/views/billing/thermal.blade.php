<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Bill {{ $invoice->invoice_no }}</title>
    <style>
        /* 80mm thermal: pure black-on-white monospace, no colour — thermal
           printers render greys as mud, so this is a dedicated stylesheet. */
        @page { size: 80mm auto; margin: 0; }
        * { font-family: 'DejaVu Sans Mono', 'Courier New', monospace; box-sizing: border-box; }
        body { width: 80mm; margin: 0 auto; padding: 4mm; color: #000; background: #fff; font-size: 12px; }
        .center { text-align: center; }
        .row { display: flex; justify-content: space-between; gap: 8px; }
        .muted { font-size: 11px; }
        hr { border: 0; border-top: 1px dashed #000; margin: 6px 0; }
        .grand { font-weight: bold; font-size: 14px; }
        @media print { .noprint { display: none; } }
    </style>
</head>
<body onload="window.print()">
    <div class="center">
        <strong>{{ $invoice->restaurant->name }}</strong><br>
        @if ($invoice->restaurant->gstin)
            <span class="muted">GSTIN {{ $invoice->restaurant->gstin }}</span><br>
        @endif
        Tax Invoice
    </div>
    <hr>
    <div>No: {{ $invoice->invoice_no }}</div>
    <div>Date: {{ $invoice->created_at->format('d/m/Y H:i') }}</div>
    <div>Table: {{ $invoice->session->table->name }}</div>
    <hr>

    @foreach ($lines as $line)
        @php
            $addons = collect($line->addons ?? [])->reduce(fn ($c, $a) => bcadd($c, bcmul((string) $a['price'], (string) ($a['qty'] ?? 1), 2), 2), '0');
            $amount = bcmul(bcadd((string) $line->unit_price, $addons, 2), (string) $line->qty, 2);
        @endphp
        <div class="row">
            <span>{{ $line->qty }}× {{ $line->item_name_snapshot }}</span>
            <span>{{ $amount }}</span>
        </div>
        @if (! empty($line->addons))
            <div class="muted">&nbsp;&nbsp;+ {{ collect($line->addons)->pluck('name')->join(', ') }}</div>
        @endif
    @endforeach

    <hr>
    <div class="row"><span>Subtotal</span><span>{{ $invoice->subtotal }}</span></div>
    @if ((float) $invoice->discount > 0)
        <div class="row"><span>Discount</span><span>-{{ $invoice->discount }}</span></div>
    @endif
    @if ((float) $invoice->service_charge > 0)
        <div class="row"><span>Service charge</span><span>{{ $invoice->service_charge }}</span></div>
    @endif
    @if (! empty($invoice->tax_breakup))
        <div class="row"><span>CGST</span><span>{{ $invoice->tax_breakup['cgst'] }}</span></div>
        <div class="row"><span>SGST</span><span>{{ $invoice->tax_breakup['sgst'] }}</span></div>
    @endif
    @if ((float) $invoice->rounding != 0)
        <div class="row"><span>Rounding</span><span>{{ $invoice->rounding }}</span></div>
    @endif
    <hr>
    <div class="row grand"><span>TOTAL</span><span>Rs {{ $invoice->total }}</span></div>
    <hr>
    <div class="center muted">Thank you! Visit again.</div>

    <button class="noprint" onclick="window.print()" style="margin-top:10px;width:100%;padding:8px;">Print</button>
</body>
</html>
