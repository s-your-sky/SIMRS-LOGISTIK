<?php

namespace App\Services;

use App\Models\Delivery;
use App\Models\GoodsReceipt;
use App\Models\HospitalUnit;
use App\Models\InventoryBalance;
use App\Models\InventoryTransaction;
use App\Models\InventoryTransactionLine;
use App\Models\Item;
use App\Models\ItemBatch;
use App\Models\ItemUnitConversion;
use App\Models\Requisition;
use App\Models\ReturnOrder;
use App\Models\StockAdjustment;
use App\Models\UnitConsumption;
use App\Models\User;
use App\Models\WarehouseTransfer;
use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class StockLedgerService
{
    public function __construct(public AuditService $auditService) {}

    /**
     * Resolve transaction quantity into the item's base unit of measure.
     */
    public function resolveBaseQuantity(Item $item, ?int $unitId, float $quantity): float
    {
        if ($unitId === null || $unitId === (int) $item->base_unit_id) {
            return round($quantity, 2);
        }

        if ($item->purchase_unit_id !== null && $unitId === (int) $item->purchase_unit_id && $item->conversion_factor > 0) {
            return round($quantity * $item->conversion_factor, 2);
        }

        $conversion = ItemUnitConversion::query()
            ->where('item_id', $item->id)
            ->where('from_unit_id', $unitId)
            ->where('to_unit_id', $item->base_unit_id)
            ->first();

        if ($conversion !== null && $conversion->conversion_factor > 0) {
            return round($quantity * $conversion->conversion_factor, 2);
        }

        throw new DomainException("Satuan transaksi tidak memiliki konversi valid ke satuan dasar barang {$item->name}.");
    }

    /**
     * Get or create a locked inventory balance record for atomic updates.
     */
    public function getOrCreateBalance(
        int $itemId,
        string $locationType,
        int $locationId,
        ?int $batchId = null,
        ?int $warehouseLocationId = null,
    ): InventoryBalance {
        $query = InventoryBalance::query()
            ->where('item_id', $itemId)
            ->where('location_type', $locationType)
            ->where('location_id', $locationId);

        if ($batchId === null) {
            $query->whereNull('batch_id');
        } else {
            $query->where('batch_id', $batchId);
        }

        $balance = $query->lockForUpdate()->first();

        if ($balance === null) {
            $balance = InventoryBalance::query()->create([
                'item_id' => $itemId,
                'location_type' => $locationType,
                'location_id' => $locationId,
                'batch_id' => $batchId,
                'warehouse_location_id' => $warehouseLocationId,
                'physical_qty' => 0,
                'reserved_qty' => 0,
                'in_transit_qty' => 0,
                'quarantine_qty' => 0,
                'damaged_qty' => 0,
            ]);
        } elseif ($warehouseLocationId !== null && $balance->warehouse_location_id === null) {
            $balance->update(['warehouse_location_id' => $warehouseLocationId]);
        }

        return $balance->fresh(['batch', 'item']);
    }

    /**
     * Summarize stock buckets for an item at a given warehouse or hospital unit.
     *
     * @return array{physical_qty: float, reserved_qty: float, in_transit_qty: float, quarantine_qty: float, damaged_qty: float, expired_qty: float, available_qty: float}
     */
    public function getLocationStockSummary(int $itemId, string $locationType, int $locationId): array
    {
        $balances = InventoryBalance::query()
            ->with('batch')
            ->where('item_id', $itemId)
            ->where('location_type', $locationType)
            ->where('location_id', $locationId)
            ->get();

        $physical = 0.0;
        $reserved = 0.0;
        $inTransit = 0.0;
        $quarantine = 0.0;
        $damaged = 0.0;
        $expired = 0.0;
        $available = 0.0;

        foreach ($balances as $balance) {
            $physical += $balance->physical_qty;
            $reserved += $balance->reserved_qty;
            $inTransit += $balance->in_transit_qty;
            $quarantine += $balance->quarantine_qty;
            $damaged += $balance->damaged_qty;

            if ($balance->batch !== null && $balance->batch->isExpired()) {
                $expired += max(0.0, $balance->physical_qty - $balance->quarantine_qty);
            } else {
                $available += $balance->availableQty();
            }
        }

        return [
            'physical_qty' => round($physical, 2),
            'reserved_qty' => round($reserved, 2),
            'in_transit_qty' => round($inTransit, 2),
            'quarantine_qty' => round($quarantine, 2),
            'damaged_qty' => round($damaged, 2),
            'expired_qty' => round($expired, 2),
            'available_qty' => round($available, 2),
        ];
    }

    /**
     * Suggest batches ordered by FEFO (First Expired, First Out) excluding expired or quarantined stock.
     *
     * @return array<int, array{balance_id: int, batch_id: int|null, batch_number: string|null, expiry_date: string|null, days_left: int|null, available_qty: float, suggested_qty: float}>
     */
    public function suggestFefoBatches(int $itemId, int $warehouseId, float $neededQty, float $includeReservedQty = 0.0): array
    {
        $balances = InventoryBalance::query()
            ->with('batch')
            ->where('item_id', $itemId)
            ->where('location_type', 'warehouse')
            ->where('location_id', $warehouseId)
            ->get()
            ->filter(function (InventoryBalance $balance) use ($includeReservedQty): bool {
                if ($balance->batch !== null) {
                    if ($balance->batch->isExpired() || in_array($balance->batch->status, ['expired', 'quarantine'], true)) {
                        return false;
                    }
                }

                $effectiveAvailable = $balance->availableQty() + min($balance->reserved_qty, $includeReservedQty);

                return $effectiveAvailable > 0;
            })
            ->sort(function (InventoryBalance $a, InventoryBalance $b): int {
                $expA = $a->batch?->expiry_date?->timestamp ?? PHP_INT_MAX;
                $expB = $b->batch?->expiry_date?->timestamp ?? PHP_INT_MAX;

                if ($expA === $expB) {
                    return $a->id <=> $b->id;
                }

                return $expA <=> $expB;
            })
            ->values();

        $remaining = $neededQty;
        $remainingReservedCredit = $includeReservedQty;
        $suggestions = [];

        foreach ($balances as $balance) {
            if ($remaining <= 0) {
                break;
            }

            $reservedCredit = min($balance->reserved_qty, $remainingReservedCredit);
            $usable = round($balance->availableQty() + $reservedCredit, 2);
            if ($usable <= 0) {
                continue;
            }

            $take = min($usable, $remaining);
            $suggestions[] = [
                'balance_id' => $balance->id,
                'batch_id' => $balance->batch_id,
                'batch_number' => $balance->batch?->batch_number,
                'expiry_date' => $balance->batch?->expiry_date?->format('Y-m-d'),
                'days_left' => $balance->batch?->daysUntilExpiry(),
                'available_qty' => $usable,
                'suggested_qty' => round($take, 2),
            ];

            $remaining = round($remaining - $take, 2);
            $remainingReservedCredit = max(0.0, round($remainingReservedCredit - $reservedCredit, 2));
        }

        return $suggestions;
    }

    /**
     * Verify a Goods Receipt atomically: validate items/batches/expiry, update balances, update PO, and write Kartu Stok.
     */
    public function verifyGoodsReceipt(GoodsReceipt $receipt, User $verifier): InventoryTransaction
    {
        return DB::transaction(function () use ($receipt, $verifier): InventoryTransaction {
            $receipt->load(['lines.item', 'lines.purchaseOrderLine', 'purchaseOrder.lines']);

            if ($receipt->status === 'verified') {
                throw new DomainException("Penerimaan {$receipt->receipt_no} sudah diverifikasi sebelumnya.");
            }

            $txHeader = InventoryTransaction::query()->create([
                'transaction_no' => $this->auditService->generateDocumentNumber('TRX', 'inventory_transactions', 'transaction_no'),
                'transaction_type' => 'goods_receipt',
                'reference_type' => GoodsReceipt::class,
                'reference_id' => $receipt->id,
                'transaction_date' => Carbon::now(),
                'notes' => "Verifikasi penerimaan barang {$receipt->receipt_no}",
                'created_by' => $verifier->id,
                'approved_by' => $verifier->id,
            ]);

            $receiptDateDay = Carbon::parse($receipt->receipt_date)->startOfDay();

            foreach ($receipt->lines as $line) {
                $item = $line->item;
                if (! $item->isActive()) {
                    throw new DomainException("Barang {$item->name} tidak aktif dan tidak dapat ditransaksikan.");
                }

                if ($item->has_batch && blank($line->batch_number)) {
                    throw new DomainException("Barang {$item->name} wajib mencantumkan nomor batch/lot saat penerimaan.");
                }

                if ($item->has_expiry && $line->expiry_date === null) {
                    throw new DomainException("Barang {$item->name} wajib mencantumkan tanggal kedaluwarsa saat penerimaan.");
                }

                if ($line->expiry_date !== null && $line->expiry_date->copy()->startOfDay()->lt($receiptDateDay)) {
                    throw new DomainException("Tanggal kedaluwarsa batch {$line->batch_number} ({$item->name}) tidak boleh lebih awal dari tanggal penerimaan.");
                }

                if ($line->purchaseOrderLine !== null) {
                    $poRemaining = $line->purchaseOrderLine->remainingQty();
                    if ($line->received_qty > $poRemaining && ! $verifier->roleEnum()->canApproveProcurement()) {
                        throw new DomainException("Jumlah diterima ({$line->received_qty}) melebihi sisa pesanan PO ({$poRemaining}) tanpa otorisasi Kepala Logistik/Admin.");
                    }
                }

                $batchId = $line->batch_id;
                if (! blank($line->batch_number)) {
                    $batch = ItemBatch::query()->firstOrCreate(
                        [
                            'item_id' => $item->id,
                            'batch_number' => trim((string) $line->batch_number),
                        ],
                        [
                            'supplier_id' => $receipt->supplier_id,
                            'goods_receipt_id' => $receipt->id,
                            'manufacture_date' => $line->manufacture_date,
                            'expiry_date' => $line->expiry_date,
                            'received_qty' => 0,
                            'unit_cost' => $line->unit_price > 0 ? $line->unit_price : $item->standard_cost,
                            'status' => $line->item_condition === 'good' ? 'active' : 'quarantine',
                        ]
                    );

                    $batch->increment('received_qty', $line->accepted_qty + $line->quarantine_qty);
                    $batchId = $batch->id;
                    $line->update(['batch_id' => $batchId]);
                }

                $inboundPhysical = round($line->accepted_qty + $line->quarantine_qty, 2);
                if ($inboundPhysical > 0) {
                    $balance = $this->getOrCreateBalance(
                        $item->id,
                        'warehouse',
                        (int) $receipt->warehouse_id,
                        $batchId,
                        $line->warehouse_location_id,
                    );

                    $newPhysical = round($balance->physical_qty + $inboundPhysical, 2);
                    $newQuarantine = round($balance->quarantine_qty + $line->quarantine_qty, 2);

                    $balance->update([
                        'physical_qty' => $newPhysical,
                        'quarantine_qty' => $newQuarantine,
                        'last_movement_at' => Carbon::now(),
                    ]);

                    InventoryTransactionLine::query()->create([
                        'inventory_transaction_id' => $txHeader->id,
                        'item_id' => $item->id,
                        'batch_id' => $batchId,
                        'location_type' => 'warehouse',
                        'location_id' => $receipt->warehouse_id,
                        'qty_in' => $inboundPhysical,
                        'qty_out' => 0,
                        'balance_after' => $newPhysical,
                        'unit_id' => $item->base_unit_id,
                        'unit_cost' => $line->unit_price > 0 ? $line->unit_price : $item->standard_cost,
                        'notes' => $line->quarantine_qty > 0
                            ? "Diterima layak: {$line->accepted_qty}, karantina: {$line->quarantine_qty}"
                            : "Penerimaan {$receipt->receipt_no}",
                    ]);
                }

                if ($line->purchaseOrderLine !== null && $line->accepted_qty > 0) {
                    $poLine = $line->purchaseOrderLine;
                    $poLine->update([
                        'received_qty' => round($poLine->received_qty + $line->accepted_qty, 2),
                    ]);
                }
            }

            $receipt->update([
                'status' => 'verified',
                'verified_by' => $verifier->id,
                'verified_at' => Carbon::now(),
            ]);

            if ($receipt->purchaseOrder !== null) {
                $po = $receipt->purchaseOrder->fresh('lines');
                $allFulfilled = $po->lines->every(fn ($poLine): bool => $poLine->received_qty >= $poLine->ordered_qty);
                $anyReceived = $po->lines->contains(fn ($poLine): bool => $poLine->received_qty > 0);

                $po->update([
                    'status' => $allFulfilled ? 'fully_received' : ($anyReceived ? 'partially_received' : $po->status),
                ]);
            }

            $this->auditService->record(
                'verify_goods_receipt',
                GoodsReceipt::class,
                $receipt->id,
                "Memverifikasi penerimaan barang {$receipt->receipt_no} ke gudang ID {$receipt->warehouse_id}",
                $receipt->receipt_no,
                null,
                ['status' => 'verified', 'transaction_no' => $txHeader->transaction_no],
                $verifier,
            );

            return $txHeader->load('lines');
        });
    }

    /**
     * Reserve available stock at warehouse when a requisition is approved.
     */
    public function allocateForRequisition(Requisition $requisition): void
    {
        DB::transaction(function () use ($requisition): void {
            $requisition->load('lines.item');

            foreach ($requisition->lines as $line) {
                $approvedBaseQty = $this->resolveBaseQuantity(
                    $line->item,
                    $line->unit_id,
                    (float) ($line->approved_qty ?? $line->requested_qty),
                );
                $needToAllocate = max(0.0, round($approvedBaseQty - $line->allocated_qty - $line->fulfilled_qty, 2));

                if ($needToAllocate <= 0) {
                    continue;
                }

                $suggestions = $this->suggestFefoBatches($line->item_id, (int) $requisition->warehouse_id, $needToAllocate);
                $allocatedTotal = 0.0;

                foreach ($suggestions as $suggestion) {
                    $balance = InventoryBalance::query()->lockForUpdate()->find($suggestion['balance_id']);
                    if ($balance === null) {
                        continue;
                    }

                    $canReserve = min($balance->availableQty(), $suggestion['suggested_qty']);
                    if ($canReserve <= 0) {
                        continue;
                    }

                    $balance->update([
                        'reserved_qty' => round($balance->reserved_qty + $canReserve, 2),
                    ]);

                    $allocatedTotal = round($allocatedTotal + $canReserve, 2);
                }

                if ($allocatedTotal > 0) {
                    $line->update([
                        'allocated_qty' => round($line->allocated_qty + $allocatedTotal, 2),
                    ]);
                }
            }
        });
    }

    /**
     * Release reserved stock when an approved requisition is cancelled.
     */
    public function releaseAllocation(Requisition $requisition): void
    {
        DB::transaction(function () use ($requisition): void {
            $requisition->load('lines');

            foreach ($requisition->lines as $line) {
                $toRelease = $line->allocated_qty;
                if ($toRelease <= 0) {
                    continue;
                }

                $balances = InventoryBalance::query()
                    ->where('item_id', $line->item_id)
                    ->where('location_type', 'warehouse')
                    ->where('location_id', $requisition->warehouse_id)
                    ->where('reserved_qty', '>', 0)
                    ->lockForUpdate()
                    ->get();

                foreach ($balances as $balance) {
                    if ($toRelease <= 0) {
                        break;
                    }

                    $releaseHere = min($balance->reserved_qty, $toRelease);
                    $balance->update([
                        'reserved_qty' => round($balance->reserved_qty - $releaseHere, 2),
                    ]);
                    $toRelease = round($toRelease - $releaseHere, 2);
                }

                $line->update(['allocated_qty' => 0]);
            }
        });
    }

    /**
     * Dispatch delivery from warehouse to hospital unit:
     * Decrement warehouse physical_qty (and reserved_qty), increment unit in_transit_qty, block expired batches.
     */
    public function dispatchDelivery(Delivery $delivery, User $dispatcher): InventoryTransaction
    {
        return DB::transaction(function () use ($delivery, $dispatcher): InventoryTransaction {
            $delivery->load(['lines.item', 'lines.batch', 'lines.requisitionLine', 'requisition.lines', 'pickingOrder']);

            if ($delivery->status !== 'ready_to_dispatch') {
                throw new DomainException("Pengiriman {$delivery->delivery_no} tidak dalam status siap kirim.");
            }

            $txHeader = InventoryTransaction::query()->create([
                'transaction_no' => $this->auditService->generateDocumentNumber('TRX', 'inventory_transactions', 'transaction_no'),
                'transaction_type' => 'dispatch',
                'reference_type' => Delivery::class,
                'reference_id' => $delivery->id,
                'transaction_date' => Carbon::now(),
                'notes' => "Distribusi barang {$delivery->delivery_no} ke unit ID {$delivery->hospital_unit_id}",
                'created_by' => $dispatcher->id,
                'approved_by' => $dispatcher->id,
            ]);

            foreach ($delivery->lines as $line) {
                $item = $line->item;
                if (! $item->isActive()) {
                    throw new DomainException("Barang {$item->name} berstatus nonaktif.");
                }

                if ($item->has_batch && $line->batch_id === null) {
                    throw new DomainException("Barang {$item->name} memerlukan pemilihan nomor batch untuk distribusi.");
                }

                if ($line->batch !== null) {
                    if ($line->batch->isExpired() || in_array($line->batch->status, ['expired', 'quarantine'], true)) {
                        throw new DomainException("Batch {$line->batch->batch_number} ({$item->name}) sudah kedaluwarsa atau dikarantina sehingga distribusi ditolak.");
                    }
                }

                $warehouseBalance = $this->getOrCreateBalance(
                    $item->id,
                    'warehouse',
                    (int) $delivery->warehouse_id,
                    $line->batch_id,
                );

                $reqAllocated = $line->requisitionLine?->allocated_qty ?? 0.0;
                $reservedRelease = min($warehouseBalance->reserved_qty, $reqAllocated, $line->quantity_sent);
                $usableStock = round($warehouseBalance->availableQty() + $reservedRelease, 2);

                if ($line->quantity_sent > $usableStock) {
                    throw new DomainException("Stok tersedia gudang untuk {$item->name} ({$usableStock}) tidak mencukupi jumlah kirim ({$line->quantity_sent}).");
                }

                $newWarehousePhysical = round($warehouseBalance->physical_qty - $line->quantity_sent, 2);
                $newWarehouseReserved = max(0.0, round($warehouseBalance->reserved_qty - $reservedRelease, 2));

                $warehouseBalance->update([
                    'physical_qty' => $newWarehousePhysical,
                    'reserved_qty' => $newWarehouseReserved,
                    'last_movement_at' => Carbon::now(),
                ]);

                $unitBalance = $this->getOrCreateBalance(
                    $item->id,
                    'unit',
                    (int) $delivery->hospital_unit_id,
                    $line->batch_id,
                );

                $unitBalance->update([
                    'in_transit_qty' => round($unitBalance->in_transit_qty + $line->quantity_sent, 2),
                    'last_movement_at' => Carbon::now(),
                ]);

                InventoryTransactionLine::query()->create([
                    'inventory_transaction_id' => $txHeader->id,
                    'item_id' => $item->id,
                    'batch_id' => $line->batch_id,
                    'location_type' => 'warehouse',
                    'location_id' => $delivery->warehouse_id,
                    'counterpart_location_type' => 'unit',
                    'counterpart_location_id' => $delivery->hospital_unit_id,
                    'qty_in' => 0,
                    'qty_out' => $line->quantity_sent,
                    'balance_after' => $newWarehousePhysical,
                    'unit_id' => $item->base_unit_id,
                    'unit_cost' => $line->batch?->unit_cost ?? $item->standard_cost,
                    'notes' => "Pengeluaran distribusi {$delivery->delivery_no} (In-Transit ke Unit)",
                ]);

                if ($line->requisitionLine !== null) {
                    $reqLine = $line->requisitionLine;
                    $reqLine->update([
                        'fulfilled_qty' => round($reqLine->fulfilled_qty + $line->quantity_sent, 2),
                        'allocated_qty' => max(0.0, round($reqLine->allocated_qty - $reservedRelease, 2)),
                    ]);
                }
            }

            $delivery->update([
                'status' => 'in_transit',
                'dispatched_by' => $dispatcher->id,
                'dispatched_at' => Carbon::now(),
            ]);

            if ($delivery->pickingOrder !== null) {
                $delivery->pickingOrder->update(['status' => 'dispatched']);
            }

            if ($delivery->requisition !== null) {
                $req = $delivery->requisition->fresh('lines');
                $allFulfilled = $req->lines->every(function ($rl): bool {
                    $target = $rl->approved_qty ?? $rl->requested_qty;

                    return $rl->fulfilled_qty >= $target;
                });

                $req->update([
                    'status' => $allFulfilled ? 'fulfilled' : 'partially_fulfilled',
                ]);
            }

            $this->auditService->record(
                'dispatch_delivery',
                Delivery::class,
                $delivery->id,
                "Mengeluarkan dan mengirim distribusi {$delivery->delivery_no}",
                $delivery->delivery_no,
                ['status' => 'ready_to_dispatch'],
                ['status' => 'in_transit', 'transaction_no' => $txHeader->transaction_no],
                $dispatcher,
            );

            return $txHeader->load('lines');
        });
    }

    /**
     * Confirm delivery receipt by hospital unit: move unit in_transit_qty into unit physical_qty.
     *
     * @param  array<int, float>  $receivedByLineId
     * @param  array<int, string|null>  $notesByLineId
     */
    public function confirmUnitDelivery(
        Delivery $delivery,
        array $receivedByLineId,
        User $receiver,
        array $notesByLineId = [],
        ?string $exceptionNotes = null,
    ): InventoryTransaction {
        return DB::transaction(function () use ($delivery, $receivedByLineId, $receiver, $notesByLineId, $exceptionNotes): InventoryTransaction {
            $delivery->load(['lines.item', 'lines.batch', 'lines.requisitionLine', 'requisition.lines']);

            if (! in_array($delivery->status, ['in_transit', 'partially_received'], true)) {
                throw new DomainException("Pengiriman {$delivery->delivery_no} tidak dalam status dalam perjalanan.");
            }

            $txHeader = InventoryTransaction::query()->create([
                'transaction_no' => $this->auditService->generateDocumentNumber('TRX', 'inventory_transactions', 'transaction_no'),
                'transaction_type' => 'unit_receipt',
                'reference_type' => Delivery::class,
                'reference_id' => $delivery->id,
                'transaction_date' => Carbon::now(),
                'notes' => "Konfirmasi penerimaan unit {$delivery->delivery_no}",
                'created_by' => $receiver->id,
                'approved_by' => $receiver->id,
            ]);

            $hasDiscrepancy = false;

            foreach ($delivery->lines as $line) {
                $receivedQty = isset($receivedByLineId[$line->id])
                    ? round((float) $receivedByLineId[$line->id], 2)
                    : $line->quantity_sent;

                if ($receivedQty < 0 || $receivedQty > $line->quantity_sent) {
                    throw new DomainException("Jumlah diterima untuk {$line->item->name} harus di antara 0 sampai {$line->quantity_sent}.");
                }

                $discrepancy = round($line->quantity_sent - $receivedQty, 2);
                if ($discrepancy > 0) {
                    $hasDiscrepancy = true;
                }

                $line->update([
                    'quantity_received' => $receivedQty,
                    'discrepancy_qty' => $discrepancy,
                    'discrepancy_notes' => $notesByLineId[$line->id] ?? null,
                ]);

                $unitBalance = $this->getOrCreateBalance(
                    $line->item_id,
                    'unit',
                    (int) $delivery->hospital_unit_id,
                    $line->batch_id,
                );

                $newUnitPhysical = round($unitBalance->physical_qty + $receivedQty, 2);
                $newInTransit = max(0.0, round($unitBalance->in_transit_qty - $line->quantity_sent, 2));

                $unitBalance->update([
                    'physical_qty' => $newUnitPhysical,
                    'in_transit_qty' => $newInTransit,
                    'last_movement_at' => Carbon::now(),
                ]);

                if ($receivedQty > 0) {
                    InventoryTransactionLine::query()->create([
                        'inventory_transaction_id' => $txHeader->id,
                        'item_id' => $line->item_id,
                        'batch_id' => $line->batch_id,
                        'location_type' => 'unit',
                        'location_id' => $delivery->hospital_unit_id,
                        'counterpart_location_type' => 'warehouse',
                        'counterpart_location_id' => $delivery->warehouse_id,
                        'qty_in' => $receivedQty,
                        'qty_out' => 0,
                        'balance_after' => $newUnitPhysical,
                        'unit_id' => $line->item->base_unit_id,
                        'unit_cost' => $line->batch?->unit_cost ?? $line->item->standard_cost,
                        'notes' => $discrepancy > 0
                            ? "Diterima unit {$receivedQty} (selisih {$discrepancy})"
                            : "Penerimaan distribusi {$delivery->delivery_no}",
                    ]);
                }

                if ($line->requisitionLine !== null) {
                    $reqLine = $line->requisitionLine;
                    $reqLine->update([
                        'received_qty' => round($reqLine->received_qty + $receivedQty, 2),
                    ]);
                }
            }

            $newDeliveryStatus = $hasDiscrepancy ? 'exception' : 'completed';
            $delivery->update([
                'status' => $newDeliveryStatus,
                'received_by' => $receiver->id,
                'received_at' => Carbon::now(),
                'exception_notes' => $exceptionNotes,
            ]);

            if ($delivery->requisition !== null) {
                $req = $delivery->requisition->fresh('lines');
                $allCompleted = $req->lines->every(function ($rl): bool {
                    $target = $rl->approved_qty ?? $rl->requested_qty;

                    return $rl->received_qty >= $target;
                });

                $req->update([
                    'status' => $allCompleted ? 'completed' : ($req->status === 'fulfilled' ? 'received' : 'partially_fulfilled'),
                ]);
            }

            $this->auditService->record(
                'confirm_unit_delivery',
                Delivery::class,
                $delivery->id,
                "Unit mengonfirmasi penerimaan distribusi {$delivery->delivery_no} ({$newDeliveryStatus})",
                $delivery->delivery_no,
                ['status' => 'in_transit'],
                ['status' => $newDeliveryStatus],
                $receiver,
            );

            return $txHeader->load('lines');
        });
    }

    /**
     * Record actual item consumption at a hospital unit.
     */
    public function recordUnitConsumption(
        HospitalUnit $unit,
        Item $item,
        float $quantity,
        ?int $batchId,
        ?string $purpose,
        User $recorder,
    ): UnitConsumption {
        return DB::transaction(function () use ($unit, $item, $quantity, $batchId, $purpose, $recorder): UnitConsumption {
            if ($quantity <= 0) {
                throw new DomainException('Jumlah penggunaan harus lebih dari nol.');
            }

            if ($batchId === null) {
                $candidate = InventoryBalance::query()
                    ->leftJoin('item_batches', 'inventory_balances.batch_id', '=', 'item_batches.id')
                    ->select('inventory_balances.*')
                    ->where('inventory_balances.item_id', $item->id)
                    ->where('inventory_balances.location_type', 'unit')
                    ->where('inventory_balances.location_id', $unit->id)
                    ->where('inventory_balances.physical_qty', '>', 0)
                    ->orderByRaw('CASE WHEN item_batches.expiry_date IS NULL THEN 1 ELSE 0 END')
                    ->orderBy('item_batches.expiry_date')
                    ->lockForUpdate()
                    ->first();

                if ($candidate !== null) {
                    $batchId = $candidate->batch_id;
                }
            }

            $balance = $this->getOrCreateBalance($item->id, 'unit', $unit->id, $batchId);
            if ($balance->availableQty() < $quantity) {
                throw new DomainException("Stok unit {$unit->unit_name} untuk {$item->name} ({$balance->availableQty()}) tidak mencukupi jumlah konsumsi ({$quantity}).");
            }

            $newPhysical = round($balance->physical_qty - $quantity, 2);
            $balance->update([
                'physical_qty' => $newPhysical,
                'last_movement_at' => Carbon::now(),
            ]);

            $consumption = UnitConsumption::query()->create([
                'consumption_no' => $this->auditService->generateDocumentNumber('CNS', 'unit_consumptions', 'consumption_no'),
                'hospital_unit_id' => $unit->id,
                'item_id' => $item->id,
                'batch_id' => $batchId,
                'quantity' => $quantity,
                'consumption_date' => Carbon::now(),
                'activity_purpose' => $purpose,
                'recorded_by' => $recorder->id,
            ]);

            $tx = InventoryTransaction::query()->create([
                'transaction_no' => $this->auditService->generateDocumentNumber('TRX', 'inventory_transactions', 'transaction_no'),
                'transaction_type' => 'unit_consumption',
                'reference_type' => UnitConsumption::class,
                'reference_id' => $consumption->id,
                'transaction_date' => Carbon::now(),
                'notes' => "Pemakaian barang di {$unit->unit_name}: {$purpose}",
                'created_by' => $recorder->id,
            ]);

            InventoryTransactionLine::query()->create([
                'inventory_transaction_id' => $tx->id,
                'item_id' => $item->id,
                'batch_id' => $batchId,
                'location_type' => 'unit',
                'location_id' => $unit->id,
                'qty_in' => 0,
                'qty_out' => $quantity,
                'balance_after' => $newPhysical,
                'unit_id' => $item->base_unit_id,
                'unit_cost' => $item->standard_cost,
                'notes' => $purpose ?? 'Konsumsi pelayanan unit',
            ]);

            $this->auditService->record(
                'record_unit_consumption',
                UnitConsumption::class,
                $consumption->id,
                "Mencatat penggunaan {$quantity} {$item->name} di {$unit->unit_name}",
                $consumption->consumption_no,
                null,
                ['quantity' => $quantity],
                $recorder,
            );

            return $consumption;
        });
    }

    /**
     * Dispatch inter-warehouse transfer: deduct source physical_qty, add destination in_transit_qty.
     */
    public function dispatchWarehouseTransfer(WarehouseTransfer $transfer, User $sender): InventoryTransaction
    {
        return DB::transaction(function () use ($transfer, $sender): InventoryTransaction {
            $transfer->load(['lines.item', 'lines.batch']);

            $tx = InventoryTransaction::query()->create([
                'transaction_no' => $this->auditService->generateDocumentNumber('TRX', 'inventory_transactions', 'transaction_no'),
                'transaction_type' => 'warehouse_transfer_out',
                'reference_type' => WarehouseTransfer::class,
                'reference_id' => $transfer->id,
                'transaction_date' => Carbon::now(),
                'notes' => "Mutasi keluar {$transfer->transfer_no}",
                'created_by' => $sender->id,
                'approved_by' => $transfer->approved_by ?? $sender->id,
            ]);

            foreach ($transfer->lines as $line) {
                if ($line->batch !== null && $line->batch->isExpired()) {
                    throw new DomainException("Batch {$line->batch->batch_number} telah kedaluwarsa dan tidak dapat dimutasi sebagai stok layak.");
                }

                $sourceBalance = $this->getOrCreateBalance(
                    $line->item_id,
                    'warehouse',
                    (int) $transfer->source_warehouse_id,
                    $line->batch_id,
                );

                if ($sourceBalance->availableQty() < $line->quantity) {
                    throw new DomainException("Stok tersedia {$line->item->name} di gudang asal tidak mencukupi untuk mutasi.");
                }

                $newSourcePhysical = round($sourceBalance->physical_qty - $line->quantity, 2);
                $sourceBalance->update([
                    'physical_qty' => $newSourcePhysical,
                    'last_movement_at' => Carbon::now(),
                ]);

                $destBalance = $this->getOrCreateBalance(
                    $line->item_id,
                    'warehouse',
                    (int) $transfer->destination_warehouse_id,
                    $line->batch_id,
                );
                $destBalance->update([
                    'in_transit_qty' => round($destBalance->in_transit_qty + $line->quantity, 2),
                ]);

                InventoryTransactionLine::query()->create([
                    'inventory_transaction_id' => $tx->id,
                    'item_id' => $line->item_id,
                    'batch_id' => $line->batch_id,
                    'location_type' => 'warehouse',
                    'location_id' => $transfer->source_warehouse_id,
                    'counterpart_location_type' => 'warehouse',
                    'counterpart_location_id' => $transfer->destination_warehouse_id,
                    'qty_in' => 0,
                    'qty_out' => $line->quantity,
                    'balance_after' => $newSourcePhysical,
                    'unit_id' => $line->item->base_unit_id,
                    'unit_cost' => $line->item->standard_cost,
                    'notes' => "Mutasi keluar {$transfer->transfer_no}",
                ]);
            }

            $transfer->update([
                'status' => 'in_transit',
                'sent_by' => $sender->id,
                'sent_at' => Carbon::now(),
            ]);

            $this->auditService->record(
                'dispatch_warehouse_transfer',
                WarehouseTransfer::class,
                $transfer->id,
                "Mengirim mutasi gudang {$transfer->transfer_no}",
                $transfer->transfer_no,
                null,
                ['status' => 'in_transit'],
                $sender,
            );

            return $tx->load('lines');
        });
    }

    /**
     * Confirm receipt of inter-warehouse transfer at destination warehouse.
     */
    public function receiveWarehouseTransfer(WarehouseTransfer $transfer, User $receiver): InventoryTransaction
    {
        return DB::transaction(function () use ($transfer, $receiver): InventoryTransaction {
            $transfer->load(['lines.item']);

            if ($transfer->status !== 'in_transit') {
                throw new DomainException("Mutasi {$transfer->transfer_no} belum dikirim atau sudah diterima.");
            }

            $tx = InventoryTransaction::query()->create([
                'transaction_no' => $this->auditService->generateDocumentNumber('TRX', 'inventory_transactions', 'transaction_no'),
                'transaction_type' => 'warehouse_transfer_in',
                'reference_type' => WarehouseTransfer::class,
                'reference_id' => $transfer->id,
                'transaction_date' => Carbon::now(),
                'notes' => "Penerimaan mutasi gudang {$transfer->transfer_no}",
                'created_by' => $receiver->id,
            ]);

            foreach ($transfer->lines as $line) {
                $destBalance = $this->getOrCreateBalance(
                    $line->item_id,
                    'warehouse',
                    (int) $transfer->destination_warehouse_id,
                    $line->batch_id,
                );

                $newDestPhysical = round($destBalance->physical_qty + $line->quantity, 2);
                $newInTransit = max(0.0, round($destBalance->in_transit_qty - $line->quantity, 2));

                $destBalance->update([
                    'physical_qty' => $newDestPhysical,
                    'in_transit_qty' => $newInTransit,
                    'last_movement_at' => Carbon::now(),
                ]);

                $line->update(['received_qty' => $line->quantity]);

                InventoryTransactionLine::query()->create([
                    'inventory_transaction_id' => $tx->id,
                    'item_id' => $line->item_id,
                    'batch_id' => $line->batch_id,
                    'location_type' => 'warehouse',
                    'location_id' => $transfer->destination_warehouse_id,
                    'counterpart_location_type' => 'warehouse',
                    'counterpart_location_id' => $transfer->source_warehouse_id,
                    'qty_in' => $line->quantity,
                    'qty_out' => 0,
                    'balance_after' => $newDestPhysical,
                    'unit_id' => $line->item->base_unit_id,
                    'unit_cost' => $line->item->standard_cost,
                    'notes' => "Mutasi masuk {$transfer->transfer_no}",
                ]);
            }

            $transfer->update([
                'status' => 'received',
                'received_by' => $receiver->id,
                'received_at' => Carbon::now(),
            ]);

            $this->auditService->record(
                'receive_warehouse_transfer',
                WarehouseTransfer::class,
                $transfer->id,
                "Menerima mutasi gudang {$transfer->transfer_no}",
                $transfer->transfer_no,
                ['status' => 'in_transit'],
                ['status' => 'received'],
                $receiver,
            );

            return $tx->load('lines');
        });
    }

    /**
     * Inspect and process unit return or supplier return with explicit disposition (restock vs quarantine).
     *
     * @param  array<int, string>  $dispositionByLineId
     */
    public function inspectAndCompleteReturn(
        ReturnOrder $returnOrder,
        array $dispositionByLineId,
        User $inspector,
        ?string $inspectionNotes = null,
    ): InventoryTransaction {
        return DB::transaction(function () use ($returnOrder, $dispositionByLineId, $inspector, $inspectionNotes): InventoryTransaction {
            $returnOrder->load(['lines.item', 'lines.batch']);

            if ($returnOrder->status === 'completed') {
                throw new DomainException("Retur {$returnOrder->return_no} sudah selesai diproses.");
            }

            $tx = InventoryTransaction::query()->create([
                'transaction_no' => $this->auditService->generateDocumentNumber('TRX', 'inventory_transactions', 'transaction_no'),
                'transaction_type' => $returnOrder->return_type === 'unit_to_warehouse' ? 'unit_return' : 'supplier_return',
                'reference_type' => ReturnOrder::class,
                'reference_id' => $returnOrder->id,
                'transaction_date' => Carbon::now(),
                'notes' => "Penyelesaian pemeriksaan retur {$returnOrder->return_no}",
                'created_by' => $inspector->id,
                'approved_by' => $inspector->id,
            ]);

            foreach ($returnOrder->lines as $line) {
                $disposition = $dispositionByLineId[$line->id] ?? $line->disposition ?? 'quarantine';
                $line->update(['disposition' => $disposition]);

                if ($returnOrder->return_type === 'unit_to_warehouse') {
                    if ($returnOrder->hospital_unit_id !== null) {
                        $unitBalance = $this->getOrCreateBalance(
                            $line->item_id,
                            'unit',
                            (int) $returnOrder->hospital_unit_id,
                            $line->batch_id,
                        );
                        if ($unitBalance->physical_qty < $line->quantity) {
                            throw new DomainException("Stok unit untuk {$line->item->name} tidak mencukupi jumlah retur.");
                        }

                        $newUnitQty = round($unitBalance->physical_qty - $line->quantity, 2);
                        $unitBalance->update([
                            'physical_qty' => $newUnitQty,
                            'last_movement_at' => Carbon::now(),
                        ]);

                        InventoryTransactionLine::query()->create([
                            'inventory_transaction_id' => $tx->id,
                            'item_id' => $line->item_id,
                            'batch_id' => $line->batch_id,
                            'location_type' => 'unit',
                            'location_id' => $returnOrder->hospital_unit_id,
                            'counterpart_location_type' => 'warehouse',
                            'counterpart_location_id' => $returnOrder->warehouse_id,
                            'qty_in' => 0,
                            'qty_out' => $line->quantity,
                            'balance_after' => $newUnitQty,
                            'unit_id' => $line->item->base_unit_id,
                            'unit_cost' => $line->item->standard_cost,
                            'notes' => "Retur keluar unit {$returnOrder->return_no}",
                        ]);
                    }

                    $whBalance = $this->getOrCreateBalance(
                        $line->item_id,
                        'warehouse',
                        (int) $returnOrder->warehouse_id,
                        $line->batch_id,
                    );

                    $newWhPhysical = round($whBalance->physical_qty + $line->quantity, 2);
                    $updates = [
                        'physical_qty' => $newWhPhysical,
                        'last_movement_at' => Carbon::now(),
                    ];

                    if ($disposition === 'quarantine') {
                        $updates['quarantine_qty'] = round($whBalance->quarantine_qty + $line->quantity, 2);
                    } elseif ($disposition === 'dispose') {
                        $updates['damaged_qty'] = round($whBalance->damaged_qty + $line->quantity, 2);
                    }

                    $whBalance->update($updates);

                    InventoryTransactionLine::query()->create([
                        'inventory_transaction_id' => $tx->id,
                        'item_id' => $line->item_id,
                        'batch_id' => $line->batch_id,
                        'location_type' => 'warehouse',
                        'location_id' => $returnOrder->warehouse_id,
                        'counterpart_location_type' => 'unit',
                        'counterpart_location_id' => $returnOrder->hospital_unit_id,
                        'qty_in' => $line->quantity,
                        'qty_out' => 0,
                        'balance_after' => $newWhPhysical,
                        'unit_id' => $line->item->base_unit_id,
                        'unit_cost' => $line->item->standard_cost,
                        'notes' => "Retur masuk gudang ({$disposition})",
                    ]);
                } else {
                    $whBalance = $this->getOrCreateBalance(
                        $line->item_id,
                        'warehouse',
                        (int) $returnOrder->warehouse_id,
                        $line->batch_id,
                    );

                    if ($whBalance->physical_qty < $line->quantity) {
                        throw new DomainException("Stok gudang {$line->item->name} tidak mencukupi jumlah retur ke supplier.");
                    }

                    $quarantineReduction = min($whBalance->quarantine_qty, $line->quantity);
                    $newWhPhysical = round($whBalance->physical_qty - $line->quantity, 2);

                    $whBalance->update([
                        'physical_qty' => $newWhPhysical,
                        'quarantine_qty' => round($whBalance->quarantine_qty - $quarantineReduction, 2),
                        'last_movement_at' => Carbon::now(),
                    ]);

                    InventoryTransactionLine::query()->create([
                        'inventory_transaction_id' => $tx->id,
                        'item_id' => $line->item_id,
                        'batch_id' => $line->batch_id,
                        'location_type' => 'warehouse',
                        'location_id' => $returnOrder->warehouse_id,
                        'qty_in' => 0,
                        'qty_out' => $line->quantity,
                        'balance_after' => $newWhPhysical,
                        'unit_id' => $line->item->base_unit_id,
                        'unit_cost' => $line->item->standard_cost,
                        'notes' => "Retur barang ke supplier {$returnOrder->return_no}",
                    ]);
                }
            }

            $returnOrder->update([
                'status' => 'completed',
                'inspected_by' => $inspector->id,
                'inspected_at' => Carbon::now(),
                'inspection_notes' => $inspectionNotes,
            ]);

            $this->auditService->record(
                'complete_return',
                ReturnOrder::class,
                $returnOrder->id,
                "Menyelesaikan pemeriksaan retur {$returnOrder->return_no}",
                $returnOrder->return_no,
                null,
                ['status' => 'completed'],
                $inspector,
            );

            return $tx->load('lines');
        });
    }

    /**
     * Approve a Stock Adjustment (from Stock Opname or controlled manual correction) and post Kartu Stok.
     */
    public function approveStockAdjustment(
        StockAdjustment $adjustment,
        User $approver,
        ?string $approvalNotes = null,
    ): InventoryTransaction {
        if (! $approver->roleEnum()->canApproveAdjustment()) {
            throw new DomainException('Pengguna tidak memiliki kewenangan menyetujui penyesuaian stok.');
        }

        return DB::transaction(function () use ($adjustment, $approver, $approvalNotes): InventoryTransaction {
            $adjustment->load(['lines.item', 'stockOpname']);

            if ($adjustment->approval_status === 'approved') {
                throw new DomainException("Penyesuaian {$adjustment->adjustment_no} sudah disetujui sebelumnya.");
            }

            $tx = InventoryTransaction::query()->create([
                'transaction_no' => $this->auditService->generateDocumentNumber('TRX', 'inventory_transactions', 'transaction_no'),
                'transaction_type' => $adjustment->stock_opname_id !== null ? 'opname_adjustment' : 'manual_adjustment',
                'reference_type' => StockAdjustment::class,
                'reference_id' => $adjustment->id,
                'transaction_date' => Carbon::now(),
                'notes' => "Penyesuaian stok {$adjustment->adjustment_no}: {$adjustment->reason}",
                'created_by' => $adjustment->created_by ?? $approver->id,
                'approved_by' => $approver->id,
            ]);

            foreach ($adjustment->lines as $line) {
                $balance = $this->getOrCreateBalance(
                    $line->item_id,
                    $adjustment->location_type,
                    (int) $adjustment->location_id,
                    $line->batch_id,
                );

                $newPhysical = round($balance->physical_qty + $line->qty_change, 2);
                if ($newPhysical < 0) {
                    throw new DomainException("Penyesuaian stok {$line->item->name} tidak boleh menghasilkan saldo fisik negatif ({$newPhysical}).");
                }

                $oldPhysical = $balance->physical_qty;
                $balance->update([
                    'physical_qty' => $newPhysical,
                    'last_movement_at' => Carbon::now(),
                ]);

                $line->update([
                    'qty_before' => $oldPhysical,
                    'qty_after' => $newPhysical,
                ]);

                InventoryTransactionLine::query()->create([
                    'inventory_transaction_id' => $tx->id,
                    'item_id' => $line->item_id,
                    'batch_id' => $line->batch_id,
                    'location_type' => $adjustment->location_type,
                    'location_id' => $adjustment->location_id,
                    'qty_in' => $line->qty_change > 0 ? $line->qty_change : 0,
                    'qty_out' => $line->qty_change < 0 ? abs($line->qty_change) : 0,
                    'balance_after' => $newPhysical,
                    'unit_id' => $line->item->base_unit_id,
                    'unit_cost' => $line->item->standard_cost,
                    'notes' => $line->notes ?? $adjustment->reason,
                ]);
            }

            $adjustment->update([
                'approval_status' => 'approved',
                'approved_by' => $approver->id,
                'approved_at' => Carbon::now(),
                'approval_notes' => $approvalNotes,
            ]);

            if ($adjustment->stockOpname !== null) {
                $adjustment->stockOpname->update([
                    'status' => 'approved',
                    'verified_by' => $approver->id,
                    'verified_at' => Carbon::now(),
                ]);
            }

            $this->auditService->record(
                'approve_stock_adjustment',
                StockAdjustment::class,
                $adjustment->id,
                "Menyetujui penyesuaian stok {$adjustment->adjustment_no}: {$adjustment->reason}",
                $adjustment->adjustment_no,
                ['approval_status' => 'pending'],
                ['approval_status' => 'approved', 'transaction_no' => $tx->transaction_no],
                $approver,
            );

            return $tx->load('lines');
        });
    }

    /**
     * Reverse a posted inventory transaction without deleting history (LG-018).
     */
    public function reverseTransaction(InventoryTransaction $original, string $reason, User $actor): InventoryTransaction
    {
        if (! $actor->roleEnum()->canApproveAdjustment()) {
            throw new DomainException('Koreksi/pembalikan transaksi memerlukan otorisasi Kepala Logistik atau Admin.');
        }

        if (blank($reason)) {
            throw new DomainException('Transaksi pembalik wajib mencantumkan alasan koreksi.');
        }

        return DB::transaction(function () use ($original, $reason, $actor): InventoryTransaction {
            $original->load('lines.item');

            if ($original->is_reversed) {
                throw new DomainException("Transaksi {$original->transaction_no} sudah pernah dibalik sebelumnya.");
            }

            $reversalTx = InventoryTransaction::query()->create([
                'transaction_no' => $this->auditService->generateDocumentNumber('REV', 'inventory_transactions', 'transaction_no'),
                'transaction_type' => 'reversal',
                'reference_type' => InventoryTransaction::class,
                'reference_id' => $original->id,
                'reversal_of_id' => $original->id,
                'transaction_date' => Carbon::now(),
                'notes' => "Pembalik transaksi {$original->transaction_no}: {$reason}",
                'created_by' => $actor->id,
                'approved_by' => $actor->id,
            ]);

            foreach ($original->lines as $line) {
                $balance = $this->getOrCreateBalance(
                    $line->item_id,
                    $line->location_type,
                    (int) $line->location_id,
                    $line->batch_id,
                );

                $reverseIn = $line->qty_out;
                $reverseOut = $line->qty_in;
                $newPhysical = round($balance->physical_qty + $reverseIn - $reverseOut, 2);

                if ($newPhysical < 0) {
                    throw new DomainException("Pembalikan transaksi {$original->transaction_no} ditolak karena akan membuat saldo {$line->item->name} menjadi negatif.");
                }

                $balance->update([
                    'physical_qty' => $newPhysical,
                    'last_movement_at' => Carbon::now(),
                ]);

                InventoryTransactionLine::query()->create([
                    'inventory_transaction_id' => $reversalTx->id,
                    'item_id' => $line->item_id,
                    'batch_id' => $line->batch_id,
                    'location_type' => $line->location_type,
                    'location_id' => $line->location_id,
                    'counterpart_location_type' => $line->counterpart_location_type,
                    'counterpart_location_id' => $line->counterpart_location_id,
                    'qty_in' => $reverseIn,
                    'qty_out' => $reverseOut,
                    'balance_after' => $newPhysical,
                    'unit_id' => $line->unit_id,
                    'unit_cost' => $line->unit_cost,
                    'notes' => "Pembalik {$original->transaction_no}: {$reason}",
                ]);
            }

            $original->update(['is_reversed' => true]);

            $this->auditService->record(
                'reverse_transaction',
                InventoryTransaction::class,
                $original->id,
                "Membuat transaksi pembalik {$reversalTx->transaction_no} atas {$original->transaction_no}: {$reason}",
                $reversalTx->transaction_no,
                ['is_reversed' => false],
                ['is_reversed' => true, 'reversal_tx' => $reversalTx->transaction_no],
                $actor,
            );

            return $reversalTx->load('lines');
        });
    }
}
