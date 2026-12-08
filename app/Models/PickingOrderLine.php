<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'picking_order_id',
    'requisition_line_id',
    'item_id',
    'batch_id',
    'suggested_batch_id',
    'fefo_override_reason',
    'quantity',
])]
class PickingOrderLine extends Model
{
    protected function casts(): array
    {
        return [
            'quantity' => 'float',
        ];
    }

    public function pickingOrder(): BelongsTo
    {
        return $this->belongsTo(PickingOrder::class);
    }

    public function requisitionLine(): BelongsTo
    {
        return $this->belongsTo(RequisitionLine::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(ItemBatch::class, 'batch_id');
    }

    public function suggestedBatch(): BelongsTo
    {
        return $this->belongsTo(ItemBatch::class, 'suggested_batch_id');
    }
}
