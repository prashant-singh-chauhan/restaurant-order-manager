<?php

namespace App\Http\Controllers;

use App\Models\Outlet;
use App\Models\Table;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TableController extends Controller
{
    /**
     * Create a contiguous run of tables in one action — "T-01" … "T-20". Names
     * are zero-padded to the width of the highest number so they sort naturally.
     */
    public function bulkStore(Request $request): RedirectResponse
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
        $width = strlen((string) $validated['to']);

        DB::transaction(function () use ($validated, $outlet, $width) {
            for ($number = $validated['from']; $number <= $validated['to']; $number++) {
                Table::create([
                    'outlet_id' => $outlet->id,
                    'name' => $validated['prefix'].str_pad((string) $number, $width, '0', STR_PAD_LEFT),
                    'zone' => $validated['zone'],
                    'seats' => $validated['seats'],
                    'sort_order' => $number,
                ]);
            }
        });

        $count = $validated['to'] - $validated['from'] + 1;

        return back()->with('status', "{$count} tables created.");
    }
}
