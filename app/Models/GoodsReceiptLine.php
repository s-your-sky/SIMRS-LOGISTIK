<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'goods_receipt_id',
    'purchase_order_line_id',
    'item_id',
    'batch_id',
    'batch_number',
    'manufacture_date',
    'expiry_date',
    'serial_number',
    'warehouse_location_id',
    'ordered_qty',
    'received_qty',
    'accepted_qty',
    'rejected_qty',
    'quarantine_qty',
    'unit_price',
    'item_condition',
    'notes',
])]
class GoodsReceiptLine extends Model
{
    protected function casts(): array
    {
        return [
            'manufacture_date' => 'date',
            'expiry_date' => 'date',
            'ordered_qty' => 'float',
            'received_qty' => 'float',
            'accepted_qty' => 'float',
            'rejected_qty' => 'float',
            'quarantine_qty' => 'float',
            'unit_price' => 'float',
        ];
    }

    public function goodsReceipt(): BelongsTo
    {
        return $this->belongsTo(GoodsReceipt::class);
    }

    public function purchaseOrderLine(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrderLine::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(ItemBatch::class, 'batch_id');
    }

    public function warehouseLocation(): BelongsTo
    {
        return $this->belongsTo(WarehouseLocation::class);
    }
}
