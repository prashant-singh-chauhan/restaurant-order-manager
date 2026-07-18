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
        Schema::create('table_sessions', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique(); // drives session.{uuid} channel + API
            $table->foreignId('restaurant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('table_id')->constrained('tables')->cascadeOnDelete();
            $table->string('status')->default('open'); // open | bill_requested | closed
            $table->char('share_code', 4); // 4-digit join code (spec §5.6)
            $table->string('guest_phone')->nullable();
            $table->unsignedSmallInteger('guest_count')->nullable();
            $table->foreignId('opened_by')->nullable()->constrained('users')->nullOnDelete(); // staff, else guest
            $table->timestamp('last_activity_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            // Per-device token hashes live in session_devices so many phones can
            // share one tab — the product's differentiator. Only hashes are stored.
            $table->index(['restaurant_id', 'status']);
            $table->index(['table_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('table_sessions');
    }
};
