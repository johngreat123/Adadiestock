<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Leases: goods given to a customer or company now, paid in parts. The goods
 * leave stock when the lease is made; payments add up until the balance is 0.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leases', function (Blueprint $table) {
            $table->id();
            $table->string('number', 32)->unique();
            $table->string('customer_name', 120);
            $table->string('customer_phone', 20)->nullable();
            $table->string('note', 500)->nullable();
            $table->decimal('total', 12, 2);
            $table->decimal('paid', 12, 2)->default(0);
            $table->enum('status', ['open', 'paid'])->default('open');
            $table->date('next_due_date')->nullable();
            $table->decimal('next_due_amount', 12, 2)->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('leased_at');
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'next_due_date']);
        });
        DB::statement('ALTER TABLE leases ADD CONSTRAINT leases_paid_within_total CHECK (paid >= 0 AND paid <= total)');

        Schema::create('lease_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lease_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('qty');
            $table->unsignedSmallInteger('units_per_box')->default(1);
            $table->decimal('unit_price', 12, 2);
            $table->decimal('box_price', 12, 2)->nullable();
            $table->decimal('line_total', 12, 2);
            $table->timestamps();
        });

        Schema::create('lease_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lease_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 12, 2);
            $table->decimal('balance_after', 12, 2);
            $table->string('note', 255)->nullable();
            $table->foreignId('received_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('paid_at');
            $table->timestamps();
        });
        DB::statement('ALTER TABLE lease_payments ADD CONSTRAINT lease_payments_positive CHECK (amount > 0 AND balance_after >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('lease_payments');
        Schema::dropIfExists('lease_items');
        Schema::dropIfExists('leases');
    }
};
