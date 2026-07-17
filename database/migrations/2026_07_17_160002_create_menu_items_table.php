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
        // MariaDB 10.4 has no native JSON type, so a JSON path cannot be indexed
        // directly. Index the primary-locale name via a STORED generated column so
        // menu search hits a B-tree instead of table-scanning LONGTEXT (§0.1 item 2).
        // SQLite's json_extract already unquotes scalars; MariaDB/MySQL needs
        // json_unquote — hence the driver-specific expression.
        $nameEnExpr = Schema::getConnection()->getDriverName() === 'sqlite'
            ? "json_extract(name, '\$.en')"
            : "json_unquote(json_extract(name, '\$.en'))";

        Schema::create('menu_items', function (Blueprint $table) use ($nameEnExpr) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('restaurant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('category_id')->constrained('menu_categories')->cascadeOnDelete();

            $table->json('name'); // i18n
            $table->string('name_en')->nullable()->storedAs($nameEnExpr); // indexed search key
            $table->json('description')->nullable(); // i18n
            $table->decimal('price', 10, 2)->default(0);
            $table->boolean('veg_flag')->default(false);
            $table->string('image')->nullable();
            $table->unsignedInteger('prep_minutes')->nullable();

            // AI-enriched — columns created now, populated in Phase 10.
            $table->unsignedInteger('calories')->nullable();
            $table->string('calorie_source')->nullable(); // ai | manual
            $table->string('description_source')->nullable(); // ai | manual
            $table->json('macros')->nullable();
            $table->json('allergens')->nullable();
            $table->json('diet_tags')->nullable();

            // Review denormalisation — populated in Phase 8.
            $table->decimal('rating_avg', 3, 2)->default(0);
            $table->unsignedInteger('rating_count')->default(0);

            $table->boolean('is_available')->default(true);
            $table->unsignedInteger('stock_count')->nullable(); // auto sold-out hook, Phase 11
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['restaurant_id', 'category_id']);
            $table->index(['restaurant_id', 'is_available']);
            $table->index('name_en');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('menu_items');
    }
};
