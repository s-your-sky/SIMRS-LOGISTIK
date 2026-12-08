<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

#[Fillable([
    'po_no',
    'purchase_requisition_id',
    'supplier_id',
    'warehouse_id',
    'order_date',
    'expected_date',
    'status',
    'subtotal',
    'discount_amount',
    'tax_amount',
    'total_amount',
    'shipping_address',
    'payment_terms',
    'followup_notes',
    'created_by',
    'approved_by',
    'approved_at',
])]
class PurchaseOrder extends Model
{
    protected function casts(): array
    {
        return [
            'order_date' => 'date',
            'expected_date' => 'date',
            'subtotal' => 'float',
            'discount_amount' => 'float',
            'tax_amount' => 'float',
            'total_amount' => 'float',
            'approved_at' => 'datetime',
        ];
    }

    public function purchaseRequisition(): BelongsTo
    {
        return $this->belongsTo(PurchaseRequisition::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseOrderLine::class);
    }

    public function goodsReceipts(): HasMany
    {
        return $this->hasMany(GoodsReceipt::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function isDelayed(?Carbon $referenceDate = null): bool
    {
        if (in_array($this->status, ['fully_received', 'closed', 'cancelled', 'rejected'], true)) {
            return false;
        }

        $today = ($referenceDate ?? Carbon::today())->copy()->startOfDay();

        return $this->expected_date !== null && $this->expected_date->copy()->startOfDay()->lt($today);
    }
}
