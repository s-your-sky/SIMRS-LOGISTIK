<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'requisition_no',
    'requesting_unit_id',
    'warehouse_id',
    'request_type',
    'urgency',
    'request_date',
    'needed_date',
    'status',
    'reason',
    'is_auto_generated',
    'requested_by',
    'approved_by',
    'approved_at',
    'approval_notes',
])]
class Requisition extends Model
{
    protected function casts(): array
    {
        return [
            'request_date' => 'datetime',
            'needed_date' => 'date',
            'is_auto_generated' => 'boolean',
            'approved_at' => 'datetime',
        ];
    }

    public function requestingUnit(): BelongsTo
    {
        return $this->belongsTo(HospitalUnit::class, 'requesting_unit_id');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(RequisitionLine::class);
    }

    public function pickingOrders(): HasMany
    {
        return $this->hasMany(PickingOrder::class);
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(Delivery::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
