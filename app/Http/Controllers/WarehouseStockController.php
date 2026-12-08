<?php

namespace App\Http\Controllers;

use App\Models\HospitalUnit;
use App\Models\InventoryBalance;
use App\Models\InventoryTransaction;
use App\Models\InventoryTransactionLine;
use App\Models\Item;
use App\Models\StockAdjustment;
use App\Models\StockAdjustmentLine;
use App\Models\StockOpname;
use App\Models\StockOpnameLine;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseTransfer;
use App\Models\WarehouseTransferLine;
use App\Services\AuditService;
use App\Services\SmartInventoryService;
use App\Services\StockLedgerService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class WarehouseStockController extends Controller
{
    public function __construct(
        public StockLedgerService $stockLedger,
        public SmartInventoryService $smartInventory,
        public AuditService $auditService,
    ) {}

    public function stocks(Request $request): View
    {
        $warehouses = Warehouse::query()->where('is_active', true)->orderBy('id')->get();
        $selectedWarehouse = $request->filled('warehouse_id')
            ? $warehouses->firstWhere('id', $request->integer('warehouse_id'))
            : $warehouses->first();

        $items = Item::query()->with(['category', 'baseUnit'])->where('status', 'active')->orderBy('item_code')->get();
        $stockRows = [];
        $batchBreakdown = [];

        if ($selectedWarehouse !== null) {
            foreach ($items as $item) {
                $stockRows[] = $this->smartInventory->evaluateWarehouseItem($item, $selectedWarehouse);
            }

            $batchBreakdown = InventoryBalance::query()
                ->with(['item.baseUnit', 'batch', 'warehouseLocation'])
                ->where('location_type', 'warehouse')
                ->where('location_id', $selectedWarehouse->id)
                ->where(function ($q): void {
                    $q->where('physical_qty', '>', 0)->orWhere('in_transit_qty', '>', 0);
                })
                ->orderBy('item_id')
                ->get();
        }

        return view('warehouse.stocks', [
            'warehouses' => $warehouses,
            'selectedWarehouse' => $selectedWarehouse,
            'stockRows' => $stockRows,
            'batchBreakdown' => $batchBreakdown,
        ]);
    }

    public function stockCards(Request $request): View
    {
        $query = InventoryTransactionLine::query()
            ->with(['transaction.creator', 'transaction.reversalOf', 'item.baseUnit', 'batch', 'unit'])
            ->orderByDesc('id');

        if ($request->filled('item_id')) {
            $query->where('item_id', $request->integer('item_id'));
        }

        if ($request->filled('location_type')) {
            $query->where('location_type', $request->string('location_type')->toString());
        }

        if ($request->filled('location_id')) {
            $query->where('location_id', $request->integer('location_id'));
        }

        $warehouses = Warehouse::query()->pluck('name', 'id');
        $units = HospitalUnit::query()->pluck('unit_name', 'id');

        return view('warehouse.stock_cards', [
            'lines' => $query->limit(150)->get(),
            'items' => Item::query()->orderBy('name')->get(),
            'warehouses' => $warehouses,
            'units' => $units,
            'selectedItemId' => $request->integer('item_id') ?: null,
            'selectedLocationType' => $request->string('location_type')->toString(),
            'selectedLocationId' => $request->integer('location_id') ?: null,
        ]);
    }

    public function reverseTransaction(Request $request, InventoryTransaction $transaction): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        /** @var User $user */
        $user = $request->user();

        try {
            $rev = $this->stockLedger->reverseTransaction($transaction, $validated['reason'], $user);
            $this->smartInventory->syncAlerts();

            return redirect()->back()->with('success', "Transaksi {$transaction->transaction_no} berhasil dikoreksi melalui transaksi pembalik {$rev->transaction_no}.");
        } catch (DomainException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }

    public function transfers(): View
    {
        return view('warehouse.transfers', [
            'transfers' => WarehouseTransfer::query()
                ->with(['sourceWarehouse', 'destinationWarehouse', 'lines.item.baseUnit', 'lines.batch', 'requester'])
                ->orderByDesc('id')
                ->get(),
            'warehouses' => Warehouse::query()->where('is_active', true)->orderBy('name')->get(),
            'items' => Item::query()->with(['baseUnit', 'batches'])->where('status', 'active')->orderBy('name')->get(),
        ]);
    }

    public function storeTransfer(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'source_warehouse_id' => ['required', 'exists:warehouses,id'],
            'destination_warehouse_id' => ['required', 'exists:warehouses,id', 'different:source_warehouse_id'],
            'item_id' => ['required', 'exists:items,id'],
            'batch_id' => ['nullable', 'exists:item_batches,id'],
            'quantity' => ['required', 'numeric', 'min:0.01'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        /** @var User $user */
        $user = $request->user();

        try {
            $transfer = DB::transaction(function () use ($validated, $user): WarehouseTransfer {
                $transfer = WarehouseTransfer::query()->create([
                    'transfer_no' => $this->auditService->generateDocumentNumber('TRF', 'warehouse_transfers', 'transfer_no'),
                    'source_warehouse_id' => $validated['source_warehouse_id'],
                    'destination_warehouse_id' => $validated['destination_warehouse_id'],
                    'status' => 'approved',
                    'reason' => $validated['reason'],
                    'requested_by' => $user->id,
                    'approved_by' => $user->id,
                ]);

                $batchId = $validated['batch_id'] ?? null;
                if ($batchId === null) {
                    $fefo = $this->stockLedger->suggestFefoBatches((int) $validated['item_id'], (int) $validated['source_warehouse_id'], (float) $validated['quantity']);
                    $batchId = $fefo[0]['batch_id'] ?? null;
                }

                WarehouseTransferLine::query()->create([
                    'warehouse_transfer_id' => $transfer->id,
                    'item_id' => $validated['item_id'],
                    'batch_id' => $batchId,
                    'quantity' => $validated['quantity'],
                ]);

                $this->stockLedger->dispatchWarehouseTransfer($transfer, $user);

                return $transfer;
            });

            $this->smartInventory->syncAlerts();

            return redirect()->route('warehouse.transfers')->with('success', "Mutasi gudang {$transfer->transfer_no} berhasil dikirim (In-Transit) dan menunggu konfirmasi gudang tujuan.");
        } catch (DomainException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }

    public function receiveTransfer(Request $request, WarehouseTransfer $transfer): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        try {
            $this->stockLedger->receiveWarehouseTransfer($transfer, $user);
            $this->smartInventory->syncAlerts();

            return redirect()->route('warehouse.transfers')->with('success', "Penerimaan mutasi {$transfer->transfer_no} berhasil dikonfirmasi dan stok gudang tujuan bertambah.");
        } catch (DomainException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }

    public function opnames(): View
    {
        return view('warehouse.opnames', [
            'opnames' => StockOpname::query()
                ->with(['warehouse', 'lines.item.baseUnit', 'lines.batch', 'counter', 'verifier'])
                ->orderByDesc('id')
                ->get(),
            'adjustments' => StockAdjustment::query()
                ->with(['lines.item.baseUnit', 'lines.batch', 'creator', 'approver', 'stockOpname'])
                ->orderByDesc('id')
                ->limit(25)
                ->get(),
            'warehouses' => Warehouse::query()->where('is_active', true)->orderBy('name')->get(),
            'balances' => InventoryBalance::query()
                ->with(['item.baseUnit', 'batch'])
                ->where('location_type', 'warehouse')
                ->orderBy('location_id')
                ->get(),
        ]);
    }

    public function storeOpname(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'warehouse_id' => ['required', 'exists:warehouses,id'],
            'opname_date' => ['required', 'date'],
            'balance_id' => ['required', 'exists:inventory_balances,id'],
            'physical_qty' => ['required', 'numeric', 'min:0'],
            'reason' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        /** @var User $user */
        $user = $request->user();

        $balance = InventoryBalance::query()->with('item')->findOrFail($validated['balance_id']);
        $systemQty = $balance->physical_qty;
        $physicalQty = round((float) $validated['physical_qty'], 2);
        $diffQty = round($physicalQty - $systemQty, 2);

        $opname = DB::transaction(function () use ($validated, $user, $balance, $systemQty, $physicalQty, $diffQty): StockOpname {
            $opname = StockOpname::query()->create([
                'opname_no' => $this->auditService->generateDocumentNumber('OPN', 'stock_opnames', 'opname_no'),
                'warehouse_id' => $validated['warehouse_id'],
                'opname_date' => $validated['opname_date'],
                'status' => abs($diffQty) > 0 ? 'waiting_verification' : 'approved',
                'counted_by' => $user->id,
                'verified_by' => abs($diffQty) > 0 ? null : $user->id,
                'verified_at' => abs($diffQty) > 0 ? null : Carbon::now(),
                'notes' => $validated['notes'] ?? null,
            ]);

            StockOpnameLine::query()->create([
                'stock_opname_id' => $opname->id,
                'item_id' => $balance->item_id,
                'batch_id' => $balance->batch_id,
                'system_qty' => $systemQty,
                'physical_qty' => $physicalQty,
                'difference_qty' => $diffQty,
                'reason' => $validated['reason'] ?? ($diffQty == 0.0 ? 'Sesuai fisik' : 'Selisih hasil hitung fisik opname'),
            ]);

            if (abs($diffQty) > 0) {
                $adjustment = StockAdjustment::query()->create([
                    'adjustment_no' => $this->auditService->generateDocumentNumber('ADJ', 'stock_adjustments', 'adjustment_no'),
                    'location_type' => 'warehouse',
                    'location_id' => $validated['warehouse_id'],
                    'stock_opname_id' => $opname->id,
                    'adjustment_type' => 'opname',
                    'reason' => $validated['reason'] ?: "Rekonsiliasi selisih Stok Opname {$opname->opname_no}",
                    'approval_status' => 'pending',
                    'created_by' => $user->id,
                ]);

                StockAdjustmentLine::query()->create([
                    'stock_adjustment_id' => $adjustment->id,
                    'item_id' => $balance->item_id,
                    'batch_id' => $balance->batch_id,
                    'qty_before' => $systemQty,
                    'qty_change' => $diffQty,
                    'qty_after' => $physicalQty,
                    'notes' => $validated['reason'] ?? null,
                ]);
            }

            $this->auditService->record(
                'create_stock_opname',
                StockOpname::class,
                $opname->id,
                "Mencatat Stok Opname {$opname->opname_no} untuk {$balance->item->name} (Sistem: {$systemQty}, Fisik: {$physicalQty}, Selisih: {$diffQty})",
                $opname->opname_no,
                null,
                ['difference_qty' => $diffQty],
                $user,
            );

            return $opname;
        });

        $this->smartInventory->syncAlerts();

        $msg = abs($diffQty) > 0
            ? "Stok Opname {$opname->opname_no} tercatat dengan selisih {$diffQty}. Dokumen penyesuaian stok telah dibuat dan menunggu verifikasi/persetujuan Kepala Logistik."
            : "Stok Opname {$opname->opname_no} tercatat cocok (0 selisih).";

        return redirect()->route('warehouse.opnames')->with('success', $msg);
    }

    public function approveAdjustment(Request $request, StockAdjustment $adjustment): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        try {
            $tx = $this->stockLedger->approveStockAdjustment($adjustment, $user, $request->string('approval_notes')->toString() ?: null);
            $this->smartInventory->syncAlerts();

            return redirect()->route('warehouse.opnames')->with('success', "Penyesuaian stok {$adjustment->adjustment_no} telah disetujui dan saldo diperbarui ({$tx->transaction_no}).");
        } catch (DomainException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }
}
