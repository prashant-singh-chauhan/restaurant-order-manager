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
        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('restaurant_id')->constrained()->cascadeOnDelete();
            // The verified-visit guarantee: every review is bound to a real session.
            $table->foreignId('session_id')->constrained('table_sessions')->cascadeOnDelete();
            $table->foreignId('item_id')->nullable()->constrained('menu_items')->nullOnDelete(); // null = overall
            $table->unsignedTinyInteger('rating'); // 1..5
            $table->text('comment')->nullable();
            $table->json('photos')->nullable();
            $table->json('sentiment')->nullable(); // created now, Phase 10 populates
            $table->text('reply')->nullable();
            $table->timestamp('replied_at')->nullable();
            $table->boolean('is_public')->default(true); // <=3 stars are private feedback
            $table->timestamps();

            $table->index(['restaurant_id', 'item_id']);
            $table->index('session_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('reviews');
    }
};
