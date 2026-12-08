<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'pr_no',
    'warehouse_id',
    'request_date',
    'priority',
    'status',
    'reason',
    'total_estimated_amount',
    'is_auto_recommended',
    'requested_by',
    'approved_by',
    'approved_at',
    'approval_notes',
])]
class PurchaseRequisition extends Model
{
    protected function casts(): array
    {
        return [
            'request_date' => 'date',
            'total_estimated_amount' => 'float',
            'is_auto_recommended' => 'boolean',
            'approved_at' => 'datetime',
        ];
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseRequisitionLine::class);
    }

    public function purchaseOrders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class);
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
