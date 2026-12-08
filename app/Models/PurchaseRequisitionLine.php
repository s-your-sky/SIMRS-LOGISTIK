<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'purchase_requisition_id',
    'item_id',
    'unit_id',
    'current_available_qty',
    'recommended_qty',
    'requested_qty',
    'approved_qty',
    'estimated_unit_price',
    'notes',
])]
class PurchaseRequisitionLine extends Model
{
    protected function casts(): array
    {
        return [
            'current_available_qty' => 'float',
            'recommended_qty' => 'float',
            'requested_qty' => 'float',
            'approved_qty' => 'float',
            'estimated_unit_price' => 'float',
        ];
    }

    public function purchaseRequisition(): BelongsTo
    {
        return $this->belongsTo(PurchaseRequisition::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(UnitOfMeasure::class, 'unit_id');
    }
}
