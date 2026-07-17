<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Table;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use SimpleSoftwareIO\QrCode\Facades\QrCode;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class TableQrController extends Controller
{
    /**
     * The QR as a raw SVG. SVG only — PNG needs the imagick extension, dropped in
     * Phase 0 (Finding 3). Vector scales to any print size without pixelation.
     */
    public function svg(Table $table): Response
    {
        $this->authorize('view', $table);

        return response(
            QrCode::format('svg')->size(300)->margin(1)->generate($table->qrUrl()),
            200,
            ['Content-Type' => 'image/svg+xml'],
        );
    }

    /**
     * A 4×6" tent card PDF. The QR is embedded as a base64 data-URI <img>, never
     * inline <svg>: dompdf silently drops inline SVG and renders a blank QR
     * (Phase 0 Finding 4).
     */
    public function tentCard(Table $table): SymfonyResponse
    {
        $this->authorize('view', $table);

        return Pdf::loadView('pdf.tent-card', [
            'table' => $table,
            'qrImg' => $this->qrDataUri($table),
        ])->setPaper([0, 0, 288, 432])->download("tent-{$table->name}.pdf");
    }

    /**
     * A printable sheet of every table's QR.
     */
    public function sheet(): SymfonyResponse
    {
        $this->authorize('viewAny', Table::class);

        $tables = Table::orderBy('sort_order')->orderBy('name')->get();
        $qr = $tables->mapWithKeys(fn (Table $table) => [$table->id => $this->qrDataUri($table)]);

        return Pdf::loadView('pdf.qr-sheet', ['tables' => $tables, 'qr' => $qr])
            ->download('qr-sheet.pdf');
    }

    /**
     * Rotate a table's QR and audit it. Every printed copy dies immediately.
     */
    public function regenerate(Table $table): RedirectResponse
    {
        $this->authorize('update', $table);

        $from = $table->qr_signature_version;
        $table->regenerateQr();

        ActivityLog::record('table.qr_regenerated', $table, [
            'from' => $from,
            'to' => $table->qr_signature_version,
        ]);

        return back()->with('status', "QR for {$table->name} regenerated. Printed copies are now invalid.");
    }

    /**
     * The QR SVG as a base64 data URI, ready to embed as a dompdf <img> src.
     */
    private function qrDataUri(Table $table): string
    {
        return 'data:image/svg+xml;base64,'.base64_encode(
            QrCode::format('svg')->size(420)->margin(1)->generate($table->qrUrl())
        );
    }
}
