<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * More ways to sell: drinks and food come by the sachet, cup, litre or
 * gallon too (sobolo, juice, water). The unit becomes a short text; the
 * app checks it against Product::UNITS.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('unit', 20)->default('piece')->change();
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->enum('unit', ['piece', 'pack', 'bottle', 'carton'])->default('piece')->change();
        });
    }
};
