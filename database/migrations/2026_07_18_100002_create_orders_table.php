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
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('restaurant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('session_id')->constrained('table_sessions')->cascadeOnDelete();
            $table->unsignedInteger('round_no');
            $table->string('status')->default('placed'); // placed | accepted | rejected
            $table->string('placed_by_type')->default('guest'); // guest | waiter
            $table->foreignId('placed_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->decimal('subtotal', 10, 2)->default(0);
            $table->string('idempotency_key');
            $table->timestamps();

            // The constraint IS the idempotency guarantee (double-tap safety).
            $table->unique(['session_id', 'idempotency_key']);
            $table->index(['restaurant_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
