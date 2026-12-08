<?php

namespace App\Services;

use App\Models\Delivery;
use App\Models\HospitalUnit;
use App\Models\InventoryAlert;
use App\Models\InventoryBalance;
use App\Models\InventoryParameter;
use App\Models\InventoryTransactionLine;
use App\Models\Item;
use App\Models\ItemBatch;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderLine;
use App\Models\Requisition;
use App\Models\RequisitionLine;
use App\Models\StockOpname;
use App\Models\StockOpnameLine;
use App\Models\Supplier;
use App\Models\SystemSetting;
use App\Models\UnitConsumption;
use App\Models\Warehouse;
use Illuminate\Support\Carbon;

class SmartInventoryService
{
    public function __construct(public StockLedgerService $stockLedger) {}

    /**
     * Evaluate ROP, Inventory Position, Days of Supply, Stock Status, and Recommended Order Qty for an item at a warehouse.
     *
     * @return array<string, mixed>
     */
    public function evaluateWarehouseItem(Item $item, Warehouse $warehouse, ?InventoryParameter $param = null): array
    {
        $param ??= InventoryParameter::query()
            ->where('item_id', $item->id)
            ->where('location_type', 'warehouse')
            ->where('location_id', $warehouse->id)
            ->first();

        $stock = $this->stockLedger->getLocationStockSummary($item->id, 'warehouse', $warehouse->id);

        $onOrderQty = (float) PurchaseOrderLine::query()
            ->where('item_id', $item->id)
            ->whereHas('purchaseOrder', function ($query) use ($warehouse): void {
                $query->where('warehouse_id', $warehouse->id)
                    ->whereIn('status', ['approved', 'ordered', 'partially_received', 'delayed']);
            })
            ->get()
            ->sum(fn (PurchaseOrderLine $line): float => $line->remainingQty());

        $pendingDemandLines = RequisitionLine::query()
            ->where('item_id', $item->id)
            ->whereHas('requisition', function ($query) use ($warehouse): void {
                $query->where('warehouse_id', $warehouse->id)
                    ->whereIn('status', ['submitted', 'waiting_approval', 'approved', 'processing', 'partially_fulfilled']);
            })
            ->get();

        $unallocatedDemandQty = 0.0;
        foreach ($pendingDemandLines as $reqLine) {
            $remaining = $reqLine->remainingQty();
            $unallocated = max(0.0, $remaining - $reqLine->allocated_qty);
            $unallocatedDemandQty += $unallocated;
        }

        $dailyUsage = $this->resolveDailyUsage($item, 'warehouse', $warehouse->id, $param);
        $leadTimeDays = $param?->lead_time_days ?? $item->preferredSupplier?->lead_time_days ?? 3;
        $safetyStock = $param?->safety_stock ?? 0.0;
        $minStock = $param?->min_stock ?? 0.0;
        $maxStock = $param?->max_stock ?? 0.0;

        $calculatedRop = round(($dailyUsage * $leadTimeDays) + $safetyStock, 2);
        $rop = ($param !== null && $param->reorder_point > 0) ? $param->reorder_point : max($calculatedRop, $minStock);
        $targetStock = ($param !== null && $param->target_stock > 0)
            ? $param->target_stock
            : ($maxStock > 0 ? $maxStock : round($rop + ($dailyUsage * max(7, $leadTimeDays)), 2));

        $inventoryPosition = round($stock['available_qty'] + $onOrderQty - $unallocatedDemandQty, 2);
        $recommendedOrderQty = max(0.0, round($targetStock - $inventoryPosition, 2));
        $daysOfSupply = $dailyUsage > 0 ? round($stock['available_qty'] / $dailyUsage, 1) : null;

        $status = 'normal';
        if ($stock['available_qty'] <= 0) {
            $status = 'out_of_stock';
        } elseif ($safetyStock > 0 && $stock['available_qty'] < $safetyStock) {
            $status = 'critical';
        } elseif ($rop > 0 && ($stock['available_qty'] <= $rop || $inventoryPosition <= $rop)) {
            $status = 'reorder_alert';
        }

        return [
            'item_id' => $item->id,
            'item_code' => $item->item_code,
            'item_name' => $item->name,
            'unit_name' => $item->baseUnit?->name ?? 'Unit',
            'warehouse_id' => $warehouse->id,
            'warehouse_name' => $warehouse->name,
            'physical_qty' => $stock['physical_qty'],
            'available_qty' => $stock['available_qty'],
            'reserved_qty' => $stock['reserved_qty'],
            'quarantine_qty' => $stock['quarantine_qty'],
            'expired_qty' => $stock['expired_qty'],
            'on_order_qty' => round($onOrderQty, 2),
            'unfulfilled_demand_qty' => round($unallocatedDemandQty, 2),
            'inventory_position' => $inventoryPosition,
            'daily_usage_rate' => $dailyUsage,
            'usage_source' => $param?->usage_source ?? 'manual',
            'lead_time_days' => $leadTimeDays,
            'safety_stock' => $safetyStock,
            'min_stock' => $minStock,
            'max_stock' => $maxStock,
            'rop' => $rop,
            'target_stock' => $targetStock,
            'recommended_order_qty' => $recommendedOrderQty,
            'days_of_supply' => $daysOfSupply,
            'stock_status' => $status,
        ];
    }

