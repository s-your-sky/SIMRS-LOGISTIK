<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['item_id', 'supplier_id', 'lead_time_days', 'last_unit_price', 'is_preferred'])]
class ItemSupplier extends Model
{
    protected function casts(): array
    {
        return [
            'lead_time_days' => 'integer',
            'last_unit_price' => 'float',
            'is_preferred' => 'boolean',
        ];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }
}
