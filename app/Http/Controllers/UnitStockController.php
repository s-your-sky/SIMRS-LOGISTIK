<?php

namespace App\Http\Controllers;

use App\Models\HospitalUnit;
use App\Models\InventoryBalance;
use App\Models\Item;
use App\Models\Requisition;
use App\Models\RequisitionLine;
use App\Models\UnitConsumption;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\AuditService;
use App\Services\SmartInventoryService;
use App\Services\StockLedgerService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class UnitStockController extends Controller
{
    public function __construct(
        public SmartInventoryService $smartInventory,
        public StockLedgerService $stockLedger,
        public AuditService $auditService,
    ) {}

    public function index(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();

        $isUnitLocked = $user->hospital_unit_id !== null && ! $user->can_access_all_locations;
        $units = $isUnitLocked
            ? HospitalUnit::query()->where('id', $user->hospital_unit_id)->get()
            : HospitalUnit::query()->where('is_active', true)->orderBy('unit_name')->get();

        $defaultUnitId = $isUnitLocked
            ? (int) $user->hospital_unit_id
            : ($request->integer('unit_id') ?: ($user->hospital_unit_id ?? $units->first()?->id));
        $selectedUnit = $units->firstWhere('id', $defaultUnitId) ?? $units->first();

        $replenishmentRows = $selectedUnit !== null
            ? $this->smartInventory->evaluateUnitReplenishment($selectedUnit)
            : [];

        $unitBalances = $selectedUnit !== null
            ? InventoryBalance::query()
                ->with(['item.baseUnit', 'batch'])
                ->where('location_type', 'unit')
                ->where('location_id', $selectedUnit->id)
                ->where(function ($q): void {
                    $q->where('physical_qty', '>', 0)->orWhere('in_transit_qty', '>', 0);
                })
                ->get()
            : collect();

        return view('unit_stocks.index', [
            'units' => $units,
            'selectedUnit' => $selectedUnit,
            'replenishmentRows' => $replenishmentRows,
            'unitBalances' => $unitBalances,
            'warehouses' => Warehouse::query()->where('is_active', true)->get(),
        ]);
    }

    public function generateReplenishment(Request $request, HospitalUnit $unit): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! $user->canAccessUnit($unit->id)) {
            abort(403, 'Anda tidak memiliki akses pada unit ini.');
        }

        $evaluations = $this->smartInventory->evaluateUnitReplenishment($unit);
        $neededRows = array_filter($evaluations, fn (array $row): bool => $row['recommended_replenish_qty'] > 0);

        if ($neededRows === []) {
            return redirect()->back()->with('info', "Seluruh stok di {$unit->unit_name} masih berada di atas batas minimum.");
        }

        $firstRow = reset($neededRows);
        $warehouseId = $firstRow['warehouse_id'] ?? Warehouse::query()->where('warehouse_type', 'main')->value('id');

        $requisition = DB::transaction(function () use ($unit, $neededRows, $warehouseId, $user): Requisition {
            $req = Requisition::query()->create([
                'requisition_no' => $this->auditService->generateDocumentNumber('REQ', 'requisitions', 'requisition_no'),
                'requesting_unit_id' => $unit->id,
                'warehouse_id' => $warehouseId,
                'request_type' => 'replenishment',
                'urgency' => 'high',
                'request_date' => Carbon::now(),
                'needed_date' => Carbon::today()->addDay(),
                'status' => 'waiting_approval',
                'reason' => "Auto-Replenishment stok minimum unit {$unit->unit_name}",
                'is_auto_generated' => true,
                'requested_by' => $user->id,
            ]);

            foreach ($neededRows as $row) {
                $item = Item::query()->findOrFail($row['item_id']);
                RequisitionLine::query()->create([
                    'requisition_id' => $req->id,
                    'item_id' => $item->id,
                    'unit_id' => $item->base_unit_id,
                    'requested_qty' => $row['recommended_replenish_qty'],
                    'notes' => "Stok unit saat ini: {$row['available_qty']} (Min: {$row['min_stock']}, Target: {$row['max_stock']})",
                ]);
            }

            $this->auditService->record(
                'create_replenishment_requisition',
                Requisition::class,
                $req->id,
                "Membuat permintaan replenishment otomatis {$req->requisition_no} untuk {$unit->unit_name}",
                $req->requisition_no,
                null,
                ['lines_count' => count($neededRows)],
                $user,
            );

            return $req;
        });

        return redirect()->route('requisitions.index')->with('success', "Permintaan Replenishment {$requisition->requisition_no} untuk {$unit->unit_name} berhasil dibuat dan menunggu persetujuan.");
    }

    public function consumptions(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();

        $isUnitLocked = $user->hospital_unit_id !== null && ! $user->can_access_all_locations;
        $units = $isUnitLocked
            ? HospitalUnit::query()->where('id', $user->hospital_unit_id)->get()
            : HospitalUnit::query()->where('is_active', true)->orderBy('unit_name')->get();

        $selectedUnitId = $isUnitLocked
            ? (int) $user->hospital_unit_id
            : ($request->integer('unit_id') ?: ($user->hospital_unit_id ?? null));

        $consumptionsQuery = UnitConsumption::query()
            ->with(['hospitalUnit', 'item.baseUnit', 'batch', 'recorder'])
            ->orderByDesc('consumption_date');

        if ($selectedUnitId !== null) {
            $consumptionsQuery->where('hospital_unit_id', $selectedUnitId);
        }

        $availableUnitBalances = InventoryBalance::query()
            ->with(['item.baseUnit', 'batch'])
            ->where('location_type', 'unit')
            ->where('physical_qty', '>', 0)
            ->when($selectedUnitId !== null, fn ($q) => $q->where('location_id', $selectedUnitId))
            ->get();

        return view('unit_stocks.consumptions', [
            'units' => $units,
            'unitNames' => $units->pluck('unit_name', 'id'),
            'selectedUnitId' => $selectedUnitId,
            'consumptions' => $consumptionsQuery->limit(100)->get(),
            'availableUnitBalances' => $availableUnitBalances,
        ]);
    }

    public function storeConsumption(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'balance_id' => ['required', 'exists:inventory_balances,id'],
            'quantity' => ['required', 'integer', 'min:1'],
            'activity_purpose' => ['required', 'string', 'max:255'],
        ]);

        /** @var User $user */
        $user = $request->user();

        $balance = InventoryBalance::query()->with('item')->findOrFail($validated['balance_id']);
        if ($balance->location_type !== 'unit') {
            return redirect()->back()->with('error', 'Saldo yang dipilih bukan merupakan stok unit.');
        }

        $unit = HospitalUnit::query()->findOrFail($balance->location_id);
        if (! $user->canAccessUnit($unit->id)) {
            abort(403, 'Anda tidak memiliki akses ke unit ini.');
        }

        try {
            $consumption = $this->stockLedger->recordUnitConsumption(
                $unit,
                $balance->item,
                (float) $validated['quantity'],
                $balance->batch_id,
                $validated['activity_purpose'],
                $user,
            );
            $this->smartInventory->syncAlerts();

            return redirect()->route('unit-stocks.consumptions', ['unit_id' => $unit->id])
                ->with('success', "Pencatatan konsumsi {$consumption->consumption_no} berhasil disimpan dan saldo stok unit diperbarui.");
        } catch (DomainException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }
}
