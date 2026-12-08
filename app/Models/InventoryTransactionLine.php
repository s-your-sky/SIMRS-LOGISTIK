<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'inventory_transaction_id',
    'item_id',
    'batch_id',
    'location_type',
    'location_id',
    'counterpart_location_type',
    'counterpart_location_id',
    'qty_in',
    'qty_out',
    'balance_after',
    'unit_id',
    'unit_cost',
    'notes',
])]
class InventoryTransactionLine extends Model
{
    protected function casts(): array
    {
        return [
            'qty_in' => 'float',
            'qty_out' => 'float',
            'balance_after' => 'float',
            'unit_cost' => 'float',
        ];
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(InventoryTransaction::class, 'inventory_transaction_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(ItemBatch::class, 'batch_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(UnitOfMeasure::class, 'unit_id');
    }
}
