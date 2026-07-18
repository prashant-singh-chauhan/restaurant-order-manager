<?php

namespace App\Http\Middleware;

use App\Enums\SessionStatus;
use App\Models\SessionDevice;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolves the current guest session from the device cookie and nothing else.
 * The cookie holds an opaque token; the server hashes it and looks up the
 * authorised device. A client-supplied session id is never trusted — there is
 * no way to address a session you don't hold the token for, so cross-session
 * access is impossible by construction.
 */
class ResolveGuestSession
{
    public const COOKIE = 'guest_session';

    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->cookie(self::COOKIE);
        $session = null;

        if (is_string($token) && $token !== '') {
            $device = SessionDevice::where('token_hash', hash('sha256', $token))->first();

            if ($device && in_array($device->session?->status, [SessionStatus::Open, SessionStatus::BillRequested], true)) {
                $session = $device->session;
            }
        }

        $request->attributes->set('guestSession', $session);

        return $next($request);
    }

    /**
     * Build the HTTP-only, SameSite=Lax cookie carrying a device's raw token.
     */
    public static function cookie(string $token): Cookie
    {
        return cookie(
            self::COOKIE,
            $token,
            60 * 12, // 12 hours
            null,
            null,
            app()->isProduction(), // secure in production
            true, // httpOnly
            false,
            'lax',
        );
    }
}
