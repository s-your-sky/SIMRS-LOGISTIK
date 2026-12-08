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
        Schema::create('requisitions', function (Blueprint $table): void {
            $table->id();
            $table->string('requisition_no', 50)->unique();
            $table->foreignId('requesting_unit_id')->constrained('hospital_units');
            $table->foreignId('warehouse_id')->constrained('warehouses');
            $table->string('request_type', 30)->default('regular');
            $table->string('urgency', 20)->default('normal');
            $table->dateTime('request_date');
            $table->date('needed_date')->nullable();
            $table->string('status', 30)->default('draft');
            $table->text('reason')->nullable();
            $table->boolean('is_auto_generated')->default(false);
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('approved_at')->nullable();
            $table->text('approval_notes')->nullable();
            $table->timestamps();
        });

        Schema::create('requisition_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('requisition_id')->constrained('requisitions')->cascadeOnDelete();
            $table->foreignId('item_id')->constrained('items');
            $table->foreignId('unit_id')->constrained('units_of_measure');
            $table->decimal('requested_qty', 12, 2);
            $table->decimal('approved_qty', 12, 2)->nullable();
            $table->decimal('allocated_qty', 12, 2)->default(0);
            $table->decimal('fulfilled_qty', 12, 2)->default(0);
            $table->decimal('received_qty', 12, 2)->default(0);
            $table->string('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('approvals', function (Blueprint $table): void {
            $table->id();
            $table->string('reference_type', 60);
            $table->unsignedBigInteger('reference_id');
            $table->foreignId('approver_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('decision', 30);
            $table->text('notes')->nullable();
            $table->dateTime('approved_at');
            $table->timestamps();

            $table->index(['reference_type', 'reference_id']);
        });

        Schema::create('picking_orders', function (Blueprint $table): void {
            $table->id();
            $table->string('picking_no', 50)->unique();
            $table->foreignId('requisition_id')->constrained('requisitions')->cascadeOnDelete();
            $table->foreignId('warehouse_id')->constrained('warehouses');
            $table->string('status', 30)->default('waiting_picking');
            $table->foreignId('picked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('picked_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('picking_order_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('picking_order_id')->constrained('picking_orders')->cascadeOnDelete();
            $table->foreignId('requisition_line_id')->nullable()->constrained('requisition_lines')->nullOnDelete();
            $table->foreignId('item_id')->constrained('items');
            $table->foreignId('batch_id')->nullable()->constrained('item_batches')->nullOnDelete();
            $table->foreignId('suggested_batch_id')->nullable()->constrained('item_batches')->nullOnDelete();
            $table->string('fefo_override_reason')->nullable();
            $table->decimal('quantity', 12, 2);
            $table->timestamps();
        });

        Schema::create('deliveries', function (Blueprint $table): void {
            $table->id();
            $table->string('delivery_no', 50)->unique();
            $table->foreignId('requisition_id')->nullable()->constrained('requisitions')->nullOnDelete();
            $table->foreignId('picking_order_id')->nullable()->constrained('picking_orders')->nullOnDelete();
            $table->foreignId('warehouse_id')->constrained('warehouses');
            $table->foreignId('hospital_unit_id')->constrained('hospital_units');
            $table->string('status', 30)->default('ready_to_dispatch');
            $table->foreignId('dispatched_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('dispatched_at')->nullable();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('received_at')->nullable();
            $table->text('notes')->nullable();
            $table->text('exception_notes')->nullable();
            $table->timestamps();
        });

        Schema::create('delivery_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('delivery_id')->constrained('deliveries')->cascadeOnDelete();
            $table->foreignId('requisition_line_id')->nullable()->constrained('requisition_lines')->nullOnDelete();
            $table->foreignId('item_id')->constrained('items');
            $table->foreignId('batch_id')->nullable()->constrained('item_batches')->nullOnDelete();
            $table->decimal('quantity_sent', 12, 2);
            $table->decimal('quantity_received', 12, 2)->default(0);
            $table->decimal('discrepancy_qty', 12, 2)->default(0);
            $table->string('discrepancy_notes')->nullable();
            $table->timestamps();
        });

        Schema::create('warehouse_transfers', function (Blueprint $table): void {
            $table->id();
            $table->string('transfer_no', 50)->unique();
            $table->foreignId('source_warehouse_id')->constrained('warehouses');
            $table->foreignId('destination_warehouse_id')->constrained('warehouses');
            $table->string('status', 30)->default('draft');
            $table->text('reason')->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('sent_at')->nullable();
            $table->dateTime('received_at')->nullable();
            $table->timestamps();
        });

        Schema::create('warehouse_transfer_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('warehouse_transfer_id')->constrained('warehouse_transfers')->cascadeOnDelete();
            $table->foreignId('item_id')->constrained('items');
            $table->foreignId('batch_id')->nullable()->constrained('item_batches')->nullOnDelete();
            $table->decimal('quantity', 12, 2);
            $table->decimal('received_qty', 12, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('unit_consumptions', function (Blueprint $table): void {
            $table->id();
            $table->string('consumption_no', 50)->unique();
            $table->foreignId('hospital_unit_id')->constrained('hospital_units');
            $table->foreignId('item_id')->constrained('items');
            $table->foreignId('batch_id')->nullable()->constrained('item_batches')->nullOnDelete();
            $table->decimal('quantity', 12, 2);
            $table->dateTime('consumption_date');
            $table->string('activity_purpose')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('returns', function (Blueprint $table): void {
            $table->id();
            $table->string('return_no', 50)->unique();
            $table->string('return_type', 30);
            $table->foreignId('hospital_unit_id')->nullable()->constrained('hospital_units')->nullOnDelete();
            $table->foreignId('warehouse_id')->constrained('warehouses');
            $table->foreignId('supplier_id')->nullable()->constrained('suppliers')->nullOnDelete();
            $table->foreignId('goods_receipt_id')->nullable()->constrained('goods_receipts')->nullOnDelete();
            $table->text('reason');
            $table->string('status', 30)->default('submitted');
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('inspected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('inspected_at')->nullable();
            $table->text('inspection_notes')->nullable();
            $table->timestamps();
        });

        Schema::create('return_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('return_id')->constrained('returns')->cascadeOnDelete();
            $table->foreignId('item_id')->constrained('items');
            $table->foreignId('batch_id')->nullable()->constrained('item_batches')->nullOnDelete();
            $table->decimal('quantity', 12, 2);
            $table->string('item_condition', 30)->default('good');
            $table->string('disposition', 30)->default('pending');
            $table->string('notes')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('return_lines');
        Schema::dropIfExists('returns');
        Schema::dropIfExists('unit_consumptions');
        Schema::dropIfExists('warehouse_transfer_lines');
        Schema::dropIfExists('warehouse_transfers');
        Schema::dropIfExists('delivery_lines');
        Schema::dropIfExists('deliveries');
        Schema::dropIfExists('picking_order_lines');
        Schema::dropIfExists('picking_orders');
        Schema::dropIfExists('approvals');
        Schema::dropIfExists('requisition_lines');
        Schema::dropIfExists('requisitions');
    }
};
