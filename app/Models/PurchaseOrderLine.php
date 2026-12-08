<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'purchase_order_id',
    'item_id',
    'unit_id',
    'ordered_qty',
    'received_qty',
    'unit_price',
    'line_total',
])]
class PurchaseOrderLine extends Model
{
    protected function casts(): array
    {
        return [
            'ordered_qty' => 'float',
            'received_qty' => 'float',
            'unit_price' => 'float',
            'line_total' => 'float',
        ];
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(UnitOfMeasure::class, 'unit_id');
    }

    public function remainingQty(): float
    {
        return max(0.0, round($this->ordered_qty - $this->received_qty, 2));
    }
}
