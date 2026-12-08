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
        Schema::create('item_categories', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name');
            $table->foreignId('parent_id')->nullable()->constrained('item_categories')->nullOnDelete();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('units_of_measure', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name');
            $table->string('description')->nullable();
            $table->timestamps();
        });

        Schema::create('warehouses', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name');
            $table->string('warehouse_type', 40)->default('main');
            $table->string('pic_name')->nullable();
            $table->string('location')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('warehouse_locations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('warehouse_id')->constrained('warehouses')->cascadeOnDelete();
            $table->string('location_code', 50);
            $table->string('area_name')->nullable();
            $table->string('rack_code', 30)->nullable();
            $table->string('bin_code', 30)->nullable();
            $table->boolean('is_quarantine_zone')->default(false);
            $table->string('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['warehouse_id', 'location_code']);
        });

        Schema::create('hospital_units', function (Blueprint $table): void {
            $table->id();
            $table->string('unit_code', 30)->unique();
            $table->string('unit_name');
            $table->string('unit_type', 40)->default('pelayanan');
            $table->string('pic_name')->nullable();
            $table->boolean('track_consumption')->default(true);
            $table->boolean('auto_replenish_enabled')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('suppliers', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name');
            $table->text('address')->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('email')->nullable();
            $table->string('contact_person')->nullable();
            $table->string('license_number')->nullable();
            $table->string('supplied_categories')->nullable();
            $table->unsignedInteger('lead_time_days')->default(3);
            $table->text('rating_notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('items', function (Blueprint $table): void {
            $table->id();
            $table->string('item_code', 40)->unique();
            $table->string('name');
            $table->foreignId('category_id')->constrained('item_categories');
            $table->string('subcategory')->nullable();
            $table->text('specification')->nullable();
            $table->foreignId('base_unit_id')->constrained('units_of_measure');
            $table->foreignId('purchase_unit_id')->nullable()->constrained('units_of_measure')->nullOnDelete();
            $table->decimal('conversion_factor', 12, 4)->default(1);
            $table->string('barcode', 80)->nullable()->unique();
            $table->boolean('has_batch')->default(false);
            $table->boolean('has_expiry')->default(false);
            $table->boolean('has_serial')->default(false);
            $table->string('storage_requirement')->nullable();
            $table->decimal('standard_cost', 15, 2)->default(0);
            $table->foreignId('default_warehouse_id')->nullable()->constrained('warehouses')->nullOnDelete();
            $table->foreignId('preferred_supplier_id')->nullable()->constrained('suppliers')->nullOnDelete();
            $table->boolean('is_critical')->default(false);
            $table->string('status', 20)->default('active');
            $table->text('description')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('item_unit_conversions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('item_id')->constrained('items')->cascadeOnDelete();
            $table->foreignId('from_unit_id')->constrained('units_of_measure');
            $table->foreignId('to_unit_id')->constrained('units_of_measure');
            $table->decimal('conversion_factor', 12, 4);
            $table->timestamps();

            $table->unique(['item_id', 'from_unit_id', 'to_unit_id'], 'item_unit_conv_unique');
        });

        Schema::create('item_suppliers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('item_id')->constrained('items')->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained('suppliers')->cascadeOnDelete();
            $table->unsignedInteger('lead_time_days')->default(3);
            $table->decimal('last_unit_price', 15, 2)->default(0);
            $table->boolean('is_preferred')->default(false);
            $table->timestamps();

            $table->unique(['item_id', 'supplier_id']);
        });

        Schema::create('inventory_parameters', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('item_id')->constrained('items')->cascadeOnDelete();
            $table->string('location_type', 20);
            $table->unsignedBigInteger('location_id');
            $table->decimal('min_stock', 12, 2)->default(0);
            $table->decimal('max_stock', 12, 2)->default(0);
            $table->decimal('safety_stock', 12, 2)->default(0);
            $table->unsignedInteger('lead_time_days')->default(3);
            $table->decimal('daily_usage_rate', 12, 2)->default(0);
            $table->unsignedInteger('usage_calc_days')->default(30);
            $table->string('usage_source', 30)->default('manual');
            $table->decimal('reorder_point', 12, 2)->default(0);
            $table->decimal('target_stock', 12, 2)->default(0);
            $table->timestamps();

            $table->unique(['item_id', 'location_type', 'location_id'], 'inv_param_item_loc_unique');
            $table->index(['location_type', 'location_id']);
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->string('role', 40)->default('petugas_gudang')->after('email');
            $table->foreignId('warehouse_id')->nullable()->after('role')->constrained('warehouses')->nullOnDelete();
            $table->foreignId('hospital_unit_id')->nullable()->after('warehouse_id')->constrained('hospital_units')->nullOnDelete();
            $table->boolean('can_access_all_locations')->default(false)->after('hospital_unit_id');
            $table->boolean('is_active')->default(true)->after('can_access_all_locations');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('hospital_unit_id');
            $table->dropConstrainedForeignId('warehouse_id');
            $table->dropColumn(['role', 'can_access_all_locations', 'is_active']);
        });

        Schema::dropIfExists('inventory_parameters');
        Schema::dropIfExists('item_suppliers');
        Schema::dropIfExists('item_unit_conversions');
        Schema::dropIfExists('items');
        Schema::dropIfExists('suppliers');
        Schema::dropIfExists('hospital_units');
        Schema::dropIfExists('warehouse_locations');
        Schema::dropIfExists('warehouses');
        Schema::dropIfExists('units_of_measure');
        Schema::dropIfExists('item_categories');
    }
};
