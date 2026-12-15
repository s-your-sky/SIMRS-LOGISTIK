<?php

namespace App\Http\Controllers;

use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptLine;
use App\Models\HospitalUnit;
use App\Models\Item;
use App\Models\PurchaseRequisition;
use App\Models\PurchaseRequisitionLine;
use App\Models\Requisition;
use App\Models\RequisitionLine;
use App\Models\Supplier;
use App\Models\Warehouse;
use App\Services\AuditService;
use App\Services\OllamaService;
use App\Services\StockLedgerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class AiAssistantController extends Controller
{
    public function __construct(
        public OllamaService $ollama,
        public StockLedgerService $stockLedger,
        public AuditService $auditService,
    ) {}

    public function index(Request $request): View
    {
        return view('ai.index', [
            'ollamaStatus' => $this->ollama->status(),
            'preview' => session('ai_preview'),
            'lastPrompt' => session('ai_prompt', ''),
        ]);
    }

    public function parse(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'prompt' => ['required', 'string', 'max:1000'],
        ]);

        $result = $this->ollama->parseCommand($validated['prompt']);

        // Enrich parsed items with DB models
        $resolvedItems = [];
        foreach ($result['payload']['items'] ?? [] as $row) {
            $code = (string) ($row['item_code'] ?? '');
            $item = Item::query()->with('baseUnit')->where('item_code', $code)->first();
            if ($item === null) {
                continue;
            }
            $resolvedItems[] = [
                'item_id' => $item->id,
                'item_code' => $item->item_code,
                'item_name' => $item->name,
                'unit_id' => $item->base_unit_id,
                'unit_name' => $item->baseUnit?->name ?? 'Unit',
                'qty' => max(1, (float) ($row['qty'] ?? 1)),
                'batch_number' => $row['batch_number'] ?? null,
                'standard_cost' => (float) $item->standard_cost,
            ];
        }

        $user = $request->user();
        $isUnitLocked = $user?->hospital_unit_id !== null && ! ($user?->can_access_all_locations ?? false);

        $unit = null;
        if ($isUnitLocked) {
            $unit = HospitalUnit::query()->find($user->hospital_unit_id);
        } elseif (! empty($result['payload']['unit_code'])) {
            $unit = HospitalUnit::query()->where('unit_code', $result['payload']['unit_code'])->first();
        }
        $unit ??= $user?->hospitalUnit ?? HospitalUnit::query()->first();

        $warehouse = Warehouse::query()
            ->where('code', $result['payload']['warehouse_code'] ?? 'GDG-UTM')
            ->first() ?? Warehouse::query()->first();

        $preview = [
            'ok' => $result['ok'],
            'reply' => $result['reply'],
            'action' => $result['action'],
            'unit_id' => $unit?->id,
            'unit_name' => $unit?->unit_name,
            'warehouse_id' => $warehouse?->id,
            'warehouse_name' => $warehouse?->name,
            'urgency' => $result['payload']['urgency'] ?? 'normal',
            'reason' => $result['payload']['reason'] ?? $validated['prompt'],
            'items' => $resolvedItems,
            'stock_snapshot' => $result['stock_snapshot'],
            'error' => $result['error'] ?? null,
        ];

        return redirect()
            ->route('ai.index')
            ->with('ai_preview', $preview)
            ->with('ai_prompt', $validated['prompt']);
    }

    public function chatJson(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'prompt' => ['required', 'string', 'max:1000'],
        ]);

        $result = $this->ollama->parseCommand($validated['prompt']);

        $resolvedItems = [];
        foreach ($result['payload']['items'] ?? [] as $row) {
            $code = (string) ($row['item_code'] ?? '');
            $item = Item::query()->with('baseUnit')->where('item_code', $code)->first();
            if ($item === null) {
                continue;
            }
            $resolvedItems[] = [
                'item_id' => $item->id,
                'item_code' => $item->item_code,
                'item_name' => $item->name,
                'unit_name' => $item->baseUnit?->name ?? 'Unit',
                'qty' => max(1, (float) ($row['qty'] ?? 1)),
                'batch_number' => $row['batch_number'] ?? null,
            ];
        }

        $user = $request->user();
        $isUnitLocked = $user?->hospital_unit_id !== null && ! ($user?->can_access_all_locations ?? false);

        $unit = null;
        if ($isUnitLocked) {
            $unit = HospitalUnit::query()->find($user->hospital_unit_id);
        } elseif (! empty($result['payload']['unit_code'])) {
            $unit = HospitalUnit::query()->where('unit_code', $result['payload']['unit_code'])->first();
        }
        $unit ??= $user?->hospitalUnit ?? HospitalUnit::query()->first();

        $warehouse = Warehouse::query()
            ->where('code', $result['payload']['warehouse_code'] ?? 'GDG-UTM')
            ->first() ?? Warehouse::query()->first();

        $guideMap = [
            'requisition' => route('requisitions.index', ['ai_tour' => 'requisition']),
            'opname' => route('warehouse.opnames', ['ai_tour' => 'opname']),
            'procurement' => route('procurement.planning', ['ai_tour' => 'procurement']),
            'reports' => route('reports.index', ['ai_tour' => 'reports']),
            'prices' => route('master.prices', ['ai_tour' => 'prices']),
            'fraud' => route('monitoring.fraud', ['ai_tour' => 'fraud']),
        ];
        $guideKey = $result['payload']['guide_key'] ?? null;

        return response()->json([
            'ok' => $result['ok'],
            'reply' => $result['reply'],
            'action' => $result['action'],
            'guide_key' => $guideKey,
            'guide_url' => $guideKey ? ($guideMap[$guideKey] ?? null) : null,
            'unit_id' => $unit?->id,
            'unit_name' => $unit?->unit_name,
            'warehouse_id' => $warehouse?->id,
            'warehouse_name' => $warehouse?->name,
            'urgency' => $result['payload']['urgency'] ?? 'normal',
            'reason' => $result['payload']['reason'] ?? $validated['prompt'],
            'items' => $resolvedItems,
        ]);
    }

    public function execute(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'action' => ['required', 'string'],
            'unit_id' => ['nullable', 'exists:hospital_units,id'],
            'warehouse_id' => ['required', 'exists:warehouses,id'],
            'urgency' => ['nullable', 'string'],
            'reason' => ['nullable', 'string', 'max:255'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.item_id' => ['required', 'exists:items,id'],
            'items.*.qty' => ['required', 'numeric', 'min:0.01'],
            'items.*.batch_number' => ['nullable', 'string', 'max:80'],
        ]);

        $user = $request->user();
        $role = $user->roleEnum();
        $action = $validated['action'];

        if ($action === 'create_requisition') {
            abort_unless($role->canOperateUnit() || $role->canApproveProcurement(), 403);

            $isUnitLocked = $user->hospital_unit_id !== null && ! $user->can_access_all_locations;
            $unitId = $isUnitLocked
                ? (int) $user->hospital_unit_id
                : (int) ($validated['unit_id'] ?? $user->hospital_unit_id ?? HospitalUnit::query()->value('id'));
            $reqNo = 'REQ-'.now()->format('Ym').'-'.str_pad((string) (Requisition::query()->count() + 1), 4, '0', STR_PAD_LEFT);

            DB::transaction(function () use ($validated, $user, $unitId, $reqNo): void {
                $req = Requisition::query()->create([
                    'requisition_no' => $reqNo,
                    'requesting_unit_id' => $unitId,
                    'warehouse_id' => $validated['warehouse_id'],
                    'request_type' => 'regular',
                    'request_date' => Carbon::now(),
                    'needed_date' => Carbon::today()->addDay(),
                    'urgency' => in_array($validated['urgency'] ?? '', ['normal', 'high', 'emergency'], true) ? $validated['urgency'] : 'normal',
                    'status' => 'waiting_approval',
                    'reason' => '[Perintah AI] '.($validated['reason'] ?? ''),
                    'is_auto_generated' => true,
                    'requested_by' => $user->id,
                ]);

                foreach ($validated['items'] as $row) {
                    $item = Item::query()->findOrFail($row['item_id']);
                    RequisitionLine::query()->create([
                        'requisition_id' => $req->id,
                        'item_id' => $item->id,
                        'unit_id' => $item->base_unit_id,
                        'requested_qty' => $row['qty'],
                    ]);
                }

                $this->auditService->record('ai_create_requisition', Requisition::class, $req->id, "[Perintah AI] Membuat permintaan {$reqNo} (menunggu ACC)");
            });

            return redirect()->route('requisitions.index')->with('success', "[Perintah AI] Permintaan Unit {$reqNo} berhasil dibuat (menunggu ACC).");
        }

        if ($action === 'create_pr') {
            abort_unless($role->canManageProcurement(), 403);

            $prNo = 'PR-'.now()->format('Ym').'-'.str_pad((string) (PurchaseRequisition::query()->count() + 1), 4, '0', STR_PAD_LEFT);

            DB::transaction(function () use ($validated, $user, $prNo): void {
                $total = 0.0;
                $pr = PurchaseRequisition::query()->create([
                    'pr_no' => $prNo,
                    'warehouse_id' => $validated['warehouse_id'],
                    'request_date' => Carbon::today(),
                    'priority' => ($validated['urgency'] ?? 'normal') === 'emergency' ? 'critical' : 'high',
                    'status' => 'submitted',
                    'reason' => '[Perintah AI] '.($validated['reason'] ?? ''),
                    'total_estimated_amount' => 0,
                    'requested_by' => $user->id,
                ]);

                foreach ($validated['items'] as $row) {
                    $item = Item::query()->findOrFail($row['item_id']);
                    $lineTotal = (float) $row['qty'] * (float) $item->standard_cost;
                    $total += $lineTotal;
                    PurchaseRequisitionLine::query()->create([
                        'purchase_requisition_id' => $pr->id,
                        'item_id' => $item->id,
                        'unit_id' => $item->base_unit_id,
                        'current_available_qty' => $this->stockLedger->getLocationStockSummary($item->id, 'warehouse', (int) $validated['warehouse_id'])['available_qty'],
                        'recommended_qty' => $row['qty'],
                        'requested_qty' => $row['qty'],
                        'estimated_unit_price' => $item->standard_cost,
                    ]);
                }

                $pr->update(['total_estimated_amount' => $total]);
                $this->auditService->record('ai_create_pr', PurchaseRequisition::class, $pr->id, "[Perintah AI] Membuat PR {$prNo} (menunggu ACC)");
            });

            return redirect()->route('procurement.prs')->with('success', "[Perintah AI] Purchase Requisition {$prNo} berhasil dibuat (menunggu ACC).");
        }

        if ($action === 'record_consumption') {
            abort_unless($role->canOperateUnit(), 403);

            $isUnitLocked = $user->hospital_unit_id !== null && ! $user->can_access_all_locations;
            $unitId = $isUnitLocked
                ? (int) $user->hospital_unit_id
                : (int) ($validated['unit_id'] ?? $user->hospital_unit_id ?? HospitalUnit::query()->value('id'));
            $unit = HospitalUnit::query()->findOrFail($unitId);

            try {
                foreach ($validated['items'] as $row) {
                    $item = Item::query()->findOrFail($row['item_id']);
                    $this->stockLedger->recordUnitConsumption(
                        $unit,
                        $item,
                        (float) $row['qty'],
                        null,
                        '[Perintah AI] '.($validated['reason'] ?? ''),
                        $user
                    );
                }
            } catch (\DomainException $e) {
                return redirect()->back()->with('error', $e->getMessage());
            }

            return redirect()->route('unit-stocks.consumptions')->with('success', '[Perintah AI] Pemakaian stok unit berhasil dicatat.');
        }

        if ($action === 'create_receipt_draft') {
            abort_unless($role->canManageWarehouse(), 403);

            $grNo = 'GR-'.now()->format('Ym').'-'.str_pad((string) (GoodsReceipt::query()->count() + 1), 4, '0', STR_PAD_LEFT);
            $supplierId = Supplier::query()->value('id');

            DB::transaction(function () use ($validated, $user, $grNo, $supplierId): void {
                $gr = GoodsReceipt::query()->create([
                    'receipt_no' => $grNo,
                    'is_non_po' => true,
                    'supplier_id' => $supplierId,
                    'warehouse_id' => $validated['warehouse_id'],
                    'receipt_date' => Carbon::now(),
                    'delivery_note_no' => 'AI-DRAFT',
                    'status' => 'draft',
                    'received_by' => $user->id,
                ]);

                foreach ($validated['items'] as $row) {
                    $item = Item::query()->findOrFail($row['item_id']);
                    GoodsReceiptLine::query()->create([
                        'goods_receipt_id' => $gr->id,
                        'item_id' => $item->id,
                        'received_qty' => $row['qty'],
                        'accepted_qty' => $row['qty'],
                        'batch_number' => $row['batch_number'] ?: 'BATCH-'.now()->format('Ymd'),
                        'unit_price' => $item->standard_cost,
                        'item_condition' => 'good',
                    ]);
                }

                $this->auditService->record('ai_create_gr_draft', GoodsReceipt::class, $gr->id, "[Perintah AI] Membuat draft penerimaan {$grNo}");
            });

            return redirect()->route('receipts.index')->with('success', "[Perintah AI] Draft Penerimaan {$grNo} berhasil dibuat (siap verifikasi gudang).");
        }

        return redirect()->route('ai.index')->with('info', 'Mode cek stok selesai.');
    }
}
