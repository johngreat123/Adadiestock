<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Box pricing: a product may have a selling price for a full box. Full boxes
 * sold use the box price, loose pieces the piece price. Sale lines keep a
 * snapshot of both prices and the box size, plus the amount refunded.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->decimal('box_price', 12, 2)->nullable()->after('selling_price');
        });
        Schema::table('sale_items', function (Blueprint $table) {
            $table->unsignedInteger('units_per_box')->default(1)->after('qty');
            $table->decimal('box_price', 12, 2)->nullable()->after('unit_price');
            $table->decimal('returned_amount', 12, 2)->default(0)->after('returned_qty');
        });
        DB::statement('ALTER TABLE products ADD CONSTRAINT products_box_price_non_negative CHECK (box_price IS NULL OR box_price >= 0)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE products DROP CONSTRAINT products_box_price_non_negative');
        Schema::table('sale_items', fn (Blueprint $t) => $t->dropColumn(['units_per_box', 'box_price', 'returned_amount']));
        Schema::table('products', fn (Blueprint $t) => $t->dropColumn('box_price'));
    }
};
