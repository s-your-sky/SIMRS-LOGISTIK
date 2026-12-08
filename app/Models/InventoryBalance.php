<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'item_id',
    'location_type',
    'location_id',
    'batch_id',
    'warehouse_location_id',
    'physical_qty',
    'reserved_qty',
    'in_transit_qty',
    'quarantine_qty',
    'damaged_qty',
    'last_movement_at',
])]
class InventoryBalance extends Model
{
    protected function casts(): array
    {
        return [
            'physical_qty' => 'float',
            'reserved_qty' => 'float',
            'in_transit_qty' => 'float',
            'quarantine_qty' => 'float',
            'damaged_qty' => 'float',
            'last_movement_at' => 'datetime',
        ];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(ItemBatch::class, 'batch_id');
    }

    public function warehouseLocation(): BelongsTo
    {
        return $this->belongsTo(WarehouseLocation::class);
    }

    /**
     * Stok tersedia = stok fisik - stok dialokasikan - stok karantina - stok tidak layak.
     */
    public function availableQty(): float
    {
        if ($this->batch !== null && $this->batch->isExpired()) {
            return 0.0;
        }

        $available = $this->physical_qty - $this->reserved_qty - $this->quarantine_qty - $this->damaged_qty;

        return max(0.0, round($available, 2));
    }
}
