<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'warehouse_id',
    'location_code',
    'area_name',
    'rack_code',
    'bin_code',
    'is_quarantine_zone',
    'description',
    'is_active',
])]
class WarehouseLocation extends Model
{
    protected function casts(): array
    {
        return [
            'is_quarantine_zone' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }
}
