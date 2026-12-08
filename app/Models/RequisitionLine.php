<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'requisition_id',
    'item_id',
    'unit_id',
    'requested_qty',
    'approved_qty',
    'allocated_qty',
    'fulfilled_qty',
    'received_qty',
    'notes',
])]
class RequisitionLine extends Model
{
    protected function casts(): array
    {
        return [
            'requested_qty' => 'float',
            'approved_qty' => 'float',
            'allocated_qty' => 'float',
            'fulfilled_qty' => 'float',
            'received_qty' => 'float',
        ];
    }

    public function requisition(): BelongsTo
    {
        return $this->belongsTo(Requisition::class);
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
        $target = $this->approved_qty ?? $this->requested_qty;

        return max(0.0, round($target - $this->fulfilled_qty, 2));
    }
}
