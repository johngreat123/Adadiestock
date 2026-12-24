<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Document sequences, goods receipts, sales, adjustments and the stock ledger.
 * See docs/phase1-design.md §1.3–1.5.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_sequences', function (Blueprint $table) {
            $table->string('name', 30);
            $table->unsignedSmallInteger('year');
            $table->unsignedInteger('next_value')->default(1);
            $table->primary(['name', 'year']);
        });

        // Stock counted in at the shop. Saving a receipt is final: the good
        // units go straight into stock. Mistakes are fixed with an adjustment.
        Schema::create('goods_receipts', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 30)->unique();
            $table->date('received_on');
            $table->text('notes')->nullable();
            $table->string('photo_path')->nullable();
            $table->foreignId('received_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index('received_on');
        });

        Schema::create('goods_receipt_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('goods_receipt_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->unsignedInteger('damaged')->default(0);

            $table->unique(['goods_receipt_id', 'product_id']);
        });
        DB::statement('ALTER TABLE goods_receipt_items ADD CONSTRAINT receipt_items_quantity_positive CHECK (quantity > 0)');
        DB::statement('ALTER TABLE goods_receipt_items ADD CONSTRAINT receipt_items_damaged_le_quantity CHECK (damaged <= quantity)');

        Schema::create('sales', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30)->unique();
            $table->char('idempotency_key', 36)->unique();
            $table->foreignId('sold_by')->constrained('users')->restrictOnDelete();
            $table->enum('payment_method', ['cash', 'momo', 'card']);
            $table->string('momo_ref', 50)->nullable();
            $table->decimal('subtotal', 12, 2);
            $table->decimal('total', 12, 2);
            $table->enum('status', ['completed', 'partially_returned', 'returned'])->default('completed');
            $table->timestamp('sold_at');
            $table->timestamps();

            $table->index('sold_at');
        });

        Schema::create('sale_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('qty');
            $table->decimal('unit_price', 12, 2);
            $table->decimal('unit_cost', 12, 2)->nullable();
            $table->decimal('line_total', 12, 2);
            $table->unsignedInteger('returned_qty')->default(0);
        });
        DB::statement('ALTER TABLE sale_items ADD CONSTRAINT sale_items_qty_positive CHECK (qty > 0)');
        DB::statement('ALTER TABLE sale_items ADD CONSTRAINT sale_items_returned_le_qty CHECK (returned_qty <= qty)');

        Schema::create('sale_returns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained()->restrictOnDelete();
            $table->foreignId('sale_item_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('qty');
            $table->string('reason', 255);
            $table->boolean('restock')->default(true);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at');
        });

        Schema::create('stock_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->enum('type', ['damage', 'count_correction', 'found', 'other']);
            $table->integer('qty');
            $table->string('reason', 255);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->integer('qty');
            $table->enum('type', ['goods_in', 'sale', 'return', 'damage', 'adjustment', 'reversal']);
            $table->string('source_type', 100);
            $table->unsignedBigInteger('source_id');
            $table->integer('balance_after');
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('note', 255)->nullable();
            $table->timestamp('created_at');

            $table->index(['product_id', 'created_at']);
            $table->index(['source_type', 'source_id']);
        });
        DB::statement('ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_qty_non_zero CHECK (qty <> 0)');
        DB::statement('ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_balance_non_negative CHECK (balance_after >= 0)');

        foreach (['stock_movements', 'product_price_history'] as $table) {
            DB::unprepared("CREATE TRIGGER {$table}_no_update BEFORE UPDATE ON {$table}
                FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$table} is append-only'");
            DB::unprepared("CREATE TRIGGER {$table}_no_delete BEFORE DELETE ON {$table}
                FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$table} is append-only'");
        }
    }

    public function down(): void
    {
        foreach (['stock_movements', 'product_price_history'] as $table) {
            DB::unprepared("DROP TRIGGER IF EXISTS {$table}_no_update");
            DB::unprepared("DROP TRIGGER IF EXISTS {$table}_no_delete");
        }
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('stock_adjustments');
        Schema::dropIfExists('sale_returns');
        Schema::dropIfExists('sale_items');
        Schema::dropIfExists('sales');
        Schema::dropIfExists('goods_receipt_items');
        Schema::dropIfExists('goods_receipts');
        Schema::dropIfExists('document_sequences');
    }
};
