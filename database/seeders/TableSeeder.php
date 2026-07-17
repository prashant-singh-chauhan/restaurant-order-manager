<?php

namespace Database\Seeders;

use App\Enums\TableStatus;
use App\Models\Outlet;
use App\Models\Table;
use Illuminate\Database\Seeder;

class TableSeeder extends Seeder
{
    /**
     * 12 tables across two zones for the demo outlet.
     */
    public function run(): void
    {
        $outlet = Outlet::whereHas('restaurant', fn ($query) => $query->where('slug', 'dinesync-demo'))->first();

        if (! $outlet) {
            return;
        }

        $zones = ['Ground' => 8, 'Rooftop' => 4];
        $number = 1;

        foreach ($zones as $zone => $count) {
            for ($i = 0; $i < $count; $i++) {
                Table::create([
                    'restaurant_id' => $outlet->restaurant_id,
                    'outlet_id' => $outlet->id,
                    'name' => 'T-'.str_pad((string) $number, 2, '0', STR_PAD_LEFT),
                    'zone' => $zone,
                    'seats' => $zone === 'Rooftop' ? 6 : 4,
                    'status' => TableStatus::Free,
                    'sort_order' => $number,
                ]);

                $number++;
            }
        }
    }
}
