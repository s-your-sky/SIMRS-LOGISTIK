<?php

namespace App\Http\Controllers;

use App\Models\Approval;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptLine;
use App\Models\Item;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderLine;
use App\Models\PurchaseRequisition;
use App\Models\PurchaseRequisitionLine;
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

class ProcurementReceiptController extends Controller
{
    public function __construct(
        public SmartInventoryService $smartInventory,
        public StockLedgerService $stockLedger,
        public AuditService $auditService,
    ) {}

    public function planning(Request $request): View
    {
        $warehouses = Warehouse::query()->where('is_active', true)->orderBy('id')->get();
        $selectedWarehouse = $request->filled('warehouse_id')
            ? $warehouses->firstWhere('id', $request->integer('warehouse_id'))
            : $warehouses->first();

        $items = Item::query()->with(['baseUnit', 'preferredSupplier'])->where('status', 'active')->orderBy('item_code')->get();
        $recommendations = [];

        if ($selectedWarehouse !== null) {
            foreach ($items as $item) {
                $eval = $this->smartInventory->evaluateWarehouseItem($item, $selectedWarehouse);
                $eval['preferred_supplier'] = $item->preferredSupplier?->name ?? '-';
                $eval['standard_cost'] = $item->standard_cost;
                $eval['redistribution'] = $this->smartInventory->findRedistributionSurplus($item->id, $selectedWarehouse->id);
                $recommendations[] = $eval;
            }
        }

        usort($recommendations, fn (array $a, array $b): int => $b['recommended_order_qty'] <=> $a['recommended_order_qty']);

        return view('procurement.planning', [
            'warehouses' => $warehouses,
            'selectedWarehouse' => $selectedWarehouse,
            'recommendations' => $recommendations,
        ]);
    }

    public function generatePrFromRecommendations(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! $user->roleEnum()->canManageProcurement()) {
            abort(403, 'Anda tidak memiliki hak akses perencanaan pengadaan.');
        }

        $validated = $request->validate([
            'warehouse_id' => ['required', 'exists:warehouses,id'],
            'selected_items' => ['required', 'array', 'min:1'],
            'selected_items.*' => ['integer', 'exists:items,id'],
        ]);

        $warehouse = Warehouse::query()->findOrFail($validated['warehouse_id']);

        $pr = DB::transaction(function () use ($validated, $warehouse, $user): PurchaseRequisition {
            $pr = PurchaseRequisition::query()->create([
                'pr_no' => $this->auditService->generateDocumentNumber('PR', 'purchase_requisitions', 'pr_no'),
                'warehouse_id' => $warehouse->id,
                'request_date' => Carbon::today(),
                'priority' => 'high',
                'status' => 'submitted',
                'reason' => "Usulan pengadaan otomatis berdasarkan evaluasi ROP, Lead Time & Safety Stock ({$warehouse->name})",
                'is_auto_recommended' => true,
                'requested_by' => $user->id,
            ]);

            $totalAmount = 0.0;

            foreach ($validated['selected_items'] as $itemId) {
                $item = Item::query()->findOrFail($itemId);
                $eval = $this->smartInventory->evaluateWarehouseItem($item, $warehouse);
                $reqQty = max(1.0, $eval['recommended_order_qty']);
                $lineEst = $reqQty * $item->standard_cost;
                $totalAmount += $lineEst;

                PurchaseRequisitionLine::query()->create([
                    'purchase_requisition_id' => $pr->id,
                    'item_id' => $item->id,
                    'unit_id' => $item->base_unit_id,
                    'current_available_qty' => $eval['available_qty'],
                    'recommended_qty' => $eval['recommended_order_qty'],
                    'requested_qty' => $reqQty,
                    'estimated_unit_price' => $item->standard_cost,
                    'notes' => "ROP: {$eval['rop']}, Inv.Pos: {$eval['inventory_position']}",
                ]);
            }

            $pr->update(['total_estimated_amount' => round($totalAmount, 2)]);

            $this->auditService->record(
                'generate_auto_pr',
                PurchaseRequisition::class,
                $pr->id,
                "Membuat Purchase Requisition {$pr->pr_no} dari rekomendasi Smart Inventory",
                $pr->pr_no,
                null,
                ['total_estimated_amount' => $totalAmount],
                $user,
            );

            return $pr;
        });

