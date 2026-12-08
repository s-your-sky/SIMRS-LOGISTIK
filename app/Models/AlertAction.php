<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'inventory_alert_id',
    'action',
    'user_id',
    'notes',
    'action_date',
])]
class AlertAction extends Model
{
    protected function casts(): array
    {
        return [
            'action_date' => 'datetime',
        ];
    }

    public function alert(): BelongsTo
    {
        return $this->belongsTo(InventoryAlert::class, 'inventory_alert_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
