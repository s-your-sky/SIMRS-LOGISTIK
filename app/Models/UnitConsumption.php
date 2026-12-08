<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'consumption_no',
    'hospital_unit_id',
    'item_id',
    'batch_id',
    'quantity',
    'consumption_date',
    'activity_purpose',
    'recorded_by',
])]
class UnitConsumption extends Model
{
    protected function casts(): array
    {
        return [
            'quantity' => 'float',
            'consumption_date' => 'datetime',
        ];
    }

    public function hospitalUnit(): BelongsTo
    {
        return $this->belongsTo(HospitalUnit::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(ItemBatch::class, 'batch_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
