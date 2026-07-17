<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <style>
        @page { margin: 0; }
        body { font-family: DejaVu Sans, sans-serif; text-align: center; color: #0b0b0d; }
        .wrap { padding: 28px 20px; }
        .name { font-size: 30px; font-weight: bold; margin-bottom: 6px; }
        .lead { font-size: 13px; color: #555; margin-bottom: 14px; }
        .qr { margin: 0 auto; }
        .foot { margin-top: 16px; font-size: 14px; font-weight: bold; }
        .code { margin-top: 4px; font-size: 11px; color: #888; }
    </style>
</head>
<body>
    <div class="wrap">
        <div class="name">{{ $table->name }}</div>
        <div class="lead">Scan to view the menu &amp; order</div>

        @if ($qrImg)
            <img class="qr" src="{{ $qrImg }}" width="220" height="220" alt="QR">
        @endif

        <div class="foot">{{ $table->restaurant->name }}</div>
        @if ($table->zone)
            <div class="code">{{ $table->zone }}</div>
        @endif
    </div>
</body>
</html>
