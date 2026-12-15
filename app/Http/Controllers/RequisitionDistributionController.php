<?php

namespace App\Http\Controllers;

use App\Models\Approval;
use App\Models\Delivery;
use App\Models\DeliveryLine;
use App\Models\GoodsReceipt;
use App\Models\HospitalUnit;
use App\Models\InventoryBalance;
use App\Models\Item;
use App\Models\PickingOrder;
use App\Models\PickingOrderLine;
use App\Models\Requisition;
use App\Models\RequisitionLine;
use App\Models\ReturnLine;
use App\Models\ReturnOrder;
use App\Models\Supplier;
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
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class RequisitionDistributionController extends Controller
{
    public function __construct(
        public StockLedgerService $stockLedger,
        public SmartInventoryService $smartInventory,
        public AuditService $auditService,
    ) {}

    public function requisitions(Request $request): View
    {
        $statusFilter = $request->string('status')->toString();

        $query = Requisition::query()
            ->with(['requestingUnit', 'warehouse', 'lines.item.baseUnit', 'lines.unit', 'requester', 'approver'])
            ->orderByDesc('id');

        if ($statusFilter !== '') {
            $query->where('status', $statusFilter);
        }

        $requisitions = $query->get();

        // Build stock availability & redistribution context for approved/pending requisitions (Skenario D)
        $availabilityMap = [];
        foreach ($requisitions as $req) {
            foreach ($req->lines as $line) {
                $key = "{$req->warehouse_id}:{$line->item_id}";
                if (! isset($availabilityMap[$key])) {
                    $summary = $this->stockLedger->getLocationStockSummary($line->item_id, 'warehouse', (int) $req->warehouse_id);
                    $surplus = $this->smartInventory->findRedistributionSurplus($line->item_id, (int) $req->warehouse_id);
                    $availabilityMap[$key] = [
                        'available_qty' => $summary['available_qty'],
                        'reserved_qty' => $summary['reserved_qty'],
                        'surplus' => $surplus,
                    ];
                }
            }
        }

        return view('requisitions.index', [
            'requisitions' => $requisitions,
            'availabilityMap' => $availabilityMap,
            'units' => HospitalUnit::query()->where('is_active', true)->orderBy('unit_name')->get(),
            'warehouses' => Warehouse::query()->where('is_active', true)->orderBy('name')->get(),
            'items' => Item::query()->with('baseUnit')->where('status', 'active')->orderBy('name')->get(),
            'selectedStatus' => $statusFilter,
        ]);
    }

    public function storeRequisition(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'requesting_unit_id' => ['nullable', 'exists:hospital_units,id'],
            'warehouse_id' => ['nullable', 'exists:warehouses,id'],
            'urgency' => ['required', Rule::in(['normal', 'high', 'emergency'])],
            'needed_date' => ['nullable', 'date'],
            'reason' => ['nullable', 'string', 'max:500'],
            'item_id' => ['required', 'exists:items,id'],
            'requested_qty' => ['required', 'numeric', 'min:0.01'],
            'submit_mode' => ['nullable', Rule::in(['draft', 'submit'])],
        ]);

        if (in_array($validated['urgency'], ['high', 'emergency'], true) && blank($validated['reason'])) {
            return redirect()->back()->with('error', 'Permintaan mendesak/darurat wajib mencantumkan alasan klinis/operasional.');
        }

        /** @var User $user */
        $user = $request->user();
        $item = Item::query()->findOrFail($validated['item_id']);
        if (! $item->isActive()) {
            return redirect()->back()->with('error', 'Barang tidak aktif tidak dapat diajukan.');
        }

        $isUnitLocked = $user->hospital_unit_id !== null && ! $user->can_access_all_locations;
        $canSelectWarehouse = $user->can_access_all_locations || $user->roleEnum()->canManageWarehouse();

        $unitId = $isUnitLocked
            ? (int) $user->hospital_unit_id
            : (int) ($validated['requesting_unit_id'] ?? $user->hospital_unit_id ?? HospitalUnit::query()->value('id'));

        $warehouseId = $canSelectWarehouse && ! empty($validated['warehouse_id'])
            ? (int) $validated['warehouse_id']
            : (int) ($item->default_warehouse_id ?? Warehouse::query()->where('code', 'GDG-UTM')->value('id') ?? Warehouse::query()->value('id'));

        $status = ($validated['submit_mode'] ?? 'submit') === 'draft' ? 'draft' : 'waiting_approval';

        $requisition = DB::transaction(function () use ($validated, $user, $item, $status, $unitId, $warehouseId): Requisition {
            $req = Requisition::query()->create([
                'requisition_no' => $this->auditService->generateDocumentNumber('REQ', 'requisitions', 'requisition_no'),
                'requesting_unit_id' => $unitId,
                'warehouse_id' => $warehouseId,
                'request_type' => $validated['urgency'] === 'emergency' ? 'urgent' : 'regular',
                'urgency' => $validated['urgency'],
                'request_date' => Carbon::now(),
                'needed_date' => $validated['needed_date'] ?? Carbon::today()->addDay(),
                'status' => $status,
                'reason' => $validated['reason'] ?? null,
                'requested_by' => $user->id,
            ]);

            RequisitionLine::query()->create([
                'requisition_id' => $req->id,
                'item_id' => $item->id,
                'unit_id' => $item->base_unit_id,
                'requested_qty' => $validated['requested_qty'],
            ]);

            $this->auditService->record(
                'create_requisition',
                Requisition::class,
                $req->id,
                "Mengajukan permintaan unit {$req->requisition_no} ({$item->name}: {$validated['requested_qty']})",
                $req->requisition_no,
                null,
                ['status' => $status],
                $user,
            );

            return $req;
        });

        return redirect()->route('requisitions.index')->with('success', "Permintaan {$requisition->requisition_no} berhasil disimpan dengan status {$status}.");
    }

    public function submitRequisition(Request $request, Requisition $requisition): RedirectResponse
    {
        if (! in_array($requisition->status, ['draft', 'revision_requested'], true)) {
            return redirect()->back()->with('error', 'Hanya permintaan draft/revisi yang dapat dikirim untuk persetujuan.');
        }

        $requisition->update(['status' => 'waiting_approval']);
        $this->auditService->record('submit_requisition', Requisition::class, $requisition->id, "Mengirim permintaan {$requisition->requisition_no} untuk persetujuan", $requisition->requisition_no);

        return redirect()->back()->with('success', "Permintaan {$requisition->requisition_no} telah dikirim untuk persetujuan.");
    }

    public function decideRequisition(Request $request, Requisition $requisition): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! $user->roleEnum()->canApproveRequisition()) {
            abort(403, 'Anda tidak memiliki hak akses untuk menyetujui permintaan barang.');
        }

        $validated = $request->validate([
            'decision' => ['required', Rule::in(['approved', 'rejected', 'revision_requested'])],
            'approved_qty' => ['nullable', 'array'],
            'approved_qty.*' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        DB::transaction(function () use ($requisition, $validated, $user): void {
            $requisition->load('lines');

            if ($validated['decision'] === 'approved') {
                foreach ($requisition->lines as $line) {
                    $appQty = isset($validated['approved_qty'][$line->id])
                        ? (float) $validated['approved_qty'][$line->id]
                        : $line->requested_qty;
                    $line->update(['approved_qty' => $appQty]);
                }

                $requisition->update([
                    'status' => 'approved',
                    'approved_by' => $user->id,
                    'approved_at' => Carbon::now(),
                    'approval_notes' => $validated['notes'] ?? null,
                ]);

                $this->stockLedger->allocateForRequisition($requisition->fresh('lines.item'));
            } else {
                $requisition->update([
                    'status' => $validated['decision'],
                    'approved_by' => $user->id,
                    'approved_at' => Carbon::now(),
                    'approval_notes' => $validated['notes'] ?? null,
                ]);
            }

            Approval::query()->create([
                'reference_type' => Requisition::class,
                'reference_id' => $requisition->id,
                'approver_id' => $user->id,
                'decision' => $validated['decision'],
                'notes' => $validated['notes'] ?? null,
                'approved_at' => Carbon::now(),
            ]);

            $this->auditService->record(
                'decide_requisition',
                Requisition::class,
                $requisition->id,
                "Keputusan persetujuan permintaan {$requisition->requisition_no}: {$validated['decision']}",
                $requisition->requisition_no,
                null,
                ['decision' => $validated['decision']],
                $user,
            );
        });

        $this->smartInventory->syncAlerts();

        return redirect()->route('requisitions.index')->with('success', "Keputusan ({$validated['decision']}) untuk permintaan {$requisition->requisition_no} berhasil disimpan.");
    }

    public function cancelRequisition(Request $request, Requisition $requisition): RedirectResponse
    {
        if (in_array($requisition->status, ['completed', 'cancelled'], true)) {
            return redirect()->back()->with('error', 'Permintaan yang sudah selesai tidak dapat dibatalkan.');
        }

        $this->stockLedger->releaseAllocation($requisition);
        $requisition->update(['status' => 'cancelled']);
        $this->auditService->record('cancel_requisition', Requisition::class, $requisition->id, "Membatalkan permintaan {$requisition->requisition_no} dan melepaskan alokasi stok", $requisition->requisition_no);

        return redirect()->back()->with('success', "Permintaan {$requisition->requisition_no} dibatalkan dan alokasi stok telah dilepaskan.");
    }

    public function distributions(): View
    {
        $approvedRequisitions = Requisition::query()
            ->with(['requestingUnit', 'warehouse', 'lines.item.baseUnit'])
            ->whereIn('status', ['approved', 'processing', 'partially_fulfilled'])
            ->orderByDesc('id')
            ->get();

        // Compute FEFO batch suggestions for each open requisition line
        $fefoSuggestions = [];
        $availableBatchesByWarehouseItem = [];

        foreach ($approvedRequisitions as $req) {
            foreach ($req->lines as $line) {
                $remaining = $line->remainingQty();
                if ($remaining <= 0) {
                    continue;
                }
                $fefoSuggestions[$line->id] = $this->stockLedger->suggestFefoBatches(
                    $line->item_id,
                    (int) $req->warehouse_id,
                    $remaining,
                    $line->allocated_qty,
                );

                $whItemKey = "{$req->warehouse_id}:{$line->item_id}";
                if (! isset($availableBatchesByWarehouseItem[$whItemKey])) {
                    $availableBatchesByWarehouseItem[$whItemKey] = InventoryBalance::query()
                        ->with('batch')
                        ->where('location_type', 'warehouse')
                        ->where('location_id', $req->warehouse_id)
                        ->where('item_id', $line->item_id)
                        ->where('physical_qty', '>', 0)
                        ->get();
                }
            }
        }

        $deliveries = Delivery::query()
            ->with(['requisition', 'warehouse', 'hospitalUnit', 'lines.item.baseUnit', 'lines.batch', 'dispatcher', 'receiver'])
            ->orderByDesc('id')
            ->get();

        return view('distributions.index', [
            'approvedRequisitions' => $approvedRequisitions,
            'fefoSuggestions' => $fefoSuggestions,
            'availableBatchesByWarehouseItem' => $availableBatchesByWarehouseItem,
            'deliveries' => $deliveries,
        ]);
    }

    public function pickAndDispatch(Request $request, Requisition $requisition): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! $user->roleEnum()->canManageWarehouse()) {
            abort(403, 'Hanya petugas gudang/logistik yang dapat melakukan picking dan pengeluaran barang.');
        }

        $validated = $request->validate([
            'requisition_line_id' => ['required', 'exists:requisition_lines,id'],
            'batch_id' => ['nullable', 'exists:item_batches,id'],
            'quantity_sent' => ['required', 'numeric', 'min:0.01'],
            'fefo_override_reason' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $reqLine = RequisitionLine::query()->with('item')->findOrFail($validated['requisition_line_id']);
        if ((int) $reqLine->requisition_id !== $requisition->id) {
            abort(422, 'Baris permintaan tidak sesuai.');
        }

        $fefo = $this->stockLedger->suggestFefoBatches(
            $reqLine->item_id,
            (int) $requisition->warehouse_id,
            (float) $validated['quantity_sent'],
            $reqLine->allocated_qty,
        );
        $suggestedBatchId = $fefo[0]['batch_id'] ?? null;
        $chosenBatchId = $validated['batch_id'] ?? $suggestedBatchId;

        if ($suggestedBatchId !== null && $chosenBatchId !== null && (int) $chosenBatchId !== (int) $suggestedBatchId && blank($validated['fefo_override_reason'])) {
            return redirect()->back()->with('error', 'Penyimpangan dari batch saran FEFO wajib disertai alasan operasional.');
        }

        try {
            $delivery = DB::transaction(function () use ($requisition, $reqLine, $validated, $chosenBatchId, $suggestedBatchId, $user): Delivery {
                $picking = PickingOrder::query()->create([
                    'picking_no' => $this->auditService->generateDocumentNumber('PCK', 'picking_orders', 'picking_no'),
                    'requisition_id' => $requisition->id,
                    'warehouse_id' => $requisition->warehouse_id,
                    'status' => 'ready_to_dispatch',
                    'picked_by' => $user->id,
                    'picked_at' => Carbon::now(),
                    'notes' => $validated['notes'] ?? null,
                ]);

                PickingOrderLine::query()->create([
                    'picking_order_id' => $picking->id,
                    'requisition_line_id' => $reqLine->id,
                    'item_id' => $reqLine->item_id,
                    'batch_id' => $chosenBatchId,
                    'suggested_batch_id' => $suggestedBatchId,
                    'fefo_override_reason' => $validated['fefo_override_reason'] ?? null,
                    'quantity' => $validated['quantity_sent'],
                ]);

                $delivery = Delivery::query()->create([
                    'delivery_no' => $this->auditService->generateDocumentNumber('DLV', 'deliveries', 'delivery_no'),
                    'requisition_id' => $requisition->id,
                    'picking_order_id' => $picking->id,
                    'warehouse_id' => $requisition->warehouse_id,
                    'hospital_unit_id' => $requisition->requesting_unit_id,
                    'status' => 'ready_to_dispatch',
                    'notes' => $validated['notes'] ?? null,
                ]);

                DeliveryLine::query()->create([
                    'delivery_id' => $delivery->id,
                    'requisition_line_id' => $reqLine->id,
                    'item_id' => $reqLine->item_id,
                    'batch_id' => $chosenBatchId,
                    'quantity_sent' => $validated['quantity_sent'],
                ]);

                $this->stockLedger->dispatchDelivery($delivery, $user);

                return $delivery;
            });

            $this->smartInventory->syncAlerts();

            return redirect()->route('distributions.index')->with('success', "Picking & Pengeluaran {$delivery->delivery_no} berhasil dikirim (In-Transit). Menunggu konfirmasi penerimaan oleh Unit.");
        } catch (DomainException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }

    public function confirmDelivery(Request $request, Delivery $delivery): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! $user->canAccessUnit((int) $delivery->hospital_unit_id)) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengonfirmasi penerimaan unit ini.');
        }

        $validated = $request->validate([
            'received_qty' => ['nullable', 'array'],
            'received_qty.*' => ['required', 'numeric', 'min:0'],
            'discrepancy_notes' => ['nullable', 'array'],
            'exception_notes' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $this->stockLedger->confirmUnitDelivery(
                $delivery,
                $validated['received_qty'] ?? [],
                $user,
                $validated['discrepancy_notes'] ?? [],
                $validated['exception_notes'] ?? null,
            );
            $this->smartInventory->syncAlerts();

            return redirect()->route('distributions.index')->with('success', "Penerimaan distribusi {$delivery->delivery_no} berhasil dikonfirmasi dan stok unit telah diperbarui.");
        } catch (DomainException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }

    public function returns(Request $request): View
    {
        $typeFilter = $request->string('type')->toString();

        $query = ReturnOrder::query()
            ->with(['hospitalUnit', 'warehouse', 'supplier', 'lines.item.baseUnit', 'lines.batch', 'requester', 'inspector'])
            ->orderByDesc('id');

        if (in_array($typeFilter, ['unit_to_warehouse', 'warehouse_to_supplier'], true)) {
            $query->where('return_type', $typeFilter);
        }

        return view('returns.index', [
            'returns' => $query->get(),
            'units' => HospitalUnit::query()->where('is_active', true)->orderBy('unit_name')->get(),
            'warehouses' => Warehouse::query()->where('is_active', true)->orderBy('name')->get(),
            'suppliers' => Supplier::query()->where('is_active', true)->orderBy('name')->get(),
            'receipts' => GoodsReceipt::query()->where('status', 'verified')->orderByDesc('id')->get(),
            'items' => Item::query()->with(['baseUnit', 'batches'])->where('status', 'active')->orderBy('name')->get(),
            'selectedType' => $typeFilter,
        ]);
    }

    public function storeReturn(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'return_type' => ['required', Rule::in(['unit_to_warehouse', 'warehouse_to_supplier'])],
            'hospital_unit_id' => ['nullable', 'exists:hospital_units,id'],
            'warehouse_id' => ['required', 'exists:warehouses,id'],
            'supplier_id' => ['nullable', 'exists:suppliers,id'],
            'goods_receipt_id' => ['nullable', 'exists:goods_receipts,id'],
            'item_id' => ['required', 'exists:items,id'],
            'batch_id' => ['nullable', 'exists:item_batches,id'],
            'quantity' => ['required', 'numeric', 'min:0.01'],
            'item_condition' => ['required', Rule::in(['good', 'damaged', 'expired', 'wrong_spec'])],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        /** @var User $user */
        $user = $request->user();

        $ret = DB::transaction(function () use ($validated, $user): ReturnOrder {
            $returnOrder = ReturnOrder::query()->create([
                'return_no' => $this->auditService->generateDocumentNumber('RET', 'returns', 'return_no'),
                'return_type' => $validated['return_type'],
                'hospital_unit_id' => $validated['return_type'] === 'unit_to_warehouse' ? $validated['hospital_unit_id'] : null,
                'warehouse_id' => $validated['warehouse_id'],
                'supplier_id' => $validated['return_type'] === 'warehouse_to_supplier' ? $validated['supplier_id'] : null,
                'goods_receipt_id' => $validated['goods_receipt_id'] ?? null,
                'reason' => $validated['reason'],
                'status' => 'submitted',
                'requested_by' => $user->id,
            ]);

            ReturnLine::query()->create([
                'return_id' => $returnOrder->id,
                'item_id' => $validated['item_id'],
                'batch_id' => $validated['batch_id'] ?? null,
                'quantity' => $validated['quantity'],
                'item_condition' => $validated['item_condition'],
                'disposition' => 'pending',
            ]);

            $this->auditService->record(
                'create_return',
                ReturnOrder::class,
                $returnOrder->id,
                "Mengajukan dokumen retur {$returnOrder->return_no} ({$returnOrder->return_type})",
                $returnOrder->return_no,
                null,
                ['status' => 'submitted'],
                $user,
            );

            return $returnOrder;
        });

        return redirect()->route('returns.index')->with('success', "Pengajuan retur {$ret->return_no} tercatat. Barang belum masuk stok tersedia sebelum diperiksa petugas gudang.");
    }

    public function completeReturn(Request $request, ReturnOrder $returnOrder): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! $user->roleEnum()->canManageWarehouse()) {
            abort(403, 'Hanya petugas gudang/logistik yang dapat memeriksa dan menyelesaikan retur.');
        }

        $validated = $request->validate([
            'disposition' => ['required', 'array'],
            'disposition.*' => ['required', Rule::in(['restock', 'quarantine', 'dispose', 'return_supplier'])],
            'inspection_notes' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $this->stockLedger->inspectAndCompleteReturn(
                $returnOrder,
                $validated['disposition'],
                $user,
                $validated['inspection_notes'] ?? null,
            );
            $this->smartInventory->syncAlerts();

            return redirect()->route('returns.index')->with('success', "Pemeriksaan retur {$returnOrder->return_no} selesai dan saldo persediaan diperbarui sesuai keputusan disposisi.");
        } catch (DomainException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }
}
