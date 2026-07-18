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
        // One row per guest device authorised for a session. The opener creates
        // the first; each share-code join adds another — so several phones can
        // order into one running tab. Only the sha256 of the cookie token is
        // stored (indexed for O(1) resolution); the raw token lives only in the
        // guest's HTTP-only cookie.
        Schema::create('session_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('session_id')->constrained('table_sessions')->cascadeOnDelete();
            $table->char('token_hash', 64)->unique();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('created_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('session_devices');
    }
};
