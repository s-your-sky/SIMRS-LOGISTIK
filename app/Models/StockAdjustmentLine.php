<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'stock_adjustment_id',
    'item_id',
    'batch_id',
    'qty_before',
    'qty_change',
    'qty_after',
    'notes',
])]
class StockAdjustmentLine extends Model
{
    protected function casts(): array
    {
        return [
            'qty_before' => 'float',
            'qty_change' => 'float',
            'qty_after' => 'float',
        ];
    }

    public function adjustment(): BelongsTo
    {
        return $this->belongsTo(StockAdjustment::class, 'stock_adjustment_id');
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
