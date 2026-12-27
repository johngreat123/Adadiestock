<?php

use App\Enums\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Each person has their own shop. Every shop table gets a shop_id, and
 * names and numbers that were unique for the whole site (SKU, barcode,
 * category name, receipt numbers) become unique per shop.
 *
 * What is already there becomes the shop of the owner who used it (the
 * seller with the most sales, else the first one), named as before. Other
 * people create their own shop the next time they sign in.
 */
return new class extends Migration
{
    /** table => the parent it takes its shop from when filling in old rows (null: it is a top table) */
    public const TABLES = [
        'categories' => null,
        'products' => null,
        'goods_receipts' => null,
        'sales' => null,
        'leases' => null,
        'product_images' => ['products', 'product_id'],
        'product_price_history' => ['products', 'product_id'],
        'goods_receipt_items' => ['goods_receipts', 'goods_receipt_id'],
        'sale_items' => ['sales', 'sale_id'],
        'sale_returns' => ['sales', 'sale_id'],
        'stock_adjustments' => ['products', 'product_id'],
        'stock_movements' => ['products', 'product_id'],
        'lease_items' => ['leases', 'lease_id'],
        'lease_payments' => ['leases', 'lease_id'],
    ];

    /** unique index => [table, columns] (made per shop) */
    private const UNIQUES = [
        'categories_name_unique' => ['categories', 'name'],
        'categories_slug_unique' => ['categories', 'slug'],
        'products_sku_unique' => ['products', 'sku'],
        'products_barcode_unique' => ['products', 'barcode'],
        'goods_receipts_reference_unique' => ['goods_receipts', 'reference'],
        'sales_number_unique' => ['sales', 'number'],
        'leases_number_unique' => ['leases', 'number'],
    ];

    /** Append-only ledgers: their triggers refuse updates, so they are set aside while old rows are filled in. */
    private const LEDGERS = ['stock_movements', 'product_price_history'];

    public function up(): void
    {
        Schema::create('shops', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('hidden_at')->nullable();
            $table->string('hidden_reason', 255)->nullable();
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('shop_id')->nullable()->after('role')->constrained('shops')->nullOnDelete();
        });

        foreach (array_keys(self::TABLES) as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->foreignId('shop_id')->nullable()->after('id')->constrained('shops')->restrictOnDelete();
            });
        }
        Schema::table('activity_logs', function (Blueprint $table) {
            $table->unsignedBigInteger('shop_id')->nullable()->after('user_id')->index();
        });

        // Numbers count per shop.
        Schema::table('document_sequences', function (Blueprint $table) {
            $table->unsignedBigInteger('shop_id')->default(0)->first();
        });
        DB::statement('ALTER TABLE document_sequences DROP PRIMARY KEY, ADD PRIMARY KEY (shop_id, name, year)');

        foreach (self::UNIQUES as $index => [$table, $column]) {
            Schema::table($table, function (Blueprint $t) use ($index, $column) {
                $t->dropUnique($index);
                $t->unique(['shop_id', $column]);
            });
        }

        $this->adoptExistingData();
    }

    private function adoptExistingData(): void
    {
        $hasData = DB::table('products')->exists() || DB::table('categories')->exists() || DB::table('sales')->exists();
        $sellers = DB::table('users')->where('role', Role::Seller->value)->whereNull('removed_at');
        $owner = (clone $sellers)
            ->leftJoin('sales', 'sales.sold_by', '=', 'users.id')
            ->groupBy('users.id')->orderByRaw('COUNT(sales.id) DESC')->orderBy('users.id')
            ->value('users.id') ?? (clone $sellers)->orderBy('id')->value('id');
        if (! $hasData && $owner === null) {
            return;
        }
        $name = json_decode((string) DB::table('settings')->where('key', 'business_name')->value('value'), true);
        $shopId = DB::table('shops')->insertGetId([
            'name' => is_string($name) && $name !== '' ? mb_substr($name, 0, 80) : 'My shop',
            'owner_id' => $owner, 'created_at' => now(), 'updated_at' => now(),
        ]);
        if ($owner !== null) {
            DB::table('users')->where('id', $owner)->update(['shop_id' => $shopId]);
        }

        $mysql = in_array(DB::getDriverName(), ['mysql', 'mariadb'], true);
        if ($mysql) {
            foreach (self::LEDGERS as $t) {
                DB::unprepared("DROP TRIGGER IF EXISTS {$t}_no_update");
            }
        }
        try {
            foreach (array_keys(self::TABLES) as $t) {
                DB::table($t)->whereNull('shop_id')->update(['shop_id' => $shopId]);
            }
            // Old audit entries stay as they are (append-only); people still see their own.
            DB::table('document_sequences')->where('shop_id', 0)->update(['shop_id' => $shopId]);
        } finally {
            if ($mysql) {
                foreach (self::LEDGERS as $t) {
                    DB::unprepared("CREATE TRIGGER {$t}_no_update BEFORE UPDATE ON {$t}
                        FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$t} is append-only'");
                }
            }
        }
    }

    public function down(): void
    {
        // Links to shops first: they lean on the per-shop unique indexes.
        foreach (array_keys(self::TABLES) as $name) {
            if (Schema::hasColumn($name, 'shop_id')) {
                Schema::table($name, fn (Blueprint $t) => $t->dropForeign(['shop_id']));
            }
        }
        foreach (self::UNIQUES as $index => [$table, $column]) {
            $perShop = $table.'_shop_id_'.$column.'_unique';
            Schema::table($table, function (Blueprint $t) use ($table, $column, $index, $perShop) {
                if (Schema::hasIndex($table, $perShop)) {
                    $t->dropUnique($perShop);
                }
                if (! Schema::hasIndex($table, $index)) {
                    $t->unique($column, $index);
                }
            });
        }
        foreach (array_keys(self::TABLES) as $name) {
            if (Schema::hasColumn($name, 'shop_id')) {
                Schema::table($name, fn (Blueprint $t) => $t->dropColumn('shop_id'));
            }
        }
        DB::table('document_sequences')->where('shop_id', '<>', 0)->update(['shop_id' => 0]);
        DB::statement('ALTER TABLE document_sequences DROP PRIMARY KEY, ADD PRIMARY KEY (name, year)');
        Schema::table('document_sequences', fn (Blueprint $t) => $t->dropColumn('shop_id'));
        Schema::table('activity_logs', fn (Blueprint $t) => $t->dropColumn('shop_id'));
        Schema::table('users', fn (Blueprint $t) => $t->dropConstrainedForeignId('shop_id'));
        Schema::dropIfExists('shops');
    }
};
