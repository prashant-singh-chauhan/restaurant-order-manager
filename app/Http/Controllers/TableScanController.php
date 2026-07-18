<?php

namespace App\Http\Controllers;

use App\Actions\OpenTableSessionAction;
use App\Http\Middleware\ResolveGuestSession;
use App\Models\Table;
use App\Models\TableSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class TableScanController extends Controller
{
    /**
     * Resolve a scanned table QR and land the guest in a session.
     *
     * `signed` proves the URL is untampered; the version check proves the QR has
     * not been rotated. Then:
     *  - the guest's own open session on this table → resume;
     *  - a table already occupied by another party → join with the share code;
     *  - a free table → open a fresh session and set the device cookie.
     */
    public function scan(Request $request, Table $table, OpenTableSessionAction $opener): RedirectResponse
    {
        abort_unless((int) $request->query('v') === $table->qr_signature_version, 403);

        $current = $request->attributes->get('guestSession');

        if ($current instanceof TableSession && $current->table_id === $table->id && $current->isOpen()) {
            return redirect()->route('guest.session');
        }

        if (TableSession::where('table_id', $table->id)->where('status', 'open')->exists()) {
            return redirect()->route('guest.join', ['table' => $table->uuid]);
        }

        [, $token] = $opener->handle($table);

        return redirect()->route('guest.session')->withCookie(ResolveGuestSession::cookie($token));
    }
}
