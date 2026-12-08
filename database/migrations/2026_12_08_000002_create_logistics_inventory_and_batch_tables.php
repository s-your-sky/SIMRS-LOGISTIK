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
        Schema::create('item_batches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('item_id')->constrained('items')->cascadeOnDelete();
            $table->string('batch_number', 60);
            $table->foreignId('supplier_id')->nullable()->constrained('suppliers')->nullOnDelete();
            $table->unsignedBigInteger('goods_receipt_id')->nullable()->index();
            $table->date('manufacture_date')->nullable();
            $table->date('expiry_date')->nullable()->index();
            $table->decimal('received_qty', 12, 2)->default(0);
            $table->decimal('unit_cost', 15, 2)->default(0);
            $table->string('status', 30)->default('active');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['item_id', 'batch_number']);
        });

        Schema::create('inventory_balances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('item_id')->constrained('items')->cascadeOnDelete();
            $table->string('location_type', 20);
            $table->unsignedBigInteger('location_id');
            $table->foreignId('batch_id')->nullable()->constrained('item_batches')->nullOnDelete();
            $table->foreignId('warehouse_location_id')->nullable()->constrained('warehouse_locations')->nullOnDelete();
            $table->decimal('physical_qty', 12, 2)->default(0);
            $table->decimal('reserved_qty', 12, 2)->default(0);
            $table->decimal('in_transit_qty', 12, 2)->default(0);
            $table->decimal('quarantine_qty', 12, 2)->default(0);
            $table->decimal('damaged_qty', 12, 2)->default(0);
            $table->timestamp('last_movement_at')->nullable();
            $table->timestamps();

            $table->index(['location_type', 'location_id', 'item_id'], 'inv_bal_loc_item_idx');
            $table->unique(['item_id', 'location_type', 'location_id', 'batch_id'], 'inv_bal_unique');
        });

        Schema::create('inventory_transactions', function (Blueprint $table): void {
            $table->id();
            $table->string('transaction_no', 50)->unique();
            $table->string('transaction_type', 40);
            $table->string('reference_type', 60)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->foreignId('reversal_of_id')->nullable()->constrained('inventory_transactions')->nullOnDelete();
            $table->boolean('is_reversed')->default(false);
            $table->dateTime('transaction_date');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['reference_type', 'reference_id']);
            $table->index('transaction_date');
        });

        Schema::create('inventory_transaction_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('inventory_transaction_id')->constrained('inventory_transactions')->cascadeOnDelete();
            $table->foreignId('item_id')->constrained('items');
            $table->foreignId('batch_id')->nullable()->constrained('item_batches')->nullOnDelete();
            $table->string('location_type', 20);
            $table->unsignedBigInteger('location_id');
            $table->string('counterpart_location_type', 20)->nullable();
            $table->unsignedBigInteger('counterpart_location_id')->nullable();
            $table->decimal('qty_in', 12, 2)->default(0);
            $table->decimal('qty_out', 12, 2)->default(0);
            $table->decimal('balance_after', 12, 2)->default(0);
            $table->foreignId('unit_id')->constrained('units_of_measure');
            $table->decimal('unit_cost', 15, 2)->default(0);
            $table->string('notes')->nullable();
            $table->timestamps();

            $table->index(['location_type', 'location_id', 'item_id'], 'inv_tx_line_loc_item_idx');
        });

        Schema::create('stock_opnames', function (Blueprint $table): void {
            $table->id();
            $table->string('opname_no', 50)->unique();
            $table->foreignId('warehouse_id')->constrained('warehouses');
            $table->date('opname_date');
            $table->string('status', 30)->default('draft');
            $table->foreignId('counted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('verified_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('stock_opname_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('stock_opname_id')->constrained('stock_opnames')->cascadeOnDelete();
            $table->foreignId('item_id')->constrained('items');
            $table->foreignId('batch_id')->nullable()->constrained('item_batches')->nullOnDelete();
            $table->decimal('system_qty', 12, 2)->default(0);
            $table->decimal('physical_qty', 12, 2)->default(0);
            $table->decimal('difference_qty', 12, 2)->default(0);
            $table->string('reason')->nullable();
            $table->timestamps();
        });

        Schema::create('stock_adjustments', function (Blueprint $table): void {
            $table->id();
            $table->string('adjustment_no', 50)->unique();
            $table->string('location_type', 20)->default('warehouse');
            $table->unsignedBigInteger('location_id');
            $table->foreignId('stock_opname_id')->nullable()->constrained('stock_opnames')->nullOnDelete();
            $table->string('adjustment_type', 40)->default('correction');
            $table->text('reason');
            $table->string('approval_status', 30)->default('pending');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('approved_at')->nullable();
            $table->text('approval_notes')->nullable();
            $table->timestamps();
        });

        Schema::create('stock_adjustment_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('stock_adjustment_id')->constrained('stock_adjustments')->cascadeOnDelete();
            $table->foreignId('item_id')->constrained('items');
            $table->foreignId('batch_id')->nullable()->constrained('item_batches')->nullOnDelete();
            $table->decimal('qty_before', 12, 2)->default(0);
            $table->decimal('qty_change', 12, 2)->default(0);
            $table->decimal('qty_after', 12, 2)->default(0);
            $table->string('notes')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('stock_adjustment_lines');
        Schema::dropIfExists('stock_adjustments');
        Schema::dropIfExists('stock_opname_lines');
        Schema::dropIfExists('stock_opnames');
        Schema::dropIfExists('inventory_transaction_lines');
        Schema::dropIfExists('inventory_transactions');
        Schema::dropIfExists('inventory_balances');
        Schema::dropIfExists('item_batches');
    }
};
