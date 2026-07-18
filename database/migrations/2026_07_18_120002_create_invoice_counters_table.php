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
        // One counter row per restaurant per fiscal year. Locked (FOR UPDATE) on
        // each allocation so concurrent settlements produce gapless invoice
        // numbers — never max()+1, which two settlements would collide on.
        Schema::create('invoice_counters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restaurant_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('fiscal_year');
            $table->unsignedInteger('next_no')->default(1);
            $table->timestamps();

            $table->unique(['restaurant_id', 'fiscal_year']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('invoice_counters');
    }
};
