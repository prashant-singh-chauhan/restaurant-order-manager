<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('restaurant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('session_id')->unique()->constrained('table_sessions')->cascadeOnDelete(); // one invoice per session
            $table->string('invoice_no'); // "2026-27/0001" — embeds the fiscal year so it stays unique per restaurant
            $table->unsignedSmallInteger('fiscal_year'); // start year, e.g. 2026 for FY 2026-27
            $table->decimal('subtotal', 10, 2)->default(0);
            $table->decimal('discount', 10, 2)->default(0);
            $table->decimal('service_charge', 10, 2)->default(0);
            $table->decimal('tax', 10, 2)->default(0);
            $table->json('tax_breakup')->nullable(); // {rate, cgst, sgst}
            $table->decimal('rounding', 10, 2)->default(0); // may be negative
            $table->decimal('total', 10, 2)->default(0);
            $table->string('status')->default('unpaid'); // unpaid | paid | refunded
            $table->string('payment_mode')->nullable(); // cash | card | upi
            $table->unsignedBigInteger('coupon_id')->nullable(); // FK added in Phase 8
            $table->string('gateway_order_id')->nullable(); // Phase 7
            $table->timestamp('paid_at')->nullable();
            $table->foreignId('settled_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('pdf_path')->nullable();
            $table->timestamps();

            $table->unique(['restaurant_id', 'invoice_no']);
            $table->index(['restaurant_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('invoices');
    }
};
