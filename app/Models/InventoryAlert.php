<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'dedup_key',
    'alert_type',
    'priority',
    'title',
    'message',
    'recommendation',
    'context_data',
    'item_id',
    'location_type',
    'location_id',
    'batch_id',
    'reference_type',
    'reference_id',
    'status',
    'assigned_role',
    'triggered_at',
    'resolved_at',
    'resolved_by',
    'resolution_notes',
])]
class InventoryAlert extends Model
{
    protected function casts(): array
    {
        return [
            'context_data' => 'array',
            'triggered_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(ItemBatch::class, 'batch_id');
    }

    public function actions(): HasMany
    {
        return $this->hasMany(AlertAction::class);
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }
}