        return redirect()->route('procurement.prs')->with('success', "Purchase Requisition {$pr->pr_no} berhasil dibuat dari rekomendasi sistem dan menunggu persetujuan.");
    }

    public function prs(): View
    {
        return view('procurement.prs', [
            'prs' => PurchaseRequisition::query()
                ->with(['warehouse', 'lines.item.baseUnit', 'requester', 'approver'])
                ->orderByDesc('id')
                ->get(),
            'warehouses' => Warehouse::query()->where('is_active', true)->orderBy('name')->get(),
            'items' => Item::query()->with('baseUnit')->where('status', 'active')->orderBy('name')->get(),
            'suppliers' => Supplier::query()->where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    public function storePr(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'warehouse_id' => ['required', 'exists:warehouses,id'],
            'priority' => ['required', Rule::in(['normal', 'high', 'urgent'])],
            'item_id' => ['required', 'exists:items,id'],
            'requested_qty' => ['required', 'numeric', 'min:0.01'],
            'estimated_unit_price' => ['nullable', 'numeric', 'min:0'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $item = Item::query()->findOrFail($validated['item_id']);
        $warehouse = Warehouse::query()->findOrFail($validated['warehouse_id']);
        $eval = $this->smartInventory->evaluateWarehouseItem($item, $warehouse);
        $unitPrice = (float) ($validated['estimated_unit_price'] ?? $item->standard_cost);

        $pr = DB::transaction(function () use ($validated, $user, $item, $eval, $unitPrice): PurchaseRequisition {
            $total = round($validated['requested_qty'] * $unitPrice, 2);
            $pr = PurchaseRequisition::query()->create([
                'pr_no' => $this->auditService->generateDocumentNumber('PR', 'purchase_requisitions', 'pr_no'),
                'warehouse_id' => $validated['warehouse_id'],
                'request_date' => Carbon::today(),
                'priority' => $validated['priority'],
                'status' => 'submitted',
                'reason' => $validated['reason'],
                'total_estimated_amount' => $total,
                'requested_by' => $user->id,
            ]);

            PurchaseRequisitionLine::query()->create([
                'purchase_requisition_id' => $pr->id,
                'item_id' => $item->id,
                'unit_id' => $item->base_unit_id,
                'current_available_qty' => $eval['available_qty'],
                'recommended_qty' => $eval['recommended_order_qty'],
                'requested_qty' => $validated['requested_qty'],
                'estimated_unit_price' => $unitPrice,
            ]);

            $this->auditService->record('create_pr', PurchaseRequisition::class, $pr->id, "Mengajukan PR {$pr->pr_no}", $pr->pr_no, null, null, $user);

            return $pr;
        });

        return redirect()->route('procurement.prs')->with('success', "Purchase Requisition {$pr->pr_no} berhasil diajukan.");
    }

    public function approvePr(Request $request, PurchaseRequisition $pr): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        if (! $user->roleEnum()->canApproveProcurement()) {
            abort(403, 'Anda tidak memiliki hak akses menyetujui pengadaan.');
        }

        $decision = $request->string('decision')->toString() ?: 'approved';
        $pr->update([
            'status' => $decision,
            'approved_by' => $user->id,
            'approved_at' => Carbon::now(),
            'approval_notes' => $request->string('notes')->toString() ?: null,
        ]);

        foreach ($pr->lines as $line) {
            if ($decision === 'approved' && $line->approved_qty === null) {
                $line->update(['approved_qty' => $line->requested_qty]);
            }
        }

        Approval::query()->create([
            'reference_type' => PurchaseRequisition::class,
            'reference_id' => $pr->id,
            'approver_id' => $user->id,
            'decision' => $decision,
            'approved_at' => Carbon::now(),
        ]);

        $this->auditService->record('decide_pr', PurchaseRequisition::class, $pr->id, "Keputusan PR {$pr->pr_no}: {$decision}", $pr->pr_no, null, ['status' => $decision], $user);

        return redirect()->route('procurement.prs')->with('success', "Status PR {$pr->pr_no} diperbarui menjadi {$decision}.");
    }

    public function pos(): View
    {
        return view('procurement.pos', [
            'pos' => PurchaseOrder::query()
                ->with(['supplier', 'warehouse', 'purchaseRequisition', 'lines.item.baseUnit', 'creator'])
                ->orderByDesc('id')
                ->get(),
            'approvedPrs' => PurchaseRequisition::query()->with('lines.item')->where('status', 'approved')->get(),
            'suppliers' => Supplier::query()->where('is_active', true)->orderBy('name')->get(),
            'warehouses' => Warehouse::query()->where('is_active', true)->orderBy('name')->get(),
            'items' => Item::query()->with('baseUnit')->where('status', 'active')->orderBy('name')->get(),
        ]);
    }

    public function storePo(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'purchase_requisition_id' => ['nullable', 'exists:purchase_requisitions,id'],
            'supplier_id' => ['required', 'exists:suppliers,id'],
            'warehouse_id' => ['required', 'exists:warehouses,id'],
            'expected_date' => ['required', 'date'],
            'item_id' => ['nullable', 'exists:items,id'],
            'ordered_qty' => ['nullable', 'numeric', 'min:0.01'],
            'unit_price' => ['nullable', 'numeric', 'min:0'],
            'payment_terms' => ['nullable', 'string', 'max:120'],
        ]);

        /** @var User $user */
        $user = $request->user();

        $po = DB::transaction(function () use ($validated, $user): PurchaseOrder {
            $po = PurchaseOrder::query()->create([
                'po_no' => $this->auditService->generateDocumentNumber('PO', 'purchase_orders', 'po_no'),
                'purchase_requisition_id' => $validated['purchase_requisition_id'] ?? null,
                'supplier_id' => $validated['supplier_id'],
                'warehouse_id' => $validated['warehouse_id'],
                'order_date' => Carbon::today(),
                'expected_date' => $validated['expected_date'],
                'status' => 'ordered',
                'payment_terms' => $validated['payment_terms'] ?? 'TOP 30 Hari',
                'shipping_address' => 'Instalasi Logistik & Gudang Utama RS',
                'created_by' => $user->id,
                'approved_by' => $user->id,
                'approved_at' => Carbon::now(),
            ]);

            $subtotal = 0.0;

            if (! empty($validated['purchase_requisition_id'])) {
                $pr = PurchaseRequisition::query()->with('lines.item')->findOrFail($validated['purchase_requisition_id']);
                foreach ($pr->lines as $prLine) {
                    $qty = $prLine->approved_qty ?? $prLine->requested_qty;
                    $price = $prLine->estimated_unit_price > 0 ? $prLine->estimated_unit_price : $prLine->item->standard_cost;
                    $lineTotal = round($qty * $price, 2);
                    $subtotal += $lineTotal;

                    PurchaseOrderLine::query()->create([
                        'purchase_order_id' => $po->id,
                        'item_id' => $prLine->item_id,
                        'unit_id' => $prLine->unit_id,
                        'ordered_qty' => $qty,
                        'unit_price' => $price,
                        'line_total' => $lineTotal,
                    ]);
                }
                $pr->update(['status' => 'converted_to_po']);
            } else {
                $item = Item::query()->findOrFail($validated['item_id']);
                $qty = (float) ($validated['ordered_qty'] ?? 1);
                $price = (float) ($validated['unit_price'] ?? $item->standard_cost);
                $subtotal = round($qty * $price, 2);

                PurchaseOrderLine::query()->create([
                    'purchase_order_id' => $po->id,
                    'item_id' => $item->id,
                    'unit_id' => $item->base_unit_id,
                    'ordered_qty' => $qty,
                    'unit_price' => $price,
                    'line_total' => $subtotal,
                ]);
            }

            $tax = round($subtotal * 0.11, 2);
            $po->update([
                'subtotal' => $subtotal,
                'tax_amount' => $tax,
                'total_amount' => round($subtotal + $tax, 2),
            ]);

            $this->auditService->record(
                'create_po',
                PurchaseOrder::class,
                $po->id,
                "Menerbitkan Purchase Order {$po->po_no} kepada supplier ID {$po->supplier_id}",
                $po->po_no,
                null,
                ['total_amount' => $po->total_amount],
                $user,
            );

            return $po;
        });

        $this->smartInventory->syncAlerts();

        return redirect()->route('procurement.pos')->with('success', "Purchase Order {$po->po_no} berhasil diterbitkan (Catatan: stok gudang baru bertambah setelah barang diterima & diverifikasi).");
    }

    public function updatePoFollowup(Request $request, PurchaseOrder $po): RedirectResponse
    {
        $validated = $request->validate([
            'followup_notes' => ['required', 'string', 'max:500'],
        ]);

        $po->update(['followup_notes' => $validated['followup_notes']]);
        $this->auditService->record('followup_po', PurchaseOrder::class, $po->id, "Mencatat tindak lanjut PO {$po->po_no}: {$validated['followup_notes']}", $po->po_no);

        return redirect()->back()->with('success', "Catatan komunikasi/tindak lanjut PO {$po->po_no} tersimpan.");
    }

    public function receipts(): View
    {
        return view('receipts.index', [
            'receipts' => GoodsReceipt::query()
                ->with(['purchaseOrder', 'supplier', 'warehouse', 'lines.item.baseUnit', 'lines.batch', 'receiver', 'verifier'])
                ->orderByDesc('id')
                ->get(),
            'openPos' => PurchaseOrder::query()
                ->with(['supplier', 'warehouse', 'lines.item.baseUnit'])
                ->whereIn('status', ['approved', 'ordered', 'partially_received', 'delayed'])
                ->orderByDesc('id')
                ->get(),
            'suppliers' => Supplier::query()->where('is_active', true)->orderBy('name')->get(),
            'warehouses' => Warehouse::query()->with('locations')->where('is_active', true)->orderBy('name')->get(),
            'items' => Item::query()->with('baseUnit')->where('status', 'active')->orderBy('name')->get(),
        ]);
    }

    public function storeReceipt(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'purchase_order_id' => ['nullable', 'exists:purchase_orders,id'],
            'purchase_order_line_id' => ['nullable', 'exists:purchase_order_lines,id'],
            'supplier_id' => ['nullable', 'exists:suppliers,id'],
            'warehouse_id' => ['required', 'exists:warehouses,id'],
            'delivery_note_no' => ['nullable', 'string', 'max:60'],
            'item_id' => ['required', 'exists:items,id'],
            'received_qty' => ['required', 'numeric', 'min:0.01'],
            'rejected_qty' => ['nullable', 'numeric', 'min:0'],
            'quarantine_qty' => ['nullable', 'numeric', 'min:0'],
            'batch_number' => ['nullable', 'string', 'max:60'],
            'manufacture_date' => ['nullable', 'date'],
            'expiry_date' => ['nullable', 'date'],
            'item_condition' => ['required', Rule::in(['good', 'damaged', 'mismatch'])],
            'inspection_notes' => ['nullable', 'string', 'max:500'],
            'verify_now' => ['nullable', 'boolean'],
        ]);

        /** @var User $user */
        $user = $request->user();

        $receivedQty = (float) $validated['received_qty'];
        $rejectedQty = (float) ($validated['rejected_qty'] ?? 0);
        $quarantineQty = (float) ($validated['quarantine_qty'] ?? 0);
        $acceptedQty = max(0.0, round($receivedQty - $rejectedQty - $quarantineQty, 2));

        $po = ! empty($validated['purchase_order_id'])
            ? PurchaseOrder::query()->with('lines')->find($validated['purchase_order_id'])
            : null;
        $poLine = ! empty($validated['purchase_order_line_id'])
            ? PurchaseOrderLine::query()->find($validated['purchase_order_line_id'])
            : $po?->lines->firstWhere('item_id', (int) $validated['item_id']);

        $item = Item::query()->findOrFail($validated['item_id']);

        try {
            $receipt = DB::transaction(function () use ($validated, $user, $po, $poLine, $item, $receivedQty, $acceptedQty, $rejectedQty, $quarantineQty, $request): GoodsReceipt {
                $receipt = GoodsReceipt::query()->create([
                    'receipt_no' => $this->auditService->generateDocumentNumber('GR', 'goods_receipts', 'receipt_no'),
                    'purchase_order_id' => $po?->id,
                    'is_non_po' => $po === null,
                    'supplier_id' => $po?->supplier_id ?? $validated['supplier_id'],
                    'warehouse_id' => $validated['warehouse_id'],
                    'receipt_date' => Carbon::now(),
                    'delivery_note_no' => $validated['delivery_note_no'] ?? null,
                    'status' => 'draft',
                    'received_by' => $user->id,
                    'inspection_notes' => $validated['inspection_notes'] ?? null,
                ]);

                GoodsReceiptLine::query()->create([
                    'goods_receipt_id' => $receipt->id,
                    'purchase_order_line_id' => $poLine?->id,
                    'item_id' => $item->id,
                    'batch_number' => $validated['batch_number'] ?? null,
                    'manufacture_date' => $validated['manufacture_date'] ?? null,
                    'expiry_date' => $validated['expiry_date'] ?? null,
                    'ordered_qty' => $poLine?->ordered_qty ?? $receivedQty,
                    'received_qty' => $receivedQty,
                    'accepted_qty' => $acceptedQty,
                    'rejected_qty' => $rejectedQty,
                    'quarantine_qty' => $quarantineQty,
                    'unit_price' => $poLine?->unit_price ?? $item->standard_cost,
                    'item_condition' => $validated['item_condition'],
                ]);

                if ($request->boolean('verify_now', true)) {
                    $this->stockLedger->verifyGoodsReceipt($receipt, $user);
                }

                return $receipt;
            });

            $this->smartInventory->syncAlerts();

            return redirect()->route('receipts.index')->with('success', "Penerimaan barang {$receipt->receipt_no} berhasil dicatat dan diverifikasi.");
        } catch (DomainException $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }
    }

    public function verifyReceipt(Request $request, GoodsReceipt $receipt): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        try {
            $this->stockLedger->verifyGoodsReceipt($receipt, $user);
            $this->smartInventory->syncAlerts();

            return redirect()->route('receipts.index')->with('success', "Penerimaan {$receipt->receipt_no} telah diverifikasi dan stok gudang bertambah.");
        } catch (DomainException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }
}
