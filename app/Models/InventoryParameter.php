<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'item_id',
    'location_type',
    'location_id',
    'min_stock',
    'max_stock',
    'safety_stock',
    'lead_time_days',
    'daily_usage_rate',
    'usage_calc_days',
    'usage_source',
    'reorder_point',
    'target_stock',
])]
class InventoryParameter extends Model
{
    protected function casts(): array
    {
        return [
            'min_stock' => 'float',
            'max_stock' => 'float',
            'safety_stock' => 'float',
            'lead_time_days' => 'integer',
            'daily_usage_rate' => 'float',
            'usage_calc_days' => 'integer',
            'reorder_point' => 'float',
            'target_stock' => 'float',
        ];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    /**
     * Compute Reorder Point = (Daily Usage Rate * Lead Time) + Safety Stock.
     */
    public function calculateReorderPoint(): float
    {
        return round(($this->daily_usage_rate * $this->lead_time_days) + $this->safety_stock, 2);
    }
}
