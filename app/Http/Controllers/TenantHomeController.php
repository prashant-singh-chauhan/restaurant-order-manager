<?php

namespace App\Http\Controllers;

use App\Models\Restaurant;
use Illuminate\View\View;

/**
 * The public landing at {slug}.dinesync.app. Resolves the tenant by subdomain
 * slug; an unknown or suspended slug is a 404 — a subdomain is never a way to
 * enumerate tenants.
 */
class TenantHomeController extends Controller
{
    public function show(string $slug): View
    {
        $restaurant = Restaurant::where('slug', $slug)
            ->where('is_active', true)
            ->firstOrFail();

        return view('tenant.home', ['restaurant' => $restaurant]);
    }
}
