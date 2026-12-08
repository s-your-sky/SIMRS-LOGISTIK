<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

#[Fillable([
    'item_id',
    'batch_number',
    'supplier_id',
    'goods_receipt_id',
    'manufacture_date',
    'expiry_date',
    'received_qty',
    'unit_cost',
    'status',
    'notes',
])]
class ItemBatch extends Model
{
    protected function casts(): array
    {
        return [
            'manufacture_date' => 'date',
            'expiry_date' => 'date',
            'received_qty' => 'float',
            'unit_cost' => 'float',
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

    public function goodsReceipt(): BelongsTo
    {
        return $this->belongsTo(GoodsReceipt::class);
    }

    public function balances(): HasMany
    {
        return $this->hasMany(InventoryBalance::class, 'batch_id');
    }

    public function daysUntilExpiry(?Carbon $referenceDate = null): ?int
    {
        if ($this->expiry_date === null) {
            return null;
        }

        $today = ($referenceDate ?? Carbon::today())->copy()->startOfDay();

        return (int) $today->diffInDays($this->expiry_date->copy()->startOfDay(), false);
    }

    public function isExpired(?Carbon $referenceDate = null): bool
    {
        if ($this->status === 'expired') {
            return true;
        }

        $days = $this->daysUntilExpiry($referenceDate);

        return $days !== null && $days < 0;
    }

    public function expiryStatus(?Carbon $referenceDate = null): string
    {
        $days = $this->daysUntilExpiry($referenceDate);
        if ($days === null) {
            return 'no_expiry';
        }

        if ($days < 0) {
            return 'expired';
        }

        if ($days <= 29) {
            return 'imminent';
        }

        if ($days <= 59) {
            return 'near_expiry';
        }

        if ($days <= 90) {
            return 'attention';
        }

        return 'normal';
    }
}
