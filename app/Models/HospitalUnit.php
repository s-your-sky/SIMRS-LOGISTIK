<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'unit_code',
    'unit_name',
    'unit_type',
    'pic_name',
    'track_consumption',
    'auto_replenish_enabled',
    'is_active',
])]
class HospitalUnit extends Model
{
    use SoftDeletes;

    protected function casts(): array
    {
        return [
            'track_consumption' => 'boolean',
            'auto_replenish_enabled' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function balances(): HasMany
    {
        return $this->hasMany(InventoryBalance::class, 'location_id')
            ->where('location_type', 'unit');
    }

    public function parameters(): HasMany
    {
        return $this->hasMany(InventoryParameter::class, 'location_id')
            ->where('location_type', 'unit');
    }

    public function requisitions(): HasMany
    {
        return $this->hasMany(Requisition::class, 'requesting_unit_id');
    }
}
