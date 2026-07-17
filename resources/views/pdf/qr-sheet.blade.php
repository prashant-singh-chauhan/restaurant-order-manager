<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: DejaVu Sans, sans-serif; color: #0b0b0d; }
        table { width: 100%; border-collapse: collapse; }
        td { width: 33%; text-align: center; padding: 14px 6px; vertical-align: top; }
        .name { font-weight: bold; font-size: 15px; margin-bottom: 6px; }
    </style>
</head>
<body>
    <table>
        @foreach ($tables->chunk(3) as $row)
            <tr>
                @foreach ($row as $table)
                    <td>
                        <div class="name">{{ $table->name }}</div>
                        <img src="{{ $qr[$table->id] }}" width="150" height="150" alt="QR">
                    </td>
                @endforeach
            </tr>
        @endforeach
    </table>
</body>
</html>
