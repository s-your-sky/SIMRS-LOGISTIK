<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'stock_opname_id',
    'item_id',
    'batch_id',
    'system_qty',
    'physical_qty',
    'difference_qty',
    'reason',
])]
class StockOpnameLine extends Model
{
    protected function casts(): array
    {
        return [
            'system_qty' => 'float',
            'physical_qty' => 'float',
            'difference_qty' => 'float',
        ];
    }

    public function stockOpname(): BelongsTo
    {
        return $this->belongsTo(StockOpname::class);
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
