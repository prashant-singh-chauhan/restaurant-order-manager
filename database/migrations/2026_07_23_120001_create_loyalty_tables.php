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
        Schema::create('loyalty_accounts', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('restaurant_id')->constrained()->cascadeOnDelete();
            $table->string('phone');
            $table->string('name')->nullable();
            $table->integer('points')->default(0);          // redeemable balance
            $table->unsignedInteger('lifetime_points')->default(0); // drives tier, never spent down
            $table->string('tier')->default('bronze');
            $table->date('birthday')->nullable();
            $table->timestamps();

            $table->unique(['restaurant_id', 'phone']); // one loyalty account per phone per tenant
        });

        Schema::create('loyalty_transactions', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('restaurant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('loyalty_account_id')->constrained()->cascadeOnDelete();
            $table->string('type');                 // earn | redeem | adjust
            $table->integer('points');              // signed: +earn, -redeem
            $table->integer('balance_after');       // the balance immediately after this row (audit)
            $table->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
            $table->string('note')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index('loyalty_account_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('loyalty_transactions');
        Schema::dropIfExists('loyalty_accounts');
    }
};
