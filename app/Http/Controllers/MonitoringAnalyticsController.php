<?php

namespace App\Http\Controllers;

use App\Models\AlertAction;
use App\Models\AuditLog;
use App\Models\DeliveryLine;
use App\Models\GoodsReceiptLine;
use App\Models\HospitalUnit;
use App\Models\InventoryAlert;
use App\Models\InventoryBalance;
use App\Models\InventoryTransaction;
use App\Models\InventoryTransactionLine;
use App\Models\Item;
use App\Models\ItemBatch;
use App\Models\ItemCategory;
use App\Models\PurchaseOrder;
use App\Models\Requisition;
use App\Models\StockAdjustment;
use App\Models\StockOpname;
use App\Models\StockOpnameLine;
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

    /**
     * Laporan Keuangan Logistik untuk Manajemen & Atasan (Nilai Aset, Belanja PO, Konsumsi Divisi).
     */
    public function financialReport(Request $request): View
    {
        abort_unless($request->user()?->roleEnum()->canViewPrices() ?? false, 403);

        $from = $request->string('from')->toString() ?: Carbon::now()->startOfMonth()->toDateString();
        $to = $request->string('to')->toString() ?: Carbon::now()->toDateString();
        $fromDt = Carbon::parse($from)->startOfDay();
        $toDt = Carbon::parse($to)->endOfDay();

        $balances = InventoryBalance::query()->with(['item.category', 'item.baseUnit'])->get();
        $warehouseAssetValue = (float) $balances->where('location_type', 'warehouse')->sum(fn ($b) => $b->physical_qty * ($b->item?->standard_cost ?? 0));
        $unitAssetValue = (float) $balances->where('location_type', 'unit')->sum(fn ($b) => $b->physical_qty * ($b->item?->standard_cost ?? 0));

        $poSpend = (float) PurchaseOrder::query()
            ->whereBetween('order_date', [$fromDt->toDateString(), $toDt->toDateString()])
            ->whereNotIn('status', ['cancelled', 'draft'])
            ->sum('total_amount');

        $pos = PurchaseOrder::query()
            ->with(['supplier', 'warehouse'])
            ->whereBetween('order_date', [$fromDt->toDateString(), $toDt->toDateString()])
            ->orderByDesc('order_date')
            ->get();

        $units = HospitalUnit::query()->orderBy('unit_name')->get();
        $divisionFinancials = $units->map(function (HospitalUnit $unit) use ($balances, $fromDt, $toDt): array {
            $unitStockVal = (float) $balances
                ->where('location_type', 'unit')
                ->where('location_id', $unit->id)
                ->sum(fn ($b) => $b->physical_qty * ($b->item?->standard_cost ?? 0));

            $consumptionVal = (float) UnitConsumption::query()
                ->with('item')
                ->where('hospital_unit_id', $unit->id)
                ->whereBetween('consumption_date', [$fromDt, $toDt])
                ->get()
                ->sum(fn ($c) => $c->quantity * ($c->item?->standard_cost ?? 0));

            return [
                'unit_code' => $unit->unit_code,
                'unit_name' => $unit->unit_name,
                'unit_type' => strtoupper($unit->unit_type),
                'stock_value' => round($unitStockVal, 2),
                'consumption_value' => round($consumptionVal, 2),
            ];
        });

        $categoryValuation = ItemCategory::query()->orderBy('name')->get()->map(function (ItemCategory $cat) use ($balances): array {
            $catBalances = $balances->filter(fn ($b) => $b->item?->category_id === $cat->id);
            return [
                'code' => $cat->code,
                'name' => $cat->name,
                'qty' => round((float) $catBalances->sum('physical_qty'), 2),
                'value' => round((float) $catBalances->sum(fn ($b) => $b->physical_qty * ($b->item?->standard_cost ?? 0)), 2),
            ];
        });

        return view('reports.financial', [
            'from' => $from,
            'to' => $to,
            'warehouseAssetValue' => round($warehouseAssetValue, 2),
            'unitAssetValue' => round($unitAssetValue, 2),
            'totalAssetValue' => round($warehouseAssetValue + $unitAssetValue, 2),
            'poSpend' => round($poSpend, 2),
            'pos' => $pos,
            'divisionFinancials' => $divisionFinancials,
            'categoryValuation' => $categoryValuation,
        ]);
    }

    /**
     * Export Laporan Keuangan Logistik ke CSV/Excel untuk Atasan.
     */
    public function exportFinancialCsv(Request $request): StreamedResponse
    {
        abort_unless($request->user()?->roleEnum()->canViewPrices() ?? false, 403);

        $from = $request->string('from')->toString() ?: Carbon::now()->startOfMonth()->toDateString();
        $to = $request->string('to')->toString() ?: Carbon::now()->toDateString();
        $fromDt = Carbon::parse($from)->startOfDay();
        $toDt = Carbon::parse($to)->endOfDay();

        $balances = InventoryBalance::query()->with('item')->get();
        $units = HospitalUnit::query()->orderBy('unit_name')->get();
        $pos = PurchaseOrder::query()
            ->with(['supplier', 'warehouse'])
            ->whereBetween('order_date', [$fromDt->toDateString(), $toDt->toDateString()])
            ->orderByDesc('order_date')
            ->get();

        $filename = 'laporan-keuangan-logistik-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($balances, $units, $pos, $fromDt, $toDt, $from, $to): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['LAPORAN KEUANGAN LOGISTIK SIMRS', "Periode: {$from} s/d {$to}"]);
            fputcsv($out, []);
            fputcsv($out, ['RINGKASAN PER DIVISI / UNIT']);
            fputcsv($out, ['Kode Unit', 'Divisi / Unit', 'Tipe', 'Nilai Stok Saat Ini (Rp)', 'Nilai Pemakaian Periode (Rp)']);

            foreach ($units as $unit) {
                $stockVal = (float) $balances
                    ->where('location_type', 'unit')
                    ->where('location_id', $unit->id)
                    ->sum(fn ($b) => $b->physical_qty * ($b->item?->standard_cost ?? 0));

                $consVal = (float) UnitConsumption::query()
                    ->with('item')
                    ->where('hospital_unit_id', $unit->id)
                    ->whereBetween('consumption_date', [$fromDt, $toDt])
                    ->get()
                    ->sum(fn ($c) => $c->quantity * ($c->item?->standard_cost ?? 0));

                fputcsv($out, [$unit->unit_code, $unit->unit_name, strtoupper($unit->unit_type), round($stockVal, 2), round($consVal, 2)]);
            }

            fputcsv($out, []);
            fputcsv($out, ['DAFTAR PURCHASE ORDER (BELANJA)']);
            fputcsv($out, ['Tgl PO', 'No. PO', 'Supplier', 'Gudang', 'Status', 'Total (Rp)']);
            foreach ($pos as $po) {
                fputcsv($out, [
                    $po->order_date?->format('Y-m-d'),
                    $po->po_no,
                    $po->supplier?->name,
                    $po->warehouse?->name,
                    $po->status,
                    $po->total_amount,
                ]);
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Anti-Fraud & Integritas Stok: Selisih Opname, Reversal, Perubahan Harga, dan Penarikan Stok per User.
     */
    public function fraudMonitor(Request $request): View
    {
        $opnameVariances = StockOpnameLine::query()
            ->with(['stockOpname.warehouse', 'stockOpname.counter', 'item.baseUnit'])
            ->where('difference_qty', '!=', 0)
            ->orderByDesc('id')
            ->limit(25)
            ->get();

        $reversals = InventoryTransaction::query()
            ->with(['creator', 'lines.item'])
            ->where('transaction_type', 'reversal')
            ->orderByDesc('transaction_date')
            ->limit(25)
            ->get();

        $withdrawals = InventoryTransaction::query()
            ->with(['creator', 'lines.item.baseUnit'])
            ->whereIn('transaction_type', ['dispatch', 'issue_to_unit', 'unit_consumption', 'warehouse_transfer_out', 'adjustment_out', 'opname_adjustment'])
            ->orderByDesc('transaction_date')
            ->limit(30)
            ->get();

        $sensitiveAudits = AuditLog::query()
            ->with('user')
            ->whereIn('action', [
                'update_purchase_price',
                'reverse_transaction',
                'approve_adjustment',
                'approve_stock_adjustment',
                'quarantine_batch',
                'create_item',
                'toggle_item_status',
                'update_item_status',
                'update_user_role',
                'update_user_rbac',
            ])
            ->orderByDesc('created_at')
            ->limit(30)
            ->get();

        $adjustments = StockAdjustment::query()
            ->with(['warehouse', 'creator', 'approver'])
            ->orderByDesc('created_at')
            ->limit(20)
            ->get();

        return view('monitoring.fraud', [
            'opnameVariances' => $opnameVariances,
            'reversals' => $reversals,
            'withdrawals' => $withdrawals,
            'sensitiveAudits' => $sensitiveAudits,
            'adjustments' => $adjustments,
        ]);
    }

    /**
     * Export complete Hospital Logistics Flow (Inbound, Distribution, Consumption, Transfers, Reversals) as CSV.
     */
    public function exportFlowCsv(Request $request): StreamedResponse
    {
        $warehouses = Warehouse::query()->pluck('name', 'id');
        $units = HospitalUnit::query()->pluck('unit_name', 'id');
        $flowFilter = $request->string('flow_filter')->toString();

        $lines = InventoryTransactionLine::query()
            ->with(['transaction.creator', 'item.baseUnit', 'batch'])
            ->when($flowFilter === 'inbound', fn ($q) => $q->where('qty_in', '>', 0))
            ->when($flowFilter === 'outbound', fn ($q) => $q->where('qty_out', '>', 0))
            ->when($flowFilter === 'consumption', fn ($q) => $q->whereHas('transaction', fn ($tq) => $tq->where('transaction_type', 'unit_consumption')))
            ->when($flowFilter === 'reversal', fn ($q) => $q->whereHas('transaction', fn ($tq) => $tq->where('transaction_type', 'reversal')->orWhere('is_reversed', true)))
            ->orderByDesc('id')
            ->limit(500)
            ->get();

        $filename = 'laporan-alur-logistik-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($lines, $warehouses, $units): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [
                'Waktu',
                'No. Transaksi',
                'Tipe Alur',
                'Lokasi / Divisi',
                'Kode Barang',
                'Nama Barang',
                'Batch',
                'Qty Masuk',
                'Qty Keluar',
                'Saldo Akhir',
                'Satuan',
                'Petugas / User',
                'Status Ledger',
            ]);

            foreach ($lines as $line) {
                $tx = $line->transaction;
                $locName = $line->location_type === 'warehouse'
                    ? ($warehouses[$line->location_id] ?? 'Gudang #'.$line->location_id)
                    : ($units[$line->location_id] ?? 'Unit #'.$line->location_id);

                fputcsv($out, [
                    $tx?->transaction_date?->format('Y-m-d H:i') ?? $tx?->created_at?->format('Y-m-d H:i'),
                    $tx?->transaction_no,
                    $tx?->transaction_type,
                    $locName,
                    $line->item?->item_code,
                    $line->item?->name,
                    $line->batch?->batch_number ?? '-',
                    $line->qty_in,
                    $line->qty_out,
                    $line->balance_after,
                    $line->item?->baseUnit?->name ?? 'Unit',
                    $tx?->creator?->name ?? 'System',
                    $tx?->is_reversed ? 'REVERSED' : 'LOCKED',
                ]);
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
