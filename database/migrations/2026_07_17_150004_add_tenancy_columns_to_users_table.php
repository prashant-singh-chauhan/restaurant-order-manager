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
        Schema::table('users', function (Blueprint $table) {
            $table->uuid('uuid')->nullable()->unique()->after('id');
            $table->foreignId('restaurant_id')->nullable()->after('uuid')->constrained('restaurants')->nullOnDelete();
            $table->foreignId('outlet_id')->nullable()->after('restaurant_id')->constrained('outlets')->nullOnDelete();
            $table->string('phone')->nullable()->after('email');
            $table->string('pin')->nullable()->after('password'); // hashed 4-digit PIN
            $table->string('zone')->nullable()->after('pin');
            $table->text('two_factor_secret')->nullable()->after('zone');
            $table->boolean('is_active')->default(true)->after('two_factor_secret');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('restaurant_id');
            $table->dropConstrainedForeignId('outlet_id');
            $table->dropColumn(['uuid', 'phone', 'pin', 'zone', 'two_factor_secret', 'is_active']);
        });
    }
};
