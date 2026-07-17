<?php

namespace App\Http\Controllers;

use App\Models\Table;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TableScanController extends Controller
{
    /**
     * Resolve a scanned table QR. The `signed` middleware proves the URL was not
     * tampered with; the explicit version check proves the QR has not been
     * rotated. Both are required — a regenerated QR keeps a valid signature, so
     * only the version comparison catches it (guide §4.2).
     *
     * Phase 4 turns this landing into a full guest session.
     */
    public function scan(Request $request, Table $table): View
    {
        abort_unless((int) $request->query('v') === $table->qr_signature_version, 403);

        return view('guest.table-landing', ['table' => $table]);
    }
}
