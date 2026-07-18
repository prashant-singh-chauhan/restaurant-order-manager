<?php

namespace App\Http\Controllers;

use App\Actions\CreateTablesInBulk;
use App\Exceptions\PlanLimitException;
use App\Models\Outlet;
use App\Models\Table;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class TableController extends Controller
{
    /**
     * Create a contiguous run of tables in one action — "T-01" … "T-20".
     */
    public function bulkStore(Request $request, CreateTablesInBulk $action): RedirectResponse
    {
        $this->authorize('create', Table::class);

        $validated = $request->validate([
            'outlet_id' => ['required', 'integer'],
            'prefix' => ['required', 'string', 'max:10'],
            'from' => ['required', 'integer', 'min:1'],
            'to' => ['required', 'integer', 'gte:from', 'max:500'],
            'zone' => ['nullable', 'string', 'max:50'],
            'seats' => ['required', 'integer', 'min:1', 'max:50'],
        ]);

        // Scoped find → the outlet must belong to this tenant.
        $outlet = Outlet::findOrFail($validated['outlet_id']);

        try {
            $count = $action->handle(
                $outlet,
                $validated['prefix'],
                $validated['from'],
                $validated['to'],
                $validated['zone'] ?? null,
                $validated['seats'],
            );
        } catch (PlanLimitException $e) {
            return back()->withErrors(['plan' => $e->getMessage()]);
        }

        return back()->with('status', "{$count} tables created.");
    }
}
