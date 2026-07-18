<?php

namespace App\Actions;

use App\Models\Outlet;
use App\Models\Table;
use App\Services\PlanGate;
use Illuminate\Support\Facades\DB;

/**
 * Creates a contiguous run of tables ("T-01" … "T-20") in one transaction,
 * zero-padded to the width of the highest number. Shared by the HTTP controller
 * and the Livewire table manager so the naming rule — and the plan-limit check —
 * live in one place.
 */
class CreateTablesInBulk
{
    public function __construct(private readonly PlanGate $planGate) {}

    public function handle(Outlet $outlet, string $prefix, int $from, int $to, ?string $zone, int $seats): int
    {
        $count = $to - $from + 1;

        // Enforce the plan ceiling before writing a single row.
        $this->planGate->ensureWithinLimit($outlet->restaurant, 'tables', $count);

        $width = strlen((string) $to);

        DB::transaction(function () use ($outlet, $prefix, $from, $to, $zone, $seats, $width) {
            for ($number = $from; $number <= $to; $number++) {
                Table::create([
                    'restaurant_id' => $outlet->restaurant_id,
                    'outlet_id' => $outlet->id,
                    'name' => $prefix.str_pad((string) $number, $width, '0', STR_PAD_LEFT),
                    'zone' => $zone,
                    'seats' => $seats,
                    'sort_order' => $number,
                ]);
            }
        });

        return $count;
    }
}
