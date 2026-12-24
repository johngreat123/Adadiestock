<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Who bought (optional): a name and/or phone on a normal sale, so the shop
 * can see each customer's history next to their credit sales.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            if (! Schema::hasColumn('sales', 'customer_name')) {
                $table->string('customer_name', 120)->nullable()->after('sold_by');
            }
            if (! Schema::hasColumn('sales', 'customer_phone')) {
                $table->string('customer_phone', 20)->nullable()->after('customer_name');
                $table->index('customer_phone');
            }
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropIndex(['customer_phone']);
            $table->dropColumn(['customer_name', 'customer_phone']);
        });
    }
};
