<?php

namespace App\Http\Controllers;

use App\Models\AlertAction;
use App\Models\DeliveryLine;
use App\Models\GoodsReceiptLine;
use App\Models\HospitalUnit;
use App\Models\InventoryAlert;
use App\Models\InventoryBalance;
use App\Models\Item;
use App\Models\ItemBatch;
use App\Models\ItemCategory;
use App\Models\PurchaseOrder;
use App\Models\Requisition;
use App\Models\StockOpname;
use App\Models\UnitConsumption;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseTransfer;
use App\Services\AuditService;
use App\Services\SmartInventoryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MonitoringAnalyticsController extends Controller
{
    public function __construct(
        public SmartInventoryService $smartInventory,
        public AuditService $auditService,
    ) {}

    public function alerts(Request $request): View
    {
        $this->smartInventory->syncAlerts();

        $statusFilter = $request->string('status')->toString() ?: 'active';
        $typeFilter = $request->string('alert_type')->toString();
        $priorityFilter = $request->string('priority')->toString();

        $query = InventoryAlert::query()
            ->with(['item.baseUnit', 'batch', 'actions.user', 'resolver'])
            ->orderByRaw("CASE priority WHEN 'critical' THEN 1 WHEN 'warning' THEN 2 WHEN 'attention' THEN 3 ELSE 4 END")
            ->orderByDesc('triggered_at');

        if ($statusFilter === 'active') {
            $query->whereIn('status', ['new', 'acknowledged', 'in_progress']);
        } elseif ($statusFilter !== 'all') {
            $query->where('status', $statusFilter);
        }

        if ($typeFilter !== '') {
            $query->where('alert_type', $typeFilter);
        }

        if ($priorityFilter !== '') {
            $query->where('priority', $priorityFilter);
        }

        return view('monitoring.alerts', [
            'alerts' => $query->get(),
            'selectedStatus' => $statusFilter,
            'selectedType' => $typeFilter,
            'selectedPriority' => $priorityFilter,
        ]);
    }

    public function syncAlertsNow(): RedirectResponse
    {
        $result = $this->smartInventory->syncAlerts();

        return redirect()->back()->with('success', "Sinkronisasi Decision Alert selesai: {$result['created_or_updated']} alert aktif dievaluasi, {$result['auto_resolved']} alert otomatis terselesaikan.");
    }

    public function updateAlertStatus(Request $request, InventoryAlert $alert): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(['acknowledged', 'in_progress', 'resolved'])],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        /** @var User $user */
        $user = $request->user();

        $oldStatus = $alert->status;
        $updates = ['status' => $validated['status']];
        if ($validated['status'] === 'resolved') {
            $updates['resolved_at'] = Carbon::now();
            $updates['resolved_by'] = $user->id;
            $updates['resolution_notes'] = $validated['notes'] ?? 'Ditindaklanjuti oleh petugas.';
        }

        $alert->update($updates);

        AlertAction::query()->create([
            'inventory_alert_id' => $alert->id,
            'action' => $validated['status'],
            'user_id' => $user->id,
            'notes' => $validated['notes'] ?? null,
            'action_date' => Carbon::now(),
        ]);

        $this->auditService->record(
            'update_alert_status',
            InventoryAlert::class,
            $alert->id,
            "Menindaklanjuti alert '{$alert->title}' dari {$oldStatus} menjadi {$validated['status']}",
            null,
            ['status' => $oldStatus],
            ['status' => $validated['status']],
            $user,
        );

        return redirect()->back()->with('success', "Status tindak lanjut alert diperbarui menjadi {$validated['status']}.");
    }

    public function batches(Request $request): View
    {
        $tierFilter = $request->string('tier')->toString();

        $batches = ItemBatch::query()
            ->with(['item.baseUnit', 'supplier', 'balances'])
            ->orderBy('expiry_date')
            ->get();

        $warehouses = Warehouse::query()->pluck('name', 'id');
        $units = HospitalUnit::query()->pluck('unit_name', 'id');

        $tierCounts = [
            'expired' => 0,
            'imminent' => 0,
            'near_expiry' => 0,
            'attention' => 0,
            'normal' => 0,
        ];

        $rows = [];
        foreach ($batches as $batch) {
            $tier = $batch->expiryStatus();
            if (isset($tierCounts[$tier])) {
                $tierCounts[$tier]++;
            }

            if ($tierFilter !== '' && $tierFilter !== $tier) {
                continue;
            }

            $locations = [];
            foreach ($batch->balances as $bal) {
                if ($bal->physical_qty <= 0) {
                    continue;
                }
                $locName = $bal->location_type === 'warehouse'
                    ? ($warehouses[$bal->location_id] ?? 'Gudang #'.$bal->location_id)
                    : ($units[$bal->location_id] ?? 'Unit #'.$bal->location_id);
                $locations[] = "{$locName}: {$bal->physical_qty} (Karantina: {$bal->quarantine_qty})";
            }

            $rows[] = [
                'batch' => $batch,
                'days_left' => $batch->daysUntilExpiry(),
                'tier' => $tier,
                'remaining_qty' => round((float) $batch->balances->sum('physical_qty'), 2),
                'quarantine_qty' => round((float) $batch->balances->sum('quarantine_qty'), 2),
                'locations' => $locations,
            ];
        }

        return view('monitoring.batches', [
            'rows' => $rows,
            'tierCounts' => $tierCounts,
            'selectedTier' => $tierFilter,
        ]);
    }

    public function quarantineBatch(Request $request, ItemBatch $batch): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        if (! $user->roleEnum()->canManageWarehouse()) {
            abort(403, 'Hanya petugas gudang/logistik yang dapat memindahkan batch ke status karantina.');
        }

        $batch->update(['status' => $batch->isExpired() ? 'expired' : 'quarantine']);

        foreach ($batch->balances as $balance) {
            if ($balance->physical_qty > 0) {
                $balance->update([
                    'quarantine_qty' => $balance->physical_qty,
                    'reserved_qty' => 0,
                ]);
            }
        }

        $this->auditService->record(
            'quarantine_batch',
            ItemBatch::class,
            $batch->id,
            "Memblokir dan memindahkan Batch {$batch->batch_number} ke status karantina",
            $batch->batch_number,
            null,
            ['status' => $batch->status],
            $user,
        );

        $this->smartInventory->syncAlerts();

        return redirect()->back()->with('success', "Batch {$batch->batch_number} telah dikarantina dan diblokir dari stok tersedia.");
    }

    public function reports(Request $request): View
    {
        $reportType = $request->string('type')->toString() ?: 'stock';
        $dateFrom = $request->string('date_from')->toString() ?: Carbon::now()->subDays(30)->format('Y-m-d');
        $dateTo = $request->string('date_to')->toString() ?: Carbon::now()->format('Y-m-d');
        $warehouseId = $request->integer('warehouse_id') ?: null;
        $categoryId = $request->integer('category_id') ?: null;

        $dataset = $this->buildReportDataset($reportType, $dateFrom, $dateTo, $warehouseId, $categoryId);

        return view('reports.index', [
            'reportType' => $reportType,
            'dateFrom' => $dateFrom,
            'dateTo' => $dateTo,
            'selectedWarehouseId' => $warehouseId,
            'selectedCategoryId' => $categoryId,
            'warehouses' => Warehouse::query()->orderBy('name')->get(),
            'categories' => ItemCategory::query()->orderBy('name')->get(),
            'headers' => $dataset['headers'],
            'rows' => $dataset['rows'],
            'reportTitle' => $dataset['title'],
        ]);
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        $reportType = $request->string('type')->toString() ?: 'stock';
        $dateFrom = $request->string('date_from')->toString() ?: Carbon::now()->subDays(30)->format('Y-m-d');
        $dateTo = $request->string('date_to')->toString() ?: Carbon::now()->format('Y-m-d');
        $warehouseId = $request->integer('warehouse_id') ?: null;
        $categoryId = $request->integer('category_id') ?: null;

        $dataset = $this->buildReportDataset($reportType, $dateFrom, $dateTo, $warehouseId, $categoryId);
        $filename = sprintf('simrs_logistik_%s_%s.csv', $reportType, Carbon::now()->format('Ymd_His'));

        return response()->streamDownload(function () use ($dataset): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $dataset['headers']);
            foreach ($dataset['rows'] as $row) {
                fputcsv($out, $row);
            }
            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function analytics(): View
    {
        $data = $this->smartInventory->computeKpiAndAnalytics();

        return view('analytics.index', $data);
    }

    /**
     * Build tabular headers and rows for any of the operational report types (Bab 9.1).
     *
     * @return array{title: string, headers: array<int, string>, rows: array<int, array<int, scalar|null>>}
     */
    protected function buildReportDataset(
        string $type,
        string $dateFrom,
        string $dateTo,
        ?int $warehouseId,
        ?int $categoryId,
    ): array {
        $canViewPrices = auth()->user()?->roleEnum()->canViewPrices() ?? false;
        $fromDt = Carbon::parse($dateFrom)->startOfDay();
        $toDt = Carbon::parse($dateTo)->endOfDay();

        return match ($type) {
            'inbound' => [
                'title' => 'Laporan Penerimaan Barang Masuk',
                'headers' => ['Tanggal', 'No. GR', 'No. PO', 'Supplier', 'Gudang', 'Barang', 'Batch', 'Diterima', 'Layak', 'Karantina'],
                'rows' => GoodsReceiptLine::query()
                    ->with(['goodsReceipt.purchaseOrder', 'goodsReceipt.supplier', 'goodsReceipt.warehouse', 'item'])
                    ->whereHas('goodsReceipt', fn ($q) => $q->whereBetween('receipt_date', [$fromDt, $toDt])->when($warehouseId, fn ($sq) => $sq->where('warehouse_id', $warehouseId)))
                    ->get()
                    ->map(fn (GoodsReceiptLine $l): array => [
                        $l->goodsReceipt?->receipt_date?->format('Y-m-d H:i'),
                        $l->goodsReceipt?->receipt_no,
                        $l->goodsReceipt?->purchaseOrder?->po_no ?? 'NON-PO',
                        $l->goodsReceipt?->supplier?->name ?? '-',
                        $l->goodsReceipt?->warehouse?->name,
                        $l->item?->name,
                        $l->batch_number ?? '-',
                        $l->received_qty,
                        $l->accepted_qty,
                        $l->quarantine_qty,
                    ])->all(),
            ],
            'outbound' => [
                'title' => 'Laporan Distribusi & Pengeluaran Barang ke Unit',
                'headers' => ['Tanggal Kirim', 'No. Pengiriman', 'Gudang Asal', 'Unit Tujuan', 'Barang', 'Batch', 'Dikirim', 'Diterima Unit', 'Status'],
                'rows' => DeliveryLine::query()
                    ->with(['delivery.warehouse', 'delivery.hospitalUnit', 'item', 'batch'])
                    ->whereHas('delivery', fn ($q) => $q->whereBetween('created_at', [$fromDt, $toDt])->when($warehouseId, fn ($sq) => $sq->where('warehouse_id', $warehouseId)))
                    ->get()
                    ->map(fn (DeliveryLine $l): array => [
                        $l->delivery?->dispatched_at?->format('Y-m-d H:i') ?? $l->created_at?->format('Y-m-d H:i'),
                        $l->delivery?->delivery_no,
                        $l->delivery?->warehouse?->name,
                        $l->delivery?->hospitalUnit?->unit_name,
                        $l->item?->name,
                        $l->batch?->batch_number ?? '-',
                        $l->quantity_sent,
                        $l->quantity_received,
                        $l->delivery?->status,
                    ])->all(),
            ],
            'consumption' => [
                'title' => 'Laporan Penggunaan / Konsumsi Barang per Unit',
                'headers' => ['Tanggal', 'No. Konsumsi', 'Unit Pelayanan', 'Barang', 'Batch', 'Jumlah', 'Keperluan'],
                'rows' => UnitConsumption::query()
                    ->with(['hospitalUnit', 'item', 'batch'])
                    ->whereBetween('consumption_date', [$fromDt, $toDt])
                    ->get()
                    ->map(fn (UnitConsumption $c): array => [
                        $c->consumption_date?->format('Y-m-d H:i'),
                        $c->consumption_no,
                        $c->hospitalUnit?->unit_name,
                        $c->item?->name,
                        $c->batch?->batch_number ?? '-',
                        $c->quantity,
                        $c->activity_purpose,
                    ])->all(),
            ],
            'procurement' => [
                'title' => 'Laporan Pengadaan (Purchase Order & Pemenuhan Supplier)',
                'headers' => $canViewPrices
                    ? ['Tgl PO', 'No. PO', 'Supplier', 'Gudang', 'Estimasi Tiba', 'Status', 'Total Nilai (Rp)']
                    : ['Tgl PO', 'No. PO', 'Supplier', 'Gudang', 'Estimasi Tiba', 'Status'],
                'rows' => PurchaseOrder::query()
                    ->with(['supplier', 'warehouse'])
                    ->whereBetween('order_date', [$fromDt->toDateString(), $toDt->toDateString()])
                    ->get()
                    ->map(fn (PurchaseOrder $po): array => $canViewPrices
                        ? [$po->order_date?->format('Y-m-d'), $po->po_no, $po->supplier?->name, $po->warehouse?->name, $po->expected_date?->format('Y-m-d'), $po->status, $po->total_amount]
                        : [$po->order_date?->format('Y-m-d'), $po->po_no, $po->supplier?->name, $po->warehouse?->name, $po->expected_date?->format('Y-m-d'), $po->status]
                    )->all(),
            ],
            'expiry' => [
                'title' => 'Laporan Batch Mendekati & Melewati Kedaluwarsa',
                'headers' => ['Kode Barang', 'Nama Barang', 'Nomor Batch', 'Tgl Kedaluwarsa', 'Sisa Hari', 'Status Expiry', 'Saldo Fisik'],
                'rows' => ItemBatch::query()
                    ->with(['item', 'balances'])
                    ->whereNotNull('expiry_date')
                    ->orderBy('expiry_date')
                    ->get()
                    ->filter(fn (ItemBatch $b): bool => ($b->daysUntilExpiry() ?? 999) <= 90)
                    ->map(fn (ItemBatch $b): array => [
                        $b->item?->item_code,
                        $b->item?->name,
                        $b->batch_number,
                        $b->expiry_date?->format('Y-m-d'),
                        $b->daysUntilExpiry(),
                        $b->expiryStatus(),
                        round((float) $b->balances->sum('physical_qty'), 2),
                    ])->values()->all(),
            ],
            'opname' => [
                'title' => 'Laporan Selisih Stok Opname',
                'headers' => ['Tgl Opname', 'No. Opname', 'Gudang', 'Barang', 'Stok Sistem', 'Stok Fisik', 'Selisih', 'Status'],
                'rows' => StockOpname::query()
                    ->with(['warehouse', 'lines.item'])
                    ->get()
                    ->flatMap(fn (StockOpname $opn) => $opn->lines->map(fn ($l): array => [
                        $opn->opname_date?->format('Y-m-d'),
                        $opn->opname_no,
                        $opn->warehouse?->name,
                        $l->item?->name,
                        $l->system_qty,
                        $l->physical_qty,
                        $l->difference_qty,
                        $opn->status,
                    ]))->all(),
            ],
            'transfers' => [
                'title' => 'Laporan Mutasi Antar-Gudang',
                'headers' => ['No. Mutasi', 'Gudang Asal', 'Gudang Tujuan', 'Alasan', 'Status', 'Waktu Kirim', 'Waktu Terima'],
                'rows' => WarehouseTransfer::query()
                    ->with(['sourceWarehouse', 'destinationWarehouse'])
                    ->get()
                    ->map(fn (WarehouseTransfer $t): array => [
                        $t->transfer_no,
                        $t->sourceWarehouse?->name,
                        $t->destinationWarehouse?->name,
                        $t->reason,
                        $t->status,
                        $t->sent_at?->format('Y-m-d H:i'),
                        $t->received_at?->format('Y-m-d H:i') ?? '-',
                    ])->all(),
            ],
            'requisitions' => [
                'title' => 'Laporan Permintaan & Pemenuhan Unit',
                'headers' => ['Tanggal', 'No. Permintaan', 'Unit Pemohon', 'Gudang', 'Urgensi', 'Status'],
                'rows' => Requisition::query()
                    ->with(['requestingUnit', 'warehouse'])
                    ->whereBetween('request_date', [$fromDt, $toDt])
                    ->get()
                    ->map(fn (Requisition $r): array => [
                        $r->request_date?->format('Y-m-d H:i'),
                        $r->requisition_no,
                        $r->requestingUnit?->unit_name,
                        $r->warehouse?->name,
                        $r->urgency,
                        $r->status,
                    ])->all(),
            ],
            default => $this->buildStockPositionReport($warehouseId, $categoryId, $canViewPrices),
        };
    }

    /**
     * Build comprehensive stock position report across warehouses and hospital units.
     *
     * @return array{title: string, headers: array<int, string>, rows: array<int, array<int, scalar|null>>}
     */
    protected function buildStockPositionReport(?int $warehouseId, ?int $categoryId, bool $canViewPrices): array
    {
        $warehouses = Warehouse::query()->pluck('name', 'id');
        $units = HospitalUnit::query()->pluck('unit_name', 'id');

        $balances = InventoryBalance::query()
            ->with(['item.category', 'item.baseUnit', 'batch'])
            ->when($warehouseId !== null, fn ($q) => $q->where('location_type', 'warehouse')->where('location_id', $warehouseId))
            ->when($categoryId !== null, fn ($q) => $q->whereHas('item', fn ($iq) => $iq->where('category_id', $categoryId)))
            ->orderBy('location_type')
            ->orderBy('location_id')
            ->get();

        $headers = ['Tipe Lokasi', 'Nama Lokasi', 'Kode Barang', 'Nama Barang', 'Kategori', 'Batch', 'Fisik', 'Dialokasikan', 'In-Transit', 'Karantina', 'Tersedia', 'Satuan'];
        if ($canViewPrices) {
            $headers[] = 'Nilai Fisik (Rp)';
        }

        $rows = [];
        foreach ($balances as $b) {
            if ($b->item === null) {
                continue;
            }
            $locName = $b->location_type === 'warehouse'
                ? ($warehouses[$b->location_id] ?? 'Gudang #'.$b->location_id)
                : ($units[$b->location_id] ?? 'Unit #'.$b->location_id);

            $row = [
                strtoupper($b->location_type),
                $locName,
                $b->item->item_code,
                $b->item->name,
                $b->item->category?->name ?? '-',
                $b->batch?->batch_number ?? '-',
                $b->physical_qty,
                $b->reserved_qty,
                $b->in_transit_qty,
                $b->quarantine_qty,
                $b->availableQty(),
                $b->item->baseUnit?->name ?? 'Unit',
            ];
            if ($canViewPrices) {
                $row[] = round($b->physical_qty * $b->item->standard_cost, 2);
            }
            $rows[] = $row;
        }

        return [
            'title' => 'Laporan Posisi Stok Gudang & Unit Pelayanan',
            'headers' => $headers,
            'rows' => $rows,
        ];
    }
}
