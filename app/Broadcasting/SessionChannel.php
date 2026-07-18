<?php

namespace App\Broadcasting;

use App\Http\Middleware\ResolveGuestSession;
use App\Models\SessionDevice;
use App\Models\User;

class SessionChannel
{
    /**
     * A guest may listen to their tab stream only if their device cookie hashes
     * to a device authorised on this exact session. There is no logged-in user.
     */
    public function join(?User $user, string $uuid): bool
    {
        return static::deviceMatchesSession(request()->cookie(ResolveGuestSession::COOKIE), $uuid);
    }

    /**
     * Core authorization, extracted so it is directly testable without the
     * broadcasting HTTP endpoint or a signing driver.
     */
    public static function deviceMatchesSession(?string $token, string $uuid): bool
    {
        if (! is_string($token) || $token === '') {
            return false;
        }

        $device = SessionDevice::where('token_hash', hash('sha256', $token))->first();

        return (bool) ($device && $device->session && $device->session->uuid === $uuid);
    }
}
