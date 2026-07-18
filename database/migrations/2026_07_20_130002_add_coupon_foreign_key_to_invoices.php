<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Backfill the FK for invoices.coupon_id (the column was created nullable
     * without a constraint in Phase 6). SQLite can't ADD a foreign key to an
     * existing table, so the constraint is applied only on the real driver
     * (MariaDB); the nullable column already exists everywhere.
     */
    public function up(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            return;
        }

        Schema::table('invoices', function ($table) {
            $table->foreign('coupon_id')->references('id')->on('coupons')->nullOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            return;
        }

        Schema::table('invoices', function ($table) {
            $table->dropForeign(['coupon_id']);
        });
    }
};