    /**
     * Resolve daily usage rate from actual consumption, distribution history, or configured parameter.
     */
    public function resolveDailyUsage(Item $item, string $locationType, int $locationId, ?InventoryParameter $param = null): float
    {
        if ($param !== null && $param->usage_source === 'manual' && $param->daily_usage_rate > 0) {
            return round($param->daily_usage_rate, 2);
        }

        $windowDays = max(1, $param?->usage_calc_days ?? 30);
        $since = Carbon::now()->subDays($windowDays);

        if ($locationType === 'unit' || $param?->usage_source === 'consumption') {
            $query = UnitConsumption::query()
                ->where('item_id', $item->id)
                ->where('consumption_date', '>=', $since);

            if ($locationType === 'unit') {
                $query->where('hospital_unit_id', $locationId);
            }

            $consumed = (float) $query->sum('quantity');
            if ($consumed > 0) {
                return round($consumed / $windowDays, 2);
            }
        }

        if ($locationType === 'warehouse') {
            $distributed = (float) InventoryTransactionLine::query()
                ->where('item_id', $item->id)
                ->where('location_type', 'warehouse')
                ->where('location_id', $locationId)
                ->where('qty_out', '>', 0)
                ->whereHas('transaction', function ($query) use ($since): void {
                    $query->where('transaction_type', 'dispatch')
                        ->where('is_reversed', false)
                        ->where('transaction_date', '>=', $since);
                })
                ->sum('qty_out');

            if ($distributed > 0) {
                return round($distributed / $windowDays, 2);
            }
        }

        return round($param?->daily_usage_rate ?? 0.0, 2);
    }

    /**
     * Evaluate hospital unit stock levels and replenishment recommendations.
     *
     * @return array<int, array<string, mixed>>
     */
    public function evaluateUnitReplenishment(HospitalUnit $unit, ?int $defaultWarehouseId = null): array
    {
        $parameters = InventoryParameter::query()
            ->with(['item.baseUnit', 'item.defaultWarehouse'])
            ->where('location_type', 'unit')
            ->where('location_id', $unit->id)
            ->get();

        $mainWarehouse = $defaultWarehouseId !== null
            ? Warehouse::query()->find($defaultWarehouseId)
            : Warehouse::query()->where('warehouse_type', 'main')->first() ?? Warehouse::query()->first();

        $results = [];

        foreach ($parameters as $param) {
            $item = $param->item;
            if ($item === null || ! $item->isActive()) {
                continue;
            }

            $unitStock = $this->stockLedger->getLocationStockSummary($item->id, 'unit', $unit->id);
            $sourceWarehouseId = $item->default_warehouse_id ?? $mainWarehouse?->id;
            $warehouseStock = $sourceWarehouseId !== null
                ? $this->stockLedger->getLocationStockSummary($item->id, 'warehouse', (int) $sourceWarehouseId)
                : ['available_qty' => 0.0];

            $dailyUsage = $this->resolveDailyUsage($item, 'unit', $unit->id, $param);
            $effectiveUnitPosition = round($unitStock['available_qty'] + $unitStock['in_transit_qty'], 2);
            $targetQty = $param->max_stock > 0 ? $param->max_stock : max($param->min_stock * 2, $param->target_stock);
            $recommendedReplenish = $effectiveUnitPosition <= $param->min_stock
                ? max(0.0, round($targetQty - $effectiveUnitPosition, 2))
                : 0.0;

            $status = 'normal';
            if ($unitStock['available_qty'] <= 0) {
                $status = 'out_of_stock';
            } elseif ($effectiveUnitPosition <= $param->min_stock) {
                $status = 'needs_replenishment';
            }

            $results[] = [
                'unit_id' => $unit->id,
                'unit_name' => $unit->unit_name,
                'item_id' => $item->id,
                'item_code' => $item->item_code,
                'item_name' => $item->name,
                'uom' => $item->baseUnit?->name ?? 'Unit',
                'physical_qty' => $unitStock['physical_qty'],
                'available_qty' => $unitStock['available_qty'],
                'in_transit_qty' => $unitStock['in_transit_qty'],
                'min_stock' => $param->min_stock,
                'max_stock' => $targetQty,
                'daily_usage_rate' => $dailyUsage,
                'days_of_supply' => $dailyUsage > 0 ? round($unitStock['available_qty'] / $dailyUsage, 1) : null,
                'recommended_replenish_qty' => $recommendedReplenish,
                'warehouse_id' => $sourceWarehouseId,
                'warehouse_available_qty' => $warehouseStock['available_qty'],
                'can_fulfill_from_warehouse' => $warehouseStock['available_qty'] >= $recommendedReplenish && $recommendedReplenish > 0,
                'status' => $status,
            ];
        }

        return $results;
    }

