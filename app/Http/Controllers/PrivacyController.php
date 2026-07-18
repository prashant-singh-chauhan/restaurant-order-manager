<?php

namespace App\Http\Controllers;

use App\Services\GuestPrivacyService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Owner-facing DPDP/GDPR tools: export a guest's data as JSON, or forget them
 * (anonymise PII, keep invoices). Scoped to the owner's restaurant.
 */
class PrivacyController extends Controller
{
    public function show(): View
    {
        return view('privacy');
    }

    public function export(Request $request, GuestPrivacyService $privacy): StreamedResponse
    {
        $validated = $request->validate(['phone' => ['required', 'string', 'max:20']]);
        $data = $privacy->export($request->user()->restaurant, $validated['phone']);

        $filename = 'guest-'.preg_replace('/\D/', '', $validated['phone']).'.json';

        return response()->streamDownload(
            fn () => print (json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)),
            $filename,
            ['Content-Type' => 'application/json'],
        );
    }

    public function forget(Request $request, GuestPrivacyService $privacy): RedirectResponse
    {
        $validated = $request->validate(['phone' => ['required', 'string', 'max:20']]);
        $privacy->forget($request->user()->restaurant, $validated['phone']);

        return back()->with('status', 'Guest data anonymised. Invoices were preserved.');
    }
}
