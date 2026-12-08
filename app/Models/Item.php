<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'item_code',
    'name',
    'category_id',
    'subcategory',
    'specification',
    'base_unit_id',
    'purchase_unit_id',
    'conversion_factor',
    'barcode',
    'has_batch',
    'has_expiry',
    'has_serial',
    'storage_requirement',
    'standard_cost',
    'default_warehouse_id',
    'preferred_supplier_id',
    'is_critical',
    'status',
    'description',
])]
class Item extends Model
{
    use SoftDeletes;

    protected function casts(): array
    {
        return [
            'conversion_factor' => 'float',
            'has_batch' => 'boolean',
            'has_expiry' => 'boolean',
            'has_serial' => 'boolean',
            'standard_cost' => 'float',
            'is_critical' => 'boolean',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ItemCategory::class, 'category_id');
    }

    public function baseUnit(): BelongsTo
    {
        return $this->belongsTo(UnitOfMeasure::class, 'base_unit_id');
    }

    public function purchaseUnit(): BelongsTo
    {
        return $this->belongsTo(UnitOfMeasure::class, 'purchase_unit_id');
    }

    public function defaultWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'default_warehouse_id');
    }

    public function preferredSupplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'preferred_supplier_id');
    }

    public function unitConversions(): HasMany
    {
        return $this->hasMany(ItemUnitConversion::class);
    }

    public function itemSuppliers(): HasMany
    {
        return $this->hasMany(ItemSupplier::class);
    }

    public function parameters(): HasMany
    {
        return $this->hasMany(InventoryParameter::class);
    }

    public function batches(): HasMany
    {
        return $this->hasMany(ItemBatch::class);
    }

    public function balances(): HasMany
    {
        return $this->hasMany(InventoryBalance::class);
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }
}