    /**
     * Synchronize all decision-support alerts across warehouses, units, batches, POs, requisitions, deliveries, and opnames.
     *
     * @return array{created_or_updated: int, auto_resolved: int}
     */
    public function syncAlerts(): array
    {
        $activeKeys = [];
        $upsertedCount = 0;

        // 1. Warehouse Stock, ROP, Critical & Out of Stock Alerts
        $whParams = InventoryParameter::query()
            ->with(['item.baseUnit', 'item.preferredSupplier'])
            ->where('location_type', 'warehouse')
            ->get();

        foreach ($whParams as $param) {
            $warehouse = Warehouse::query()->find($param->location_id);
            $item = $param->item;
            if ($warehouse === null || $item === null || ! $item->isActive()) {
                continue;
            }

            $eval = $this->evaluateWarehouseItem($item, $warehouse, $param);
            if ($eval['stock_status'] === 'normal') {
                continue;
            }

            $alertType = match ($eval['stock_status']) {
                'out_of_stock' => 'out_of_stock',
                'critical' => 'critical_stock',
                default => 'low_stock',
            };

            $priority = match ($eval['stock_status']) {
                'out_of_stock', 'critical' => 'critical',
                default => 'warning',
            };

            $dedupKey = "wh_stock:{$warehouse->id}:{$item->id}";
            $activeKeys[] = $dedupKey;

            $daysText = $eval['days_of_supply'] !== null
                ? "{$eval['days_of_supply']} hari berdasarkan stok tersedia"
                : 'belum tersedia (data konsumsi baru)';

            $otherWarehouseSurplus = $this->findRedistributionSurplus($item->id, $warehouse->id);
            $redistributionHint = $otherWarehouseSurplus !== null
                ? " Alternatif cepat: redistribusi/mutasi dari {$otherWarehouseSurplus['warehouse_name']} (surplus {$otherWarehouseSurplus['surplus_qty']} {$eval['unit_name']})."
                : '';

            $title = match ($alertType) {
                'out_of_stock' => "Out of Stock — {$item->name} ({$warehouse->name})",
                'critical_stock' => "Critical Stock — {$item->name} ({$warehouse->name})",
                default => "Reorder Alert — {$item->name} ({$warehouse->name})",
            };

            $message = sprintf(
                'Stok tersedia: %s %s. Rata-rata penggunaan: %s %s/hari. Lead time pengadaan: %d hari. Safety stock: %s %s. ROP: %s %s. Estimasi persediaan: %s.',
                number_format($eval['available_qty'], 0, ',', '.'),
                $eval['unit_name'],
                number_format($eval['daily_usage_rate'], 1, ',', '.'),
                $eval['unit_name'],
                $eval['lead_time_days'],
                number_format($eval['safety_stock'], 0, ',', '.'),
                $eval['unit_name'],
                number_format($eval['rop'], 0, ',', '.'),
                $eval['unit_name'],
                $daysText,
            );

            $recommendation = sprintf(
                'Mulai proses pengadaan untuk menjaga ketersediaan selama lead time. Usulan jumlah PR: %s %s (berdasarkan target stok %s %s dan posisi persediaan %s %s).%s',
                number_format($eval['recommended_order_qty'], 0, ',', '.'),
                $eval['unit_name'],
                number_format($eval['target_stock'], 0, ',', '.'),
                $eval['unit_name'],
                number_format($eval['inventory_position'], 0, ',', '.'),
                $eval['unit_name'],
                $redistributionHint,
            );

            $this->upsertAlert($dedupKey, [
                'alert_type' => $alertType,
                'priority' => $priority,
                'title' => $title,
                'message' => $message,
                'recommendation' => $recommendation,
                'context_data' => $eval,
                'item_id' => $item->id,
                'location_type' => 'warehouse',
                'location_id' => $warehouse->id,
                'assigned_role' => 'petugas_pengadaan',
            ]);
            $upsertedCount++;
        }

        // 2. Unit Stock & Replenishment Alerts (Skenario B / LG-010)
        $units = HospitalUnit::query()->where('is_active', true)->get();
        foreach ($units as $unit) {
            $unitEvaluations = $this->evaluateUnitReplenishment($unit);
            foreach ($unitEvaluations as $uEval) {
                if ($uEval['status'] === 'normal') {
                    continue;
                }

                $dedupKey = "unit_stock:{$unit->id}:{$uEval['item_id']}";
                $activeKeys[] = $dedupKey;

                $whInfo = $uEval['warehouse_available_qty'] > 0
                    ? "Gudang utama memiliki stok tersedia {$uEval['warehouse_available_qty']} {$uEval['uom']} — siap dipenuhi melalui Replenishment."
                    : 'Stok gudang utama juga terbatas — periksa gudang satelit atau ajukan pengadaan darurat.';

                $this->upsertAlert($dedupKey, [
                    'alert_type' => 'unit_stock_alert',
                    'priority' => $uEval['available_qty'] <= 0 ? 'critical' : 'warning',
                    'title' => "Unit Stock Alert — {$uEval['item_name']} ({$unit->unit_name})",
                    'message' => "Stok {$unit->unit_name}: {$uEval['available_qty']} {$uEval['uom']} (In-Transit: {$uEval['in_transit_qty']}), di bawah batas minimum {$uEval['min_stock']} {$uEval['uom']}.",
                    'recommendation' => "Ajukan replenishment sebesar {$uEval['recommended_replenish_qty']} {$uEval['uom']} untuk mencapai stok target {$uEval['max_stock']} {$uEval['uom']}. {$whInfo}",
                    'context_data' => $uEval,
                    'item_id' => $uEval['item_id'],
                    'location_type' => 'unit',
                    'location_id' => $unit->id,
                    'assigned_role' => 'petugas_gudang',
                ]);
                $upsertedCount++;
            }
        }

        // 3. Batch & Expiry Monitoring Alerts (Sec 5.11 / LG-011)
        $warningHorizonDays = (int) SystemSetting::getValue('expiry_alert_days', 90);
        $batches = ItemBatch::query()
            ->with(['item.baseUnit', 'balances'])
            ->whereNotNull('expiry_date')
            ->get();

        foreach ($batches as $batch) {
            if ($batch->item === null) {
                continue;
            }

            $remainingTotal = (float) $batch->balances->sum('physical_qty');
            if ($remainingTotal <= 0) {
                continue;
            }

            $daysLeft = $batch->daysUntilExpiry();
            if ($daysLeft === null || $daysLeft > $warningHorizonDays) {
                continue;
            }

            if ($daysLeft < 0 && $batch->status !== 'expired') {
                $batch->update(['status' => 'expired']);
            }

            $dedupKey = "batch_expiry:{$batch->id}";
            $activeKeys[] = $dedupKey;

            $firstBalance = $batch->balances->first(fn (InventoryBalance $b): bool => $b->physical_qty > 0);
            $locType = $firstBalance?->location_type ?? 'warehouse';
            $locId = $firstBalance?->location_id;
            $locName = $locType === 'warehouse'
                ? (Warehouse::query()->find($locId)?->name ?? 'Gudang')
                : (HospitalUnit::query()->find($locId)?->unit_name ?? 'Unit');
            $uom = $batch->item->baseUnit?->name ?? 'Unit';

            if ($daysLeft < 0) {
                $overdueDays = abs($daysLeft);
                $this->upsertAlert($dedupKey, [
                    'alert_type' => 'expired_item',
                    'priority' => 'critical',
                    'title' => "Batch Expired — {$batch->item->name} (Batch {$batch->batch_number})",
                    'message' => "Batch {$batch->batch_number} sejumlah {$remainingTotal} {$uom} di {$locName} telah melewati tanggal kedaluwarsa ({$batch->expiry_date->format('d M Y')}, lewat {$overdueDays} hari).",
                    'recommendation' => 'Otomatis diblokir dari stok tersedia. Pindahkan fisik barang ke area karantina untuk proses pemusnahan atau retur supplier sesuai SOP.',
                    'context_data' => [
                        'batch_number' => $batch->batch_number,
                        'remaining_qty' => $remainingTotal,
                        'expiry_date' => $batch->expiry_date->format('Y-m-d'),
                        'days_left' => $daysLeft,
                        'location_name' => $locName,
                    ],
                    'item_id' => $batch->item_id,
                    'location_type' => $locType,
                    'location_id' => $locId,
                    'batch_id' => $batch->id,
                    'assigned_role' => 'petugas_gudang',
                ]);
            } else {
                $priority = $daysLeft <= 29 ? 'critical' : ($daysLeft <= 59 ? 'warning' : 'attention');
                $this->upsertAlert($dedupKey, [
                    'alert_type' => 'expiry_warning',
                    'priority' => $priority,
                    'title' => "Expiry Alert — {$batch->item->name} (Batch {$batch->batch_number})",
                    'message' => "Batch: {$batch->batch_number}. Jumlah tersisa: {$remainingTotal} {$uom}. Kedaluwarsa: {$batch->expiry_date->format('d M Y')}. Sisa masa berlaku: {$daysLeft} hari. Lokasi: {$locName}.",
                    'recommendation' => 'Periksa kebutuhan unit pelayanan dan prioritaskan distribusi batch ini terlebih dahulu sesuai urutan FEFO (First Expired, First Out).',
                    'context_data' => [
                        'batch_number' => $batch->batch_number,
                        'remaining_qty' => $remainingTotal,
                        'expiry_date' => $batch->expiry_date->format('Y-m-d'),
                        'days_left' => $daysLeft,
                        'location_name' => $locName,
                    ],
                    'item_id' => $batch->item_id,
                    'location_type' => $locType,
                    'location_id' => $locId,
                    'batch_id' => $batch->id,
                    'assigned_role' => 'petugas_gudang',
                ]);
            }
            $upsertedCount++;
        }

        // 4. Delayed Purchase Orders (LG-016)
        $openPos = PurchaseOrder::query()
            ->with(['supplier', 'warehouse'])
            ->whereIn('status', ['approved', 'ordered', 'partially_received', 'delayed'])
            ->get();

        foreach ($openPos as $po) {
            if (! $po->isDelayed()) {
                continue;
            }

            if ($po->status !== 'delayed' && $po->status !== 'partially_received') {
                $po->update(['status' => 'delayed']);
            }

            $lateDays = (int) $po->expected_date->copy()->startOfDay()->diffInDays(Carbon::today(), false);
            $dedupKey = "delayed_po:{$po->id}";
            $activeKeys[] = $dedupKey;

            $this->upsertAlert($dedupKey, [
                'alert_type' => 'delayed_po',
                'priority' => $lateDays >= 3 ? 'critical' : 'warning',
                'title' => "Delayed PO — {$po->po_no} ({$po->supplier?->name})",
                'message' => "PO {$po->po_no} dari {$po->supplier?->name} melewati estimasi kedatangan ({$po->expected_date->format('d M Y')}, terlambat {$lateDays} hari).",
                'recommendation' => 'Hubungi supplier untuk konfirmasi pengiriman, catat tindak lanjut, atau siapkan opsi pengadaan/redistribusi pengganti.',
                'context_data' => [
                    'po_no' => $po->po_no,
                    'supplier_name' => $po->supplier?->name,
                    'expected_date' => $po->expected_date->format('Y-m-d'),
                    'late_days' => $lateDays,
                ],
                'location_type' => 'warehouse',
                'location_id' => $po->warehouse_id,
                'reference_type' => PurchaseOrder::class,
                'reference_id' => $po->id,
                'assigned_role' => 'petugas_pengadaan',
            ]);
            $upsertedCount++;
        }

        // 5. Pending Requisitions past SLA & Unconfirmed Deliveries & Stock Opname Discrepancies
        $slaHours = (int) SystemSetting::getValue('requisition_sla_hours', 24);
        $overdueReqs = Requisition::query()
            ->with('requestingUnit')
            ->whereIn('status', ['submitted', 'waiting_approval'])
            ->where('request_date', '<=', Carbon::now()->subHours($slaHours))
            ->get();

        foreach ($overdueReqs as $req) {
            $dedupKey = "pending_req:{$req->id}";
            $activeKeys[] = $dedupKey;
            $this->upsertAlert($dedupKey, [
                'alert_type' => 'pending_request',
                'priority' => $req->urgency === 'emergency' ? 'critical' : 'warning',
                'title' => "Permintaan Melewati SLA — {$req->requisition_no}",
                'message' => "Permintaan {$req->requisition_no} dari {$req->requestingUnit?->unit_name} belum diproses lebih dari {$slaHours} jam.",
                'recommendation' => 'Tinjau dan proses persetujuan atau pemenuhan permintaan segera.',
                'location_type' => 'unit',
                'location_id' => $req->requesting_unit_id,
                'reference_type' => Requisition::class,
                'reference_id' => $req->id,
                'assigned_role' => 'kepala_unit',
            ]);
            $upsertedCount++;
        }

        $unconfirmedDeliveries = Delivery::query()
            ->with('hospitalUnit')
            ->where('status', 'in_transit')
            ->where('dispatched_at', '<=', Carbon::now()->subHours(12))
            ->get();

        foreach ($unconfirmedDeliveries as $dlv) {
            $dedupKey = "unconfirmed_dlv:{$dlv->id}";
            $activeKeys[] = $dedupKey;
            $this->upsertAlert($dedupKey, [
                'alert_type' => 'unconfirmed_delivery',
                'priority' => 'attention',
                'title' => "Pengiriman Belum Dikonfirmasi — {$dlv->delivery_no}",
                'message' => "Distribusi {$dlv->delivery_no} ke {$dlv->hospitalUnit?->unit_name} masih berstatus In-Transit dan belum dikonfirmasi penerimaannya.",
                'recommendation' => 'Hubungi petugas unit penerima untuk mengonfirmasi penerimaan barang agar stok unit diperbarui.',
                'location_type' => 'unit',
                'location_id' => $dlv->hospital_unit_id,
                'reference_type' => Delivery::class,
                'reference_id' => $dlv->id,
                'assigned_role' => 'petugas_unit',
            ]);
            $upsertedCount++;
        }

        $discrepancyOpnames = StockOpname::query()
            ->with(['warehouse', 'lines'])
            ->where('status', 'waiting_verification')
            ->get();

        foreach ($discrepancyOpnames as $opname) {
            $diffLines = $opname->lines->filter(fn (StockOpnameLine $l): bool => abs($l->difference_qty) > 0)->count();
            if ($diffLines === 0) {
                continue;
            }

            $dedupKey = "opname_diff:{$opname->id}";
            $activeKeys[] = $dedupKey;
            $this->upsertAlert($dedupKey, [
                'alert_type' => 'stock_discrepancy',
                'priority' => 'warning',
                'title' => "Selisih Stok Opname — {$opname->opname_no} ({$opname->warehouse?->name})",
                'message' => "Terdapat {$diffLines} baris selisih antara stok sistem dan stok fisik pada sesi opname {$opname->opname_no}.",
                'recommendation' => 'Lakukan verifikasi selisih dan setujui dokumen penyesuaian stok (Stock Adjustment) oleh Kepala Logistik.',
                'location_type' => 'warehouse',
                'location_id' => $opname->warehouse_id,
                'reference_type' => StockOpname::class,
                'reference_id' => $opname->id,
                'assigned_role' => 'kepala_logistik',
            ]);
            $upsertedCount++;
        }

        // Auto-resolve stale system alerts whose triggering condition no longer exists
        $autoResolved = InventoryAlert::query()
            ->whereNotNull('dedup_key')
            ->whereNotIn('status', ['resolved'])
            ->when($activeKeys !== [], fn ($q) => $q->whereNotIn('dedup_key', $activeKeys))
            ->update([
                'status' => 'resolved',
                'resolved_at' => Carbon::now(),
                'resolution_notes' => 'Kondisi persediaan/dokumen telah terpenuhi secara otomatis.',
            ]);

        return [
            'created_or_updated' => $upsertedCount,
            'auto_resolved' => $autoResolved,
        ];
    }

