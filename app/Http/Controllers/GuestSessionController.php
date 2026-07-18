<?php

namespace App\Http\Controllers;

use App\Http\Middleware\ResolveGuestSession;
use App\Models\Table;
use App\Models\TableSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class GuestSessionController extends Controller
{
    /**
     * The guest's current session, resolved from their device cookie only.
     */
    public function show(Request $request): View
    {
        $session = $request->attributes->get('guestSession');

        abort_unless($session instanceof TableSession, 401);

        $session->load('table', 'restaurant');

        return view('guest.session', [
            'session' => $session,
            'paymentsEnabled' => filled(config('services.razorpay.key')),
            'aiEnabled' => $session->restaurant->hasFeature('ai'),
        ]);
    }

    /**
     * Prompt a joining guest for the table's 4-digit share code.
     */
    public function join(Table $table): View
    {
        abort_unless(
            TableSession::where('table_id', $table->id)->where('status', 'open')->exists(),
            404,
        );

        return view('guest.join', ['table' => $table]);
    }

    /**
     * Verify the share code and authorise this device on the existing session —
     * this is what stops a photographed QR from ordering off-premises (spec §5.6).
     */
    public function storeJoin(Request $request, Table $table): RedirectResponse
    {
        $validated = $request->validate(['share_code' => ['required', 'digits:4']]);

        $session = TableSession::where('table_id', $table->id)->where('status', 'open')->first();

        abort_unless($session, 404);

        if (! hash_equals($session->share_code, $validated['share_code'])) {
            throw ValidationException::withMessages([
                'share_code' => __('That code did not match this table.'),
            ]);
        }

        $token = Str::random(64);
        $session->devices()->create(['token_hash' => hash('sha256', $token)]);

        return redirect()->route('guest.session')->withCookie(ResolveGuestSession::cookie($token));
    }
}
