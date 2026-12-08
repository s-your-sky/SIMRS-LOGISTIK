<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'delivery_id',
    'requisition_line_id',
    'item_id',
    'batch_id',
    'quantity_sent',
    'quantity_received',
    'discrepancy_qty',
    'discrepancy_notes',
])]
class DeliveryLine extends Model
{
    protected function casts(): array
    {
        return [
            'quantity_sent' => 'float',
            'quantity_received' => 'float',
            'discrepancy_qty' => 'float',
        ];
    }

    public function delivery(): BelongsTo
    {
        return $this->belongsTo(Delivery::class);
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
}
