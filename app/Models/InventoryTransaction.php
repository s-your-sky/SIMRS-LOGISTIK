<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'transaction_no',
    'transaction_type',
    'reference_type',
    'reference_id',
    'reversal_of_id',
    'is_reversed',
    'transaction_date',
    'notes',
    'created_by',
    'approved_by',
])]
class InventoryTransaction extends Model
{
    protected function casts(): array
    {
        return [
            'is_reversed' => 'boolean',
            'transaction_date' => 'datetime',
        ];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(InventoryTransactionLine::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function reversalOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversal_of_id');
    }
}