    /**
     * Find another active warehouse that holds surplus stock above its ROP + Safety Stock for redistribution (Tahap 3 & Skenario D).
     *
     * @return array{warehouse_id: int, warehouse_name: string, surplus_qty: float}|null
     */
    public function findRedistributionSurplus(int $itemId, int $excludeWarehouseId): ?array
    {
        $item = Item::query()->find($itemId);
        if ($item === null) {
            return null;
        }

        $otherWarehouses = Warehouse::query()
            ->where('is_active', true)
            ->where('id', '!=', $excludeWarehouseId)
            ->get();

        foreach ($otherWarehouses as $other) {
            $eval = $this->evaluateWarehouseItem($item, $other);
            $safeThreshold = max($eval['rop'], $eval['safety_stock']);
            $surplus = round($eval['available_qty'] - $safeThreshold, 2);

            if ($surplus > 0) {
                return [
                    'warehouse_id' => $other->id,
                    'warehouse_name' => $other->name,
                    'surplus_qty' => $surplus,
                ];
            }
        }

        return null;
    }

    /**
     * Compute Phase 3 Analytics & Section 17 KPIs across the logistics system.
     *
     * @return array<string, mixed>
     */
    public function computeKpiAndAnalytics(): array
    {
        $items = Item::query()->with(['category', 'baseUnit'])->where('status', 'active')->get();
        $warehouses = Warehouse::query()->where('is_active', true)->get();

        $totalTrackedPairs = 0;
        $stockoutPairs = 0;
        $totalInventoryValue = 0.0;
        $expiredValue = 0.0;
        $expiredQty = 0.0;

        foreach ($warehouses as $wh) {
            foreach ($items as $item) {
                $param = InventoryParameter::query()
                    ->where('item_id', $item->id)
                    ->where('location_type', 'warehouse')
                    ->where('location_id', $wh->id)
                    ->first();

                $stock = $this->stockLedger->getLocationStockSummary($item->id, 'warehouse', $wh->id);
                $totalInventoryValue += $stock['physical_qty'] * $item->standard_cost;
                $expiredQty += $stock['expired_qty'];
                $expiredValue += $stock['expired_qty'] * $item->standard_cost;

                if ($param !== null) {
                    $totalTrackedPairs++;
                    if ($stock['available_qty'] <= 0) {
                        $stockoutPairs++;
                    }
                }
            }
        }

        $stockoutRate = $totalTrackedPairs > 0
            ? round(($stockoutPairs / $totalTrackedPairs) * 100, 1)
            : 0.0;

        // Fill rate (Section 17: Jumlah unit barang yang dipenuhi / Jumlah unit barang yang diminta * 100%)
        $reqLines = RequisitionLine::query()
            ->whereHas('requisition', fn ($q) => $q->whereIn('status', ['approved', 'processing', 'partially_fulfilled', 'fulfilled', 'received', 'completed']))
            ->get();

        $totalRequestedUnits = (float) $reqLines->sum('requested_qty');
        $totalFulfilledUnits = (float) $reqLines->sum('fulfilled_qty');
        $fillRate = $totalRequestedUnits > 0
            ? round(min(100.0, ($totalFulfilledUnits / $totalRequestedUnits) * 100), 1)
            : 100.0;

        // Average replenishment time in hours (request_date -> delivery received_at)
        $completedDeliveries = Delivery::query()
            ->with('requisition')
            ->whereNotNull('received_at')
            ->get();

        $replenishmentHours = [];
        foreach ($completedDeliveries as $dlv) {
            $start = $dlv->requisition?->request_date ?? $dlv->dispatched_at;
            if ($start !== null && $dlv->received_at !== null) {
                $replenishmentHours[] = max(0.5, round($start->diffInMinutes($dlv->received_at) / 60, 1));
            }
        }
        $avgReplenishmentHours = $replenishmentHours !== []
            ? round(array_sum($replenishmentHours) / count($replenishmentHours), 1)
            : 0.0;

        // Inventory Accuracy from Stock Opname lines
        $opnameLines = StockOpnameLine::query()->get();
        $totalSystemCounted = (float) $opnameLines->sum('system_qty');
        $totalAbsDiff = (float) $opnameLines->sum(fn (StockOpnameLine $l): float => abs($l->difference_qty));
        $inventoryAccuracy = $totalSystemCounted > 0
            ? round(max(0.0, (1 - ($totalAbsDiff / $totalSystemCounted)) * 100), 1)
            : 100.0;

        // Supplier Performance Scorecard (Tahap 3 & Sec 9.1/17)
        $suppliers = Supplier::query()->with(['purchaseOrders.lines', 'purchaseOrders.goodsReceipts'])->where('is_active', true)->get();
        $supplierPerformance = [];
        $totalEvaluatedPos = 0;
        $onTimePos = 0;

        foreach ($suppliers as $supplier) {
            $pos = $supplier->purchaseOrders->whereNotIn('status', ['draft', 'cancelled', 'rejected']);
            $poCount = $pos->count();
            $supplierOnTime = 0;
            $orderedSum = 0.0;
            $receivedSum = 0.0;

            foreach ($pos as $po) {
                $totalEvaluatedPos++;
                $latestReceipt = $po->goodsReceipts->sortByDesc('receipt_date')->first();
                $isOnTime = false;
                if ($latestReceipt !== null && $po->expected_date !== null) {
                    $isOnTime = Carbon::parse($latestReceipt->receipt_date)->startOfDay()->lte($po->expected_date->copy()->startOfDay());
                } elseif (! $po->isDelayed() && in_array($po->status, ['ordered', 'approved'], true)) {
                    $isOnTime = true;
                }

                if ($isOnTime) {
                    $supplierOnTime++;
                    $onTimePos++;
                }

                foreach ($po->lines as $line) {
                    $orderedSum += $line->ordered_qty;
                    $receivedSum += $line->received_qty;
                }
            }

            $supplierPerformance[] = [
                'supplier_id' => $supplier->id,
                'supplier_code' => $supplier->code,
                'supplier_name' => $supplier->name,
                'lead_time_days' => $supplier->lead_time_days,
                'po_count' => $poCount,
                'on_time_rate' => $poCount > 0 ? round(($supplierOnTime / $poCount) * 100, 1) : 100.0,
                'fulfillment_rate' => $orderedSum > 0 ? round(min(100.0, ($receivedSum / $orderedSum) * 100), 1) : 100.0,
            ];
        }

        $overallSupplierOnTime = $totalEvaluatedPos > 0
            ? round(($onTimePos / $totalEvaluatedPos) * 100, 1)
            : 100.0;

        // Slow-Moving & Non-Moving Items (30 days outbound analysis - Tahap 3)
        $since30d = Carbon::now()->subDays(30);
        $slowMovingItems = [];
        $topConsumedItems = [];

        foreach ($items as $item) {
            $outbound30d = (float) InventoryTransactionLine::query()
                ->where('item_id', $item->id)
                ->where('qty_out', '>', 0)
                ->whereHas('transaction', fn ($q) => $q->whereIn('transaction_type', ['dispatch', 'unit_consumption'])->where('is_reversed', false)->where('transaction_date', '>=', $since30d))
                ->sum('qty_out');

            $totalPhysical = (float) InventoryBalance::query()
                ->where('item_id', $item->id)
                ->sum('physical_qty');

            $movementClass = 'fast_moving';
            if ($totalPhysical > 0 && $outbound30d <= 0) {
                $movementClass = 'non_moving';
            } elseif ($totalPhysical > 0 && ($outbound30d / max(1.0, $totalPhysical)) < 0.15) {
                $movementClass = 'slow_moving';
            }

            $row = [
                'item_id' => $item->id,
                'item_code' => $item->item_code,
                'item_name' => $item->name,
                'category_name' => $item->category?->name ?? '-',
                'uom' => $item->baseUnit?->name ?? 'Unit',
                'total_physical_qty' => round($totalPhysical, 2),
                'outbound_30d_qty' => round($outbound30d, 2),
                'stock_value' => round($totalPhysical * $item->standard_cost, 2),
                'movement_class' => $movementClass,
            ];

            if (in_array($movementClass, ['non_moving', 'slow_moving'], true)) {
                $slowMovingItems[] = $row;
            }
            $topConsumedItems[] = $row;
        }

        usort($topConsumedItems, fn (array $a, array $b): int => $b['outbound_30d_qty'] <=> $a['outbound_30d_qty']);

        // Alert response time (triggered_at -> resolved_at or first AlertAction)
        $resolvedAlerts = InventoryAlert::query()->whereNotNull('resolved_at')->get();
        $responseHours = [];
        foreach ($resolvedAlerts as $al) {
            if ($al->triggered_at !== null && $al->resolved_at !== null) {
                $responseHours[] = round($al->triggered_at->diffInMinutes($al->resolved_at) / 60, 1);
            }
        }
        $avgAlertResponseHours = $responseHours !== []
            ? round(array_sum($responseHours) / count($responseHours), 1)
            : 0.0;

        return [
            'kpis' => [
                'stockout_rate' => $stockoutRate,
                'fill_rate' => $fillRate,
                'inventory_accuracy' => $inventoryAccuracy,
                'avg_replenishment_hours' => $avgReplenishmentHours,
                'total_inventory_value' => round($totalInventoryValue, 2),
                'expired_qty' => round($expiredQty, 2),
                'expired_value' => round($expiredValue, 2),
                'supplier_on_time_rate' => $overallSupplierOnTime,
                'slow_moving_count' => count($slowMovingItems),
                'avg_alert_response_hours' => $avgAlertResponseHours,
            ],
            'supplier_performance' => $supplierPerformance,
            'slow_moving_items' => $slowMovingItems,
            'top_consumed_items' => array_slice($topConsumedItems, 0, 8),
        ];
    }

    /**
     * Create or update a deduplicated active alert without spamming duplicates.
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function upsertAlert(string $dedupKey, array $attributes): InventoryAlert
    {
        $existing = InventoryAlert::query()
            ->where('dedup_key', $dedupKey)
            ->whereIn('status', ['new', 'acknowledged', 'in_progress'])
            ->first();

        if ($existing !== null) {
            $existing->update([
                'alert_type' => $attributes['alert_type'],
                'priority' => $attributes['priority'],
                'title' => $attributes['title'],
                'message' => $attributes['message'],
                'recommendation' => $attributes['recommendation'] ?? null,
                'context_data' => $attributes['context_data'] ?? null,
            ]);

            return $existing;
        }

        return InventoryAlert::query()->create(array_merge($attributes, [
            'dedup_key' => $dedupKey,
            'status' => 'new',
            'triggered_at' => Carbon::now(),
        ]));
    }
}
