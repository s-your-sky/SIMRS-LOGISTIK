<?php

namespace App\Http\Controllers;

use App\Models\Delivery;
use App\Models\GoodsReceipt;
use App\Models\HospitalUnit;
use App\Models\InventoryAlert;
use App\Models\InventoryTransactionLine;
use App\Models\Item;
use App\Models\ItemBatch;
use App\Models\ItemCategory;
use App\Models\PurchaseOrder;
use App\Models\Requisition;
use App\Models\Warehouse;
use App\Services\RoleWorkspaceService;
use App\Services\SmartInventoryService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(
        public SmartInventoryService $smartInventory,
        public RoleWorkspaceService $roleWorkspace,
    ) {}

    public function index(Request $request): View
    {
        Cache::remember('smart_alerts_last_sync', 300, function (): bool {
            $this->smartInventory->syncAlerts();

            return true;
        });

        $warehouseId = $request->integer('warehouse_id') ?: null;
        $categoryId = $request->integer('category_id') ?: null;
        $stockFilter = $request->string('stock_status')->toString();

        $warehouses = Warehouse::query()->where('is_active', true)->orderBy('id')->get();
        $units = HospitalUnit::query()->where('is_active', true)->orderBy('unit_name')->get();
        $categories = ItemCategory::query()->where('is_active', true)->orderBy('name')->get();

        $selectedWarehouses = $warehouseId !== null
            ? $warehouses->where('id', $warehouseId)
            : $warehouses;

        $itemsQuery = Item::query()->with(['category', 'baseUnit'])->where('status', 'active');
        if ($categoryId !== null) {
            $itemsQuery->where('category_id', $categoryId);
        }
        $items = $itemsQuery->get();

        $stockCounts = [
            'normal' => 0,
            'reorder_alert' => 0,
            'critical' => 0,
            'out_of_stock' => 0,
        ];
        $evaluations = [];

        foreach ($selectedWarehouses as $wh) {
            foreach ($items as $item) {
                $eval = $this->smartInventory->evaluateWarehouseItem($item, $wh);
                $statusKey = $eval['stock_status'];
                if (isset($stockCounts[$statusKey])) {
                    $stockCounts[$statusKey]++;
                }
                if ($stockFilter === '' || $stockFilter === $statusKey) {
                    $evaluations[] = $eval;
                }
            }
        }

        // Critical hospital units list
        $criticalUnits = [];
        foreach ($units as $unit) {
            $unitRows = $this->smartInventory->evaluateUnitReplenishment($unit, $warehouseId);
            foreach ($unitRows as $uRow) {
                if ($uRow['status'] !== 'normal') {
                    $criticalUnits[] = $uRow;
                }
            }
        }

        $analytics = $this->smartInventory->computeKpiAndAnalytics();

        $nearExpiryCount = ItemBatch::query()
            ->whereNotNull('expiry_date')
            ->get()
            ->filter(function (ItemBatch $b): bool {
                $days = $b->daysUntilExpiry();

                return $days !== null && $days >= 0 && $days <= 90;
            })
            ->count();

        $expiredOrQuarantineCount = ItemBatch::query()
            ->where(function ($q): void {
                $q->whereIn('status', ['expired', 'quarantine'])
                    ->orWhereDate('expiry_date', '<', Carbon::today());
            })
            ->count();

        $activeAlerts = InventoryAlert::query()
            ->with(['item', 'batch'])
            ->whereIn('status', ['new', 'acknowledged', 'in_progress'])
            ->orderByRaw("CASE priority WHEN 'critical' THEN 1 WHEN 'warning' THEN 2 WHEN 'attention' THEN 3 ELSE 4 END")
            ->orderByDesc('triggered_at')
            ->limit(10)
            ->get();

        // Inbound vs outbound movement trend (7d, 30d, or 90d / 3 months)
        $period = $request->string('period')->toString() ?: '90d';
        $movementTrend = [];

        if ($period === '90d') {
            for ($m = 2; $m >= 0; $m--) {
                $monthStart = Carbon::today()->subMonths($m)->startOfMonth();
                $monthEnd = Carbon::today()->subMonths($m)->endOfMonth();
                $inQty = (float) InventoryTransactionLine::query()
                    ->whereHas('transaction', fn ($q) => $q->whereBetween('transaction_date', [$monthStart, $monthEnd])->where('is_reversed', false))
                    ->sum('qty_in');
                $outQty = (float) InventoryTransactionLine::query()
                    ->whereHas('transaction', fn ($q) => $q->whereBetween('transaction_date', [$monthStart, $monthEnd])->where('is_reversed', false))
                    ->sum('qty_out');

                $movementTrend[] = [
                    'label' => $monthStart->format('M Y'),
                    'inbound' => round($inQty, 1),
                    'outbound' => round($outQty, 1),
                ];
            }
        } else {
            $daysCount = $period === '30d' ? 10 : 6;
            for ($i = $daysCount; $i >= 0; $i--) {
                $day = Carbon::today()->subDays($i);
                $inQty = (float) InventoryTransactionLine::query()
                    ->whereHas('transaction', fn ($q) => $q->whereDate('transaction_date', $day)->where('is_reversed', false))
                    ->sum('qty_in');
                $outQty = (float) InventoryTransactionLine::query()
                    ->whereHas('transaction', fn ($q) => $q->whereDate('transaction_date', $day)->where('is_reversed', false))
                    ->sum('qty_out');

                $movementTrend[] = [
                    'label' => $day->format('d M'),
                    'inbound' => round($inQty, 1),
                    'outbound' => round($outQty, 1),
                ];
            }
        }

        // Dana Keluar (3 Bulan Terakhir) untuk tampilan Admin/Manajemen
        $since90d = Carbon::now()->subDays(90);
        $danaKeluarPo = (float) PurchaseOrder::query()
            ->where('order_date', '>=', $since90d->toDateString())
            ->whereNotIn('status', ['cancelled', 'draft'])
            ->sum('total_amount');

        $outLines90d = InventoryTransactionLine::query()
            ->with('item')
            ->where('qty_out', '>', 0)
            ->whereHas('transaction', fn ($q) => $q->where('transaction_date', '>=', $since90d)->where('is_reversed', false))
            ->get();

        $danaKeluarStok = (float) $outLines90d->sum(fn ($l): float => $l->qty_out * ((float) ($l->unit_cost > 0 ? $l->unit_cost : ($l->item?->standard_cost ?? 0))));
        $totalDanaKeluar = round($danaKeluarPo + $danaKeluarStok, 2);

        $flowFilter = $request->string('flow_filter')->toString() ?: 'all';

        $latestDelivery = Delivery::query()
            ->with([
                'requisition.requestingUnit',
                'requisition.warehouse',
                'requisition.requester',
                'requisition.approver',
                'dispatcher',
                'receiver',
                'lines.item.baseUnit',
            ])
            ->orderByDesc('id')
            ->first();

        $flowActivities = InventoryTransactionLine::query()
            ->with(['transaction.creator', 'item.baseUnit', 'batch'])
            ->when($flowFilter === 'inbound', fn ($q) => $q->where('qty_in', '>', 0))
            ->when($flowFilter === 'outbound', fn ($q) => $q->where('qty_out', '>', 0))
            ->when($flowFilter === 'consumption', fn ($q) => $q->whereHas('transaction', fn ($tq) => $tq->where('transaction_type', 'unit_consumption')))
            ->when($flowFilter === 'reversal', fn ($q) => $q->whereHas('transaction', fn ($tq) => $tq->where('transaction_type', 'reversal')->orWhere('is_reversed', true)))
            ->orderByDesc('id')
            ->limit(10)
            ->get();

        $chatChannel = $request->string('chat_channel')->toString() ?: 'all';
        $workspace = $this->roleWorkspace->forUser($request->user(), $chatChannel);

        return view('dashboard.index', [
            'warehouses' => $warehouses,
            'categories' => $categories,
            'selectedWarehouseId' => $warehouseId,
            'selectedCategoryId' => $categoryId,
            'selectedStockStatus' => $stockFilter,
            'flowFilter' => $flowFilter,
            'totalActiveItems' => Item::query()->where('status', 'active')->count(),
            'totalInventoryValue' => $analytics['kpis']['total_inventory_value'],
            'stockCounts' => $stockCounts,
            'pendingApprovalsCount' => Requisition::query()->whereIn('status', ['submitted', 'waiting_approval'])->count(),
            'unfulfilledRequisitionsCount' => Requisition::query()->whereIn('status', ['approved', 'processing', 'partially_fulfilled'])->count(),
            'openPoCount' => PurchaseOrder::query()->whereIn('status', ['approved', 'ordered', 'partially_received', 'delayed'])->count(),
            'unverifiedReceiptsCount' => GoodsReceipt::query()->where('status', 'draft')->count(),
            'inTransitDeliveriesCount' => Delivery::query()->where('status', 'in_transit')->count(),
            'nearExpiryCount' => $nearExpiryCount,
            'expiredOrQuarantineCount' => $expiredOrQuarantineCount,
            'criticalUnits' => $criticalUnits,
            'activeAlerts' => $activeAlerts,
            'evaluations' => array_slice($evaluations, 0, 12),
            'movementTrend' => $movementTrend,
            'kpis' => $analytics['kpis'],
            'latestDelivery' => $latestDelivery,
            'flowActivities' => $flowActivities,
            'warehouseNames' => $warehouses->pluck('name', 'id'),
            'unitNames' => $units->pluck('unit_name', 'id'),
            'workspace' => $workspace,
            'chatChannel' => $chatChannel,
            'period' => $period,
            'danaKeluarPo' => round($danaKeluarPo, 2),
            'danaKeluarStok' => round($danaKeluarStok, 2),
            'totalDanaKeluar' => $totalDanaKeluar,
        ]);
    }
}
