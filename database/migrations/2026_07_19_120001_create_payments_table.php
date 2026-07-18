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
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('restaurant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->string('gateway'); // razorpay | stripe
            $table->string('gateway_ref'); // the gateway's payment id (pay_xxx)
            $table->decimal('amount', 10, 2);
            $table->string('status')->default('captured'); // created | captured | failed | refunded
            $table->json('split_meta')->nullable(); // Phase 7 Slice 2: equal/by-item/custom share
            $table->timestamp('captured_at')->nullable();
            $table->timestamp('refunded_at')->nullable();
            $table->timestamps();

            // The webhook replay defence: a gateway payment id can be recorded at
            // most once. A replayed webhook that reaches the insert loses here.
            $table->unique(['gateway', 'gateway_ref']);
            $table->index(['restaurant_id', 'invoice_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
