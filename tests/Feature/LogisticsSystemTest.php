<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Delivery;
use App\Models\GoodsReceipt;
use App\Models\HospitalUnit;
use App\Models\InventoryAlert;
use App\Models\InventoryBalance;
use App\Models\InventoryParameter;
use App\Models\InventoryTransaction;
use App\Models\Item;
use App\Models\ItemBatch;
use App\Models\ItemCategory;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderLine;
use App\Models\Requisition;
use App\Models\StockAdjustment;
use App\Models\StockOpname;
use App\Models\Supplier;
use App\Models\UnitOfMeasure;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\SmartInventoryService;
use App\Services\StockLedgerService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class LogisticsSystemTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    /**
     * LG-001 & LG-017: Admin creates unique master item; unauthorized role is denied (403).
     */
    public function test_lg001_and_lg017_master_item_creation_and_rbac_enforcement(): void
    {
        $admin = User::query()->where('role', UserRole::Admin->value)->firstOrFail();
        $unitStaff = User::query()->where('role', UserRole::PetugasUnit->value)->firstOrFail();
        $category = ItemCategory::query()->firstOrFail();
        $uom = UnitOfMeasure::query()->firstOrFail();

        // LG-017: Unauthorized user denied master creation
        $forbiddenResponse = $this->actingAs($unitStaff)->post(route('master.items.store'), [
            'item_code' => 'TEST-FORBIDDEN',
            'name' => 'Unauthorized Item',
            'category_id' => $category->id,
            'base_unit_id' => $uom->id,
            'status' => 'active',
        ]);
        $forbiddenResponse->assertForbidden();

        // LG-001: Admin creates master item with unique code
        $response = $this->actingAs($admin)->post(route('master.items.store'), [
            'item_code' => 'BMHP-999',
            'name' => 'Spuit Steril 5 ml Luer Lock',
            'category_id' => $category->id,
            'base_unit_id' => $uom->id,
            'has_batch' => '1',
            'has_expiry' => '1',
            'standard_cost' => 25000,
            'status' => 'active',
        ]);

        $response->assertRedirect(route('master.items'));
        $this->assertDatabaseHas('items', [
            'item_code' => 'BMHP-999',
            'name' => 'Spuit Steril 5 ml Luer Lock',
        ]);
    }

    /**
     * LG-002 & LG-003: Partial and full PO goods receipt updates warehouse stock only upon verification.
     */
    public function test_lg002_and_lg003_partial_and_full_po_goods_receipt(): void
    {
        $gudang = User::query()->where('role', UserRole::PetugasGudang->value)->firstOrFail();
        $warehouse = Warehouse::query()->where('code', 'GDG-UTM')->firstOrFail();
        $supplier = Supplier::query()->firstOrFail();
        $item = Item::query()->where('item_code', 'BMHP-001')->firstOrFail();

        /** @var StockLedgerService $ledger */
        $ledger = app(StockLedgerService::class);
        $beforeStock = $ledger->getLocationStockSummary($item->id, 'warehouse', $warehouse->id)['available_qty'];

        $po = PurchaseOrder::query()->create([
            'po_no' => 'PO-TEST-001',
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'order_date' => Carbon::today(),
            'expected_date' => Carbon::today()->addDays(3),
            'status' => 'ordered',
            'total_amount' => 6800000,
            'created_by' => $gudang->id,
        ]);
        $poLine = PurchaseOrderLine::query()->create([
            'purchase_order_id' => $po->id,
            'item_id' => $item->id,
            'unit_id' => $item->base_unit_id,
            'ordered_qty' => 100,
            'received_qty' => 0,
            'unit_price' => 68000,
            'line_total' => 6800000,
        ]);

        // LG-003: Partial receipt of 40 boxes
        $this->actingAs($gudang)->post(route('receipts.store'), [
            'purchase_order_id' => $po->id,
            'purchase_order_line_id' => $poLine->id,
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'item_id' => $item->id,
            'received_qty' => 40,
            'rejected_qty' => 0,
            'quarantine_qty' => 0,
            'batch_number' => 'LOT-PARTIAL-1',
            'expiry_date' => Carbon::today()->addMonths(12)->format('Y-m-d'),
            'item_condition' => 'good',
            'verify_now' => '1',
        ])->assertRedirect(route('receipts.index'));

        $po->refresh();
        $poLine->refresh();
        $this->assertSame('partially_received', $po->status);
        $this->assertEquals(60.0, $poLine->remainingQty());

        $afterPartialStock = $ledger->getLocationStockSummary($item->id, 'warehouse', $warehouse->id)['available_qty'];
        $this->assertEquals($beforeStock + 40.0, $afterPartialStock);

        // LG-002: Remaining 60 boxes received -> PO becomes fully_received
        $this->actingAs($gudang)->post(route('receipts.store'), [
            'purchase_order_id' => $po->id,
            'purchase_order_line_id' => $poLine->id,
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'item_id' => $item->id,
            'received_qty' => 60,
            'batch_number' => 'LOT-PARTIAL-2',
            'expiry_date' => Carbon::today()->addMonths(15)->format('Y-m-d'),
            'item_condition' => 'good',
            'verify_now' => '1',
        ])->assertRedirect(route('receipts.index'));

        $po->refresh();
        $this->assertSame('fully_received', $po->status);
    }

    /**
     * LG-004, LG-005, LG-006, LG-010, LG-011 & LG-016: Smart Inventory ROP, Critical, Unit Stock, Expiry & Delayed PO Alerts.
     */
    public function test_lg004_lg005_lg006_lg010_lg011_lg016_smart_alerts_and_recommendations(): void
    {
        /** @var SmartInventoryService $smart */
        $smart = app(SmartInventoryService::class);
        $warehouse = Warehouse::query()->where('code', 'GDG-UTM')->firstOrFail();
        $gloves = Item::query()->where('item_code', 'BMHP-001')->firstOrFail();

        // LG-004 & LG-006: Gloves at Gudang Utama has 30 box == ROP 30, target 130 -> recommended order = 100
        $eval = $smart->evaluateWarehouseItem($gloves, $warehouse);
        $this->assertSame('reorder_alert', $eval['stock_status']);
        $this->assertEquals(30.0, $eval['rop']);
        $this->assertEquals(100.0, $eval['recommended_order_qty']);
        $this->assertEquals(6.0, $eval['days_of_supply']);

        $this->assertDatabaseHas('inventory_alerts', [
            'alert_type' => 'low_stock',
            'item_id' => $gloves->id,
        ]);

        // LG-005: Apron has 4 pack < safety stock 10 -> critical_stock alert
        $apron = Item::query()->where('item_code', 'BMHP-004')->firstOrFail();
        $this->assertDatabaseHas('inventory_alerts', [
            'alert_type' => 'critical_stock',
            'item_id' => $apron->id,
        ]);

        // LG-010: IGD Masker has 5 box < min_stock 10 -> unit_stock_alert
        $igd = HospitalUnit::query()->where('unit_code', 'UNT-IGD')->firstOrFail();
        $this->assertDatabaseHas('inventory_alerts', [
            'alert_type' => 'unit_stock_alert',
            'location_type' => 'unit',
            'location_id' => $igd->id,
        ]);

        // LG-011: Kasa Steril Batch B001 (exp in 7 days) -> expiry_warning
        $b001 = ItemBatch::query()->where('batch_number', 'B001')->firstOrFail();
        $this->assertDatabaseHas('inventory_alerts', [
            'alert_type' => 'expiry_warning',
            'batch_id' => $b001->id,
        ]);

        // LG-016: Delayed PO alert exists for PO-202612-0001
        $this->assertDatabaseHas('inventory_alerts', [
            'alert_type' => 'delayed_po',
        ]);
    }

    /**
     * LG-007, LG-008, LG-009, LG-012 & LG-013: Requisition, Approval, FEFO Picking, Expired Batch Block, Partial Dispatch & Unit Confirmation.
     */
    public function test_lg007_to_lg013_requisition_fefo_picking_expired_block_and_unit_confirmation(): void
    {
        $unitStaff = User::query()->where('role', UserRole::PetugasUnit->value)->firstOrFail();
        $unitHead = User::query()->where('role', UserRole::KepalaUnit->value)->firstOrFail();
        $gudang = User::query()->where('role', UserRole::PetugasGudang->value)->firstOrFail();

        $igd = HospitalUnit::query()->where('unit_code', 'UNT-IGD')->firstOrFail();
        $warehouse = Warehouse::query()->where('code', 'GDG-UTM')->firstOrFail();
        $gauze = Item::query()->where('item_code', 'BMHP-003')->firstOrFail();

        /** @var StockLedgerService $ledger */
        $ledger = app(StockLedgerService::class);

        // LG-012: FEFO suggests B001 (7 days expiry) ahead of B002 (9 months expiry)
        $fefo = $ledger->suggestFefoBatches($gauze->id, $warehouse->id, 10);
        $this->assertNotEmpty($fefo);
        $this->assertSame('B001', $fefo[0]['batch_number']);

        // LG-007: Unit submits requisition for 10 boxes of Kasa Steril
        $this->actingAs($unitStaff)->post(route('requisitions.store'), [
            'requesting_unit_id' => $igd->id,
            'warehouse_id' => $warehouse->id,
            'urgency' => 'normal',
            'item_id' => $gauze->id,
            'requested_qty' => 10,
            'submit_mode' => 'submit',
        ])->assertRedirect(route('requisitions.index'));

        $req = Requisition::query()->latest('id')->firstOrFail();
        $reqLine = $req->lines()->firstOrFail();
        $this->assertSame('waiting_approval', $req->status);

        // LG-017 check: unitStaff cannot approve requisition
        $this->actingAs($unitStaff)->post(route('requisitions.decide', $req), [
            'decision' => 'approved',
        ])->assertForbidden();

        // Kepala Unit approves requisition
        $this->actingAs($unitHead)->post(route('requisitions.decide', $req), [
            'decision' => 'approved',
            'approved_qty' => [$reqLine->id => 10],
        ])->assertRedirect(route('requisitions.index'));

        $req->refresh();
        $this->assertSame('approved', $req->status);

        // LG-008: Gudang performs partial fulfillment of 6 boxes using FEFO batch B001
        $b001 = ItemBatch::query()->where('batch_number', 'B001')->firstOrFail();
        $this->actingAs($gudang)->post(route('distributions.pick-dispatch', $req), [
            'requisition_line_id' => $reqLine->id,
            'batch_id' => $b001->id,
            'quantity_sent' => 6,
        ])->assertRedirect(route('distributions.index'));

        $req->refresh();
        $reqLine->refresh();
        $this->assertSame('partially_fulfilled', $req->status);
        $this->assertEquals(4.0, $reqLine->remainingQty());

        // Unit stock has 6 in-transit, 0 physical before confirmation
        $igdStockBefore = $ledger->getLocationStockSummary($gauze->id, 'unit', $igd->id);
        $this->assertEquals(6.0, $igdStockBefore['in_transit_qty']);
        $this->assertEquals(0.0, $igdStockBefore['physical_qty']);

        // LG-009: Unit confirms delivery receipt -> unit physical stock increases by 6, in-transit drops to 0
        $delivery = Delivery::query()->where('requisition_id', $req->id)->firstOrFail();
        $dLine = $delivery->lines()->firstOrFail();

        $this->actingAs($unitStaff)->post(route('distributions.confirm', $delivery), [
            'received_qty' => [$dLine->id => 6],
        ])->assertRedirect(route('distributions.index'));

        $igdStockAfter = $ledger->getLocationStockSummary($gauze->id, 'unit', $igd->id);
        $this->assertEquals(0.0, $igdStockAfter['in_transit_qty']);
        $this->assertEquals(6.0, $igdStockAfter['physical_qty']);

        // LG-013: Attempt to distribute expired batch HRB-EXP-2026 is rejected
        $handrub = Item::query()->where('item_code', 'SNT-001')->firstOrFail();
        $expiredBatch = ItemBatch::query()->where('batch_number', 'HRB-EXP-2026')->firstOrFail();

        $reqExp = Requisition::query()->create([
            'requisition_no' => 'REQ-EXP-TEST',
            'requesting_unit_id' => $igd->id,
            'warehouse_id' => $warehouse->id,
            'request_date' => Carbon::now(),
            'status' => 'approved',
            'requested_by' => $unitStaff->id,
            'approved_by' => $unitHead->id,
        ]);
        $rlExp = $reqExp->lines()->create([
            'item_id' => $handrub->id,
            'unit_id' => $handrub->base_unit_id,
            'requested_qty' => 2,
            'approved_qty' => 2,
        ]);

        $this->actingAs($gudang)->post(route('distributions.pick-dispatch', $reqExp), [
            'requisition_line_id' => $rlExp->id,
            'batch_id' => $expiredBatch->id,
            'quantity_sent' => 2,
            'fefo_override_reason' => 'Uji blokir batch expired',
        ])->assertSessionHas('error');
    }

    /**
     * LG-014, LG-015 & LG-018: Stock Opname discrepancy, adjustment approval, and transaction reversal preserving history.
     */
    public function test_lg014_lg015_and_lg018_stock_opname_adjustment_and_transaction_reversal(): void
    {
        $gudang = User::query()->where('role', UserRole::PetugasGudang->value)->firstOrFail();
        $kaLogistik = User::query()->where('role', UserRole::KepalaLogistik->value)->firstOrFail();
        $warehouse = Warehouse::query()->where('code', 'GDG-UTM')->firstOrFail();
        $paper = Item::query()->where('item_code', 'ATK-001')->firstOrFail();

        $balance = InventoryBalance::query()
            ->where('location_type', 'warehouse')
            ->where('location_id', $warehouse->id)
            ->where('item_id', $paper->id)
            ->firstOrFail();

        $this->assertEquals(85.0, $balance->physical_qty);

        // LG-014: Gudang counts 82 physical vs 85 system -> difference -3, status waiting_verification
        $this->actingAs($gudang)->post(route('warehouse.opnames.store'), [
            'warehouse_id' => $warehouse->id,
            'opname_date' => Carbon::today()->format('Y-m-d'),
            'balance_id' => $balance->id,
            'physical_qty' => 82,
            'reason' => '3 rim kertas lembap dan ditarik',
        ])->assertRedirect(route('warehouse.opnames'));

        $opname = StockOpname::query()->latest('id')->firstOrFail();
        $adjustment = StockAdjustment::query()->where('stock_opname_id', $opname->id)->firstOrFail();
        $this->assertSame('waiting_verification', $opname->status);
        $this->assertSame('pending', $adjustment->approval_status);
        $this->assertEquals(85.0, $balance->fresh()->physical_qty);

        // LG-015: Kepala Logistik approves stock adjustment -> balance becomes 82 & audit log created
        $this->actingAs($kaLogistik)->post(route('warehouse.adjustments.approve', $adjustment))->assertRedirect(route('warehouse.opnames'));
        $this->assertEquals(82.0, $balance->fresh()->physical_qty);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'approve_stock_adjustment',
            'entity_id' => $adjustment->id,
        ]);

        // LG-018: Reverse the adjustment transaction without deleting history -> balance restored to 85
        $adjTx = InventoryTransaction::query()
            ->where('reference_type', StockAdjustment::class)
            ->where('reference_id', $adjustment->id)
            ->firstOrFail();

        $this->actingAs($kaLogistik)->post(route('warehouse.transactions.reverse', $adjTx), [
            'reason' => 'Ditemukan 3 rim kertas di rak cadangan B02',
        ])->assertSessionHas('success');

        $this->assertTrue($adjTx->fresh()->is_reversed);
        $this->assertEquals(85.0, $balance->fresh()->physical_qty);
        $this->assertDatabaseHas('inventory_transactions', [
            'transaction_type' => 'reversal',
            'reversal_of_id' => $adjTx->id,
        ]);
    }

    /**
     * Smoke test all primary pages and CSV report export across the module.
     */
    public function test_all_primary_pages_and_csv_export_render_cleanly(): void
    {
        $kaLogistik = User::query()->where('role', UserRole::KepalaLogistik->value)->firstOrFail();

        $pages = [
            route('dashboard'),
            route('master.items'),
            route('master.categories-units'),
            route('master.suppliers'),
            route('master.warehouses'),
            route('master.hospital-units'),
            route('master.parameters'),
            route('master.prices'),
            route('requisitions.index'),
            route('distributions.index'),
            route('returns.index'),
            route('procurement.planning'),
            route('procurement.prs'),
            route('procurement.pos'),
            route('receipts.index'),
            route('warehouse.stocks'),
            route('warehouse.stock-cards'),
            route('warehouse.transfers'),
            route('warehouse.opnames'),
            route('unit-stocks.index'),
            route('unit-stocks.consumptions'),
            route('monitoring.alerts'),
            route('monitoring.batches'),
            route('monitoring.fraud'),
            route('reports.index'),
            route('reports.financial'),
            route('analytics.index'),
            route('integrations.simrs'),
            route('api.sync.stocks'),
            route('api.sync.transactions'),
            route('settings.index'),
            route('settings.audit-logs'),
        ];

        foreach ($pages as $url) {
            $this->actingAs($kaLogistik)->get($url)->assertOk();
        }

        foreach (['stock', 'inbound', 'outbound', 'requisitions', 'procurement', 'consumption', 'expiry', 'opname', 'transfers'] as $reportType) {
            $this->actingAs($kaLogistik)->get(route('reports.index', ['type' => $reportType]))->assertOk();
        }

        $csvResponse = $this->actingAs($kaLogistik)->get(route('reports.export-csv', ['type' => 'stock']));
        $csvResponse->assertOk();
        $this->actingAs($kaLogistik)->get(route('reports.export-financial-csv'))->assertOk();
        $this->actingAs($kaLogistik)->get(route('reports.export-flow-csv'))->assertOk();

        // Verify every single domain table across all menus has rich seeded dummy records
        $nonEmptyTables = [
            'users', 'item_categories', 'units_of_measure', 'warehouses', 'warehouse_locations',
            'hospital_units', 'suppliers', 'items', 'item_unit_conversions', 'item_suppliers',
            'inventory_parameters', 'item_batches', 'inventory_balances', 'inventory_transactions',
            'inventory_transaction_lines', 'stock_opnames', 'stock_opname_lines', 'stock_adjustments',
            'stock_adjustment_lines', 'purchase_requisitions', 'purchase_requisition_lines',
            'purchase_orders', 'purchase_order_lines', 'goods_receipts', 'goods_receipt_lines',
            'requisitions', 'requisition_lines', 'approvals', 'picking_orders', 'picking_order_lines',
            'deliveries', 'delivery_lines', 'warehouse_transfers', 'warehouse_transfer_lines',
            'unit_consumptions', 'returns', 'return_lines', 'inventory_alerts', 'alert_actions',
            'notification_preferences', 'system_settings', 'audit_logs', 'team_messages', 'role_tasks',
        ];
        foreach ($nonEmptyTables as $tableName) {
            $this->assertGreaterThan(
                0,
                \Illuminate\Support\Facades\DB::table($tableName)->count(),
                "Expected seeded dummy data in table [{$tableName}], but found 0 rows."
            );
        }
        $this->assertSame(8, User::query()->count());
        $this->assertGreaterThan(0, InventoryTransaction::query()->where('transaction_type', 'reversal')->count());
        $this->assertGreaterThan(0, GoodsReceipt::query()->where('status', 'draft')->count());
        $this->assertGreaterThan(0, Delivery::query()->where('status', 'in_transit')->count());
        $this->assertGreaterThan(0, Delivery::query()->where('status', 'exception')->count());
    }
}
