<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\AlertAction;
use App\Models\Approval;
use App\Models\AuditLog;
use App\Models\Delivery;
use App\Models\DeliveryLine;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptLine;
use App\Models\HospitalUnit;
use App\Models\InventoryAlert;
use App\Models\InventoryParameter;
use App\Models\InventoryTransaction;
use App\Models\InventoryTransactionLine;
use App\Models\Item;
use App\Models\ItemBatch;
use App\Models\ItemCategory;
use App\Models\ItemSupplier;
use App\Models\ItemUnitConversion;
use App\Models\NotificationPreference;
use App\Models\PickingOrder;
use App\Models\PickingOrderLine;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderLine;
use App\Models\PurchaseRequisition;
use App\Models\PurchaseRequisitionLine;
use App\Models\Requisition;
use App\Models\RequisitionLine;
use App\Models\ReturnLine;
use App\Models\ReturnOrder;
use App\Models\RoleTask;
use App\Models\StockAdjustment;
use App\Models\StockAdjustmentLine;
use App\Models\StockOpname;
use App\Models\StockOpnameLine;
use App\Models\Supplier;
use App\Models\TeamMessage;
use App\Models\UnitConsumption;
use App\Models\UnitOfMeasure;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseLocation;
use App\Models\WarehouseTransfer;
use App\Models\WarehouseTransferLine;
use App\Services\AuditService;
use App\Services\SmartInventoryService;
use App\Services\StockLedgerService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

class ComprehensiveDummyDataSeeder extends Seeder
{
    /**
     * Populate rich, diverse dummy data across every menu, status, tier, and report type
     * while preserving all LG-001..LG-018 baseline scenario invariants.
     */
    public function run(): void
    {
        if (ReturnOrder::query()->exists()) {
            return;
        }

        /** @var StockLedgerService $ledger */
        $ledger = app(StockLedgerService::class);
        /** @var SmartInventoryService $smart */
        $smart = app(SmartInventoryService::class);
        /** @var AuditService $audit */
        $audit = app(AuditService::class);

        // Fetch existing core users
        $admin = User::query()->where('role', UserRole::Admin->value)->firstOrFail();
        $kaLogistik = User::query()->where('role', UserRole::KepalaLogistik->value)->firstOrFail();
        $petugasGudang = User::query()->where('role', UserRole::PetugasGudang->value)->firstOrFail();
        $petugasPengadaan = User::query()->where('role', UserRole::PetugasPengadaan->value)->firstOrFail();
        $kepalaUnitIgd = User::query()->where('role', UserRole::KepalaUnit->value)->firstOrFail();
        $petugasUnitIgd = User::query()->where('email', 'perawat.igd@simrs.local')->firstOrFail();
        $petugasRanap = User::query()->where('email', 'perawat.ranap@simrs.local')->first() ?? $petugasUnitIgd;
        $petugasIcu = User::query()->where('email', 'perawat.icu@simrs.local')->first() ?? $petugasUnitIgd;
        $petugasGizi = User::query()->where('email', 'petugas.gizi@simrs.local')->first() ?? $petugasUnitIgd;
        $petugasFarmasi = User::query()->where('email', 'petugas.farmasi@simrs.local')->first() ?? $petugasUnitIgd;
        $petugasCssd = User::query()->where('email', 'petugas.cssd@simrs.local')->first() ?? $petugasUnitIgd;

        // Notification preferences for all users across channels
        foreach (User::query()->get() as $u) {
            foreach (['in_app' => true, 'dashboard' => true, 'email' => $u->roleEnum()->canViewPrices(), 'push' => false] as $ch => $en) {
                NotificationPreference::query()->updateOrCreate(
                    ['user_id' => $u->id, 'channel' => $ch],
                    ['enabled' => $en]
                );
            }
        }

        // 1. Extra Categories, Units of Measure, Suppliers, Warehouses & Storage Racks
        $uomBox = UnitOfMeasure::query()->where('code', 'BOX')->firstOrFail();
        $uomPcs = UnitOfMeasure::query()->where('code', 'PCS')->firstOrFail();
        $uomPack = UnitOfMeasure::query()->where('code', 'PACK')->firstOrFail();
        $uomBtl = UnitOfMeasure::query()->where('code', 'BTL')->firstOrFail();
        $uomSet = UnitOfMeasure::query()->where('code', 'SET')->firstOrFail();
        $uomKtn = UnitOfMeasure::query()->firstOrCreate(['code' => 'KTN'], ['name' => 'Karton', 'description' => 'Kemasan karton besar grosir']);
        $uomRol = UnitOfMeasure::query()->firstOrCreate(['code' => 'ROL'], ['name' => 'Roll', 'description' => 'Gulungan plester / pouch']);
        $uomLtr = UnitOfMeasure::query()->firstOrCreate(['code' => 'LTR'], ['name' => 'Liter', 'description' => 'Satuan volume cairan medis/sanitasi']);

        $catBmhp = ItemCategory::query()->where('code', 'BMHP')->firstOrFail();
        $catAtk = ItemCategory::query()->where('code', 'ATK')->firstOrFail();
        $catLinen = ItemCategory::query()->where('code', 'LINEN')->firstOrFail();
        $catSanitasi = ItemCategory::query()->where('code', 'SANITASI')->firstOrFail();
        $catDapur = ItemCategory::query()->where('code', 'GIZI')->firstOrFail();
        $catOperasional = ItemCategory::query()->firstOrCreate(
            ['code' => 'OPR'],
            ['name' => 'Perlengkapan Rumah Tangga & Operasional', 'description' => 'Baterai medis, kantong limbah, regulator cadangan, perlengkapan fasilitas']
        );

        $whMain = Warehouse::query()->where('code', 'GDG-UTM')->firstOrFail();
        $whSat = Warehouse::query()->where('code', 'GDG-SAT')->firstOrFail();
        $whKarantina = Warehouse::query()->where('code', 'GDG-KRN')->firstOrFail();
        $whGiziLinen = Warehouse::query()->firstOrCreate(
            ['code' => 'GDG-GZL'],
            ['name' => 'Gudang Gizi & Linen Sentral', 'warehouse_type' => 'kitchen', 'pic_name' => 'Lestari, S.Gz', 'location' => 'Gedung Pelayanan Belakang Lt. 1']
        );

        // Ensure EVERY warehouse has sub-locations (racks/bins)
        $rackSatA1 = WarehouseLocation::query()->firstOrCreate(
            ['warehouse_id' => $whSat->id, 'location_code' => 'RAK-SAT-A01'],
            ['area_name' => 'Zona Cepat IGD & OK', 'rack_code' => 'SA1', 'bin_code' => '01', 'is_quarantine_zone' => false]
        );
        WarehouseLocation::query()->firstOrCreate(
            ['warehouse_id' => $whSat->id, 'location_code' => 'RAK-SAT-C02'],
            ['area_name' => 'Lemari Cairan Infus & Spuit', 'rack_code' => 'SC2', 'bin_code' => '04', 'is_quarantine_zone' => false]
        );
        $rackKrnRed = WarehouseLocation::query()->firstOrCreate(
            ['warehouse_id' => $whKarantina->id, 'location_code' => 'KRN-MERAH-01'],
            ['area_name' => 'Sel Karantina Kedaluwarsa', 'rack_code' => 'KM1', 'bin_code' => '01', 'is_quarantine_zone' => true]
        );
        WarehouseLocation::query()->firstOrCreate(
            ['warehouse_id' => $whKarantina->id, 'location_code' => 'KRN-RETUR-02'],
            ['area_name' => 'Area Tunggu Retur Supplier', 'rack_code' => 'KR2', 'bin_code' => '02', 'is_quarantine_zone' => true]
        );
        $rackGiziDry = WarehouseLocation::query()->firstOrCreate(
            ['warehouse_id' => $whGiziLinen->id, 'location_code' => 'RAK-GZI-DRY01'],
            ['area_name' => 'Ruang Sejuk Nutrisi Enteral', 'rack_code' => 'GD1', 'bin_code' => '01', 'is_quarantine_zone' => false]
        );
        WarehouseLocation::query()->firstOrCreate(
            ['warehouse_id' => $whGiziLinen->id, 'location_code' => 'RAK-LIN-STR02'],
            ['area_name' => 'Lemari Linen Bersih Siap Pakai', 'rack_code' => 'LS2', 'bin_code' => '02', 'is_quarantine_zone' => false]
        );

        $supMedika = Supplier::query()->where('code', 'SUP-001')->firstOrFail();
        $supSteril = Supplier::query()->where('code', 'SUP-002')->firstOrFail();
        $supGraha = Supplier::query()->where('code', 'SUP-003')->firstOrFail();
        $supKimia = Supplier::query()->firstOrCreate(['code' => 'SUP-004'], [
            'name' => 'PT Kimia Medis Farma Distribusi',
            'contact_person' => 'apt. Hendriawan',
            'phone' => '021-4209981',
            'email' => 'distribusi@kimiamedis.co.id',
            'address' => 'Jl. Matraman Raya No. 48 Jakarta Timur',
            'license_number' => 'PBF-11029-2025',
            'supplied_categories' => 'Cairan Infus, Antiseptik, BMHP Kritis',
            'lead_time_days' => 2,
            'rating_notes' => 'Pengiriman ekspres 24-48 jam untuk kebutuhan darurat RS',
        ]);
        $supNutrisi = Supplier::query()->firstOrCreate(['code' => 'SUP-005'], [
            'name' => 'PT Nutrisi Sehat Rumah Sakit',
            'contact_person' => 'Ibu Clarissa',
            'phone' => '031-8432110',
            'email' => 'care@nutrisisehat.id',
            'address' => 'Kawasan Rungkut Industri Surabaya',
            'license_number' => 'BPOM-MD-8821-2025',
            'supplied_categories' => 'Susu Klinis, Diet Enteral, Kebutuhan Gizi',
            'lead_time_days' => 4,
            'rating_notes' => 'Kualitas kemasan baik, diskon kontrak tahunan',
        ]);

        // 2. Diverse Additional Items (Multi-unit conversion, Serial-tracked, Out-of-Stock item, Inactive item)
        $itemKantongLimbah = Item::query()->firstOrCreate(['item_code' => 'SNT-003'], [
            'name' => 'Kantong Plastik Limbah Medis Infeksius Kuning',
            'category_id' => $catSanitasi->id,
            'subcategory' => 'Pengelolaan Limbah B3',
            'specification' => 'HDPE tebal 60 mikron berlogo biohazard (1 Karton = 20 Pack)',
            'base_unit_id' => $uomPack->id,
            'purchase_unit_id' => $uomKtn->id,
            'conversion_factor' => 20,
            'barcode' => '899100200015',
            'has_batch' => true,
            'has_expiry' => false,
            'has_serial' => false,
            'storage_requirement' => 'Gudang kering tertutup',
            'standard_cost' => 38000,
            'default_warehouse_id' => $whMain->id,
            'preferred_supplier_id' => $supGraha->id,
            'is_critical' => true,
            'status' => 'active',
        ]);
        ItemUnitConversion::query()->firstOrCreate(
            ['item_id' => $itemKantongLimbah->id, 'from_unit_id' => $uomKtn->id, 'to_unit_id' => $uomPack->id],
            ['conversion_factor' => 20]
        );

        $itemFlowmeterKit = Item::query()->firstOrCreate(['item_code' => 'OPR-001'], [
            'name' => 'Humidifier Bottle & Connector Oksigen Reusable',
            'category_id' => $catOperasional->id,
            'subcategory' => 'Suku Cadang Gas Medis',
            'specification' => 'Polycarbonate autoclavable 134°C dengan nomor seri unit',
            'base_unit_id' => $uomPcs->id,
            'purchase_unit_id' => $uomPcs->id,
            'conversion_factor' => 1,
            'barcode' => '899100200016',
            'has_batch' => true,
            'has_expiry' => false,
            'has_serial' => true,
            'storage_requirement' => 'Rak bebas debu',
            'standard_cost' => 175000,
            'default_warehouse_id' => $whMain->id,
            'preferred_supplier_id' => $supMedika->id,
            'is_critical' => false,
            'status' => 'active',
        ]);

        // Out-of-stock critical item so "Out of Stock (0)" card on Dashboard & Planning has real data!
        $itemGelangPasien = Item::query()->firstOrCreate(['item_code' => 'ATK-002'], [
            'name' => 'Gelang Identitas Pasien Thermal Dewasa Biru',
            'category_id' => $catAtk->id,
            'subcategory' => 'Identifikasi Pasien',
            'specification' => 'Direct thermal antimicrobial wristband isi 250 pcs/roll',
            'base_unit_id' => $uomRol->id,
            'purchase_unit_id' => $uomRol->id,
            'conversion_factor' => 1,
            'barcode' => '899100200017',
            'has_batch' => true,
            'has_expiry' => false,
            'storage_requirement' => 'Hindari sinar matahari langsung (< 25°C)',
            'standard_cost' => 210000,
            'default_warehouse_id' => $whMain->id,
            'preferred_supplier_id' => $supGraha->id,
            'is_critical' => true,
            'status' => 'active',
        ]);

        // Inactive / discontinued item so Master Barang displays both Aktif & Nonaktif statuses
        Item::query()->firstOrCreate(['item_code' => 'ATK-099'], [
            'name' => 'Pita Printer Dot Matrix LX-300 (Arsip Lama)',
            'category_id' => $catAtk->id,
            'specification' => 'Digantikan sistem e-RM paperless',
            'base_unit_id' => $uomPcs->id,
            'conversion_factor' => 1,
            'barcode' => '899100200099',
            'has_batch' => false,
            'has_expiry' => false,
            'standard_cost' => 28000,
            'default_warehouse_id' => $whMain->id,
            'preferred_supplier_id' => $supGraha->id,
            'is_critical' => false,
            'status' => 'inactive',
        ]);

        // Fetch existing items
        $itemGloves = Item::query()->where('item_code', 'BMHP-001')->firstOrFail();
        $itemMask = Item::query()->where('item_code', 'BMHP-002')->firstOrFail();
        $itemGauze = Item::query()->where('item_code', 'BMHP-003')->firstOrFail();
        $itemHandrub = Item::query()->where('item_code', 'SNT-001')->firstOrFail();
        $itemApron = Item::query()->where('item_code', 'BMHP-004')->firstOrFail();
        $itemLinen = Item::query()->where('item_code', 'LIN-001')->firstOrFail();
        $itemSpuit = Item::query()->where('item_code', 'BMHP-005')->firstOrFail();
        $itemInfusSet = Item::query()->where('item_code', 'BMHP-006')->firstOrFail();
        $itemNacl = Item::query()->where('item_code', 'FRM-001')->firstOrFail();
        $itemPouch = Item::query()->where('item_code', 'CSSD-001')->firstOrFail();
        $itemTape = Item::query()->where('item_code', 'CSSD-002')->firstOrFail();
        $itemSusu = Item::query()->where('item_code', 'GIZI-001')->firstOrFail();
        $itemDisinfektan = Item::query()->where('item_code', 'SNT-002')->firstOrFail();

        // Populate ItemSupplier contract catalog for Master Harga Beli
        foreach (Item::query()->where('status', 'active')->get() as $it) {
            if ($it->preferred_supplier_id !== null) {
                ItemSupplier::query()->updateOrCreate(
                    ['item_id' => $it->id, 'supplier_id' => $it->preferred_supplier_id],
                    [
                        'lead_time_days' => $it->preferredSupplier?->lead_time_days ?? 3,
                        'last_unit_price' => $it->standard_cost,
                        'is_preferred' => true,
                    ]
                );
            }
        }
        // Secondary backup supplier contracts
        ItemSupplier::query()->updateOrCreate(
            ['item_id' => $itemNacl->id, 'supplier_id' => $supKimia->id],
            ['lead_time_days' => 2, 'last_unit_price' => 14200, 'is_preferred' => false]
        );
        ItemSupplier::query()->updateOrCreate(
            ['item_id' => $itemSusu->id, 'supplier_id' => $supNutrisi->id],
            ['lead_time_days' => 4, 'last_unit_price' => 93500, 'is_preferred' => true]
        );

        // 3. Complete Inventory Parameters across ALL Warehouses and ALL 6 Hospital Units
        $unitIgd = HospitalUnit::query()->where('unit_code', 'UNT-IGD')->firstOrFail();
        $unitRanap = HospitalUnit::query()->where('unit_code', 'UNT-RNP')->firstOrFail();
        $unitIcu = HospitalUnit::query()->where('unit_code', 'UNT-ICU')->firstOrFail();
        $unitGizi = HospitalUnit::query()->where('unit_code', 'UNT-GZI')->firstOrFail();
        $unitFarmasi = HospitalUnit::query()->where('unit_code', 'UNT-FRM')->firstOrFail();
        $unitCssd = HospitalUnit::query()->where('unit_code', 'UNT-CSSD')->firstOrFail();

        $extraParams = [
            // Warehouse parameters (covering distribution, consumption, and manual sources + Out of Stock item ATK-002!)
            [$itemGelangPasien->id, 'warehouse', $whMain->id, 5, 25, 4, 5, 1.5, 'manual', 12, 25],
            [$itemSpuit->id, 'warehouse', $whMain->id, 20, 120, 12, 3, 4.0, 'distribution', 24, 120],
            [$itemInfusSet->id, 'warehouse', $whMain->id, 15, 90, 10, 3, 3.0, 'distribution', 19, 90],
            [$itemNacl->id, 'warehouse', $whMain->id, 60, 300, 40, 2, 15.0, 'consumption', 70, 300],
            [$itemKantongLimbah->id, 'warehouse', $whMain->id, 15, 80, 10, 4, 2.5, 'manual', 20, 80],
            [$itemSusu->id, 'warehouse', $whGiziLinen->id, 12, 60, 8, 4, 2.5, 'consumption', 18, 60],
            [$itemLinen->id, 'warehouse', $whGiziLinen->id, 10, 50, 6, 5, 1.0, 'manual', 11, 50],
            [$itemSpuit->id, 'warehouse', $whSat->id, 10, 50, 6, 2, 2.0, 'distribution', 10, 50],

            // Unit parameters so EVERY tab in /unit-stocks (IGD, Rawat Inap, ICU, Gizi, Farmasi, CSSD) has rich rows!
            [$itemSpuit->id, 'unit', $unitIgd->id, 8, 24, 4, 1, 2.0, 'consumption', 8, 24],
            [$itemNacl->id, 'unit', $unitRanap->id, 15, 45, 8, 1, 4.0, 'consumption', 15, 45],
            [$itemLinen->id, 'unit', $unitRanap->id, 10, 30, 5, 2, 1.0, 'manual', 10, 30],
            [$itemInfusSet->id, 'unit', $unitIcu->id, 10, 30, 5, 1, 2.5, 'consumption', 10, 30],
            [$itemSpuit->id, 'unit', $unitIcu->id, 12, 36, 6, 1, 3.0, 'consumption', 12, 36],
            [$itemApron->id, 'unit', $unitIcu->id, 8, 20, 4, 1, 2.0, 'manual', 8, 20],
            [$itemSusu->id, 'unit', $unitGizi->id, 12, 40, 6, 2, 3.5, 'consumption', 13, 40],
            [$itemKantongLimbah->id, 'unit', $unitGizi->id, 5, 15, 2, 2, 1.0, 'manual', 5, 15],
            [$itemNacl->id, 'unit', $unitFarmasi->id, 40, 120, 20, 1, 10.0, 'consumption', 40, 120],
            [$itemSpuit->id, 'unit', $unitFarmasi->id, 15, 50, 8, 1, 4.0, 'consumption', 15, 50],
            [$itemHandrub->id, 'unit', $unitFarmasi->id, 10, 30, 5, 1, 2.0, 'manual', 10, 30],
            [$itemPouch->id, 'unit', $unitCssd->id, 8, 24, 4, 2, 1.5, 'consumption', 8, 24],
            [$itemTape->id, 'unit', $unitCssd->id, 10, 30, 5, 2, 1.5, 'consumption', 10, 30],
        ];

        foreach ($extraParams as [$itId, $locType, $locId, $min, $max, $safety, $lt, $daily, $src, $rop, $target]) {
            InventoryParameter::query()->updateOrCreate(
                ['item_id' => $itId, 'location_type' => $locType, 'location_id' => $locId],
                [
                    'min_stock' => $min,
                    'max_stock' => $max,
                    'safety_stock' => $safety,
                    'lead_time_days' => $lt,
                    'daily_usage_rate' => $daily,
                    'usage_source' => $src,
                    'reorder_point' => $rop,
                    'target_stock' => $target,
                ]
            );
        }

        // Initialize explicit 0 balance row for Gelang Pasien at Gudang Utama so Out of Stock appears in Stock Position Report too
        $ledger->getOrCreateBalance($itemGelangPasien->id, 'warehouse', $whMain->id);

        // 4. Procurement PRs & POs across ALL statuses + Goods Receipts (Verified, Quarantine/Rejected, & Draft!)
        // PR #2: Submitted (Smart Recommendation - ready to approve!)
        $prSubmitted = PurchaseRequisition::query()->create([
            'pr_no' => 'PR-202612-0002',
            'warehouse_id' => $whMain->id,
            'request_date' => Carbon::today()->subDay(),
            'priority' => 'urgent',
            'status' => 'submitted',
            'reason' => 'Stok Gelang Identitas Pasien habis (0 Roll) & Sarung Tangan mencapai ROP',
            'total_estimated_amount' => 12050000,
            'is_auto_recommended' => true,
            'requested_by' => $petugasPengadaan->id,
        ]);
        PurchaseRequisitionLine::query()->create([
            'purchase_requisition_id' => $prSubmitted->id,
            'item_id' => $itemGelangPasien->id,
            'unit_id' => $uomRol->id,
            'current_available_qty' => 0,
            'recommended_qty' => 25,
            'requested_qty' => 25,
            'estimated_unit_price' => 210000,
            'notes' => 'Out of Stock — prioritas keselamatan identifikasi pasien',
        ]);
        PurchaseRequisitionLine::query()->create([
            'purchase_requisition_id' => $prSubmitted->id,
            'item_id' => $itemGloves->id,
            'unit_id' => $uomBox->id,
            'current_available_qty' => 30,
            'recommended_qty' => 100,
            'requested_qty' => 100,
            'estimated_unit_price' => 68000,
            'notes' => 'Posisi tepat pada ROP 30 Box',
        ]);

        // PR #3: Approved (ready to convert into PO!)
        $prApproved = PurchaseRequisition::query()->create([
            'pr_no' => 'PR-202612-0003',
            'warehouse_id' => $whGiziLinen->id,
            'request_date' => Carbon::today()->subDays(2),
            'priority' => 'normal',
            'status' => 'approved',
            'reason' => 'Restock berkala Susu Nutrisi Klinis & Kantong Limbah Medis',
            'total_estimated_amount' => 4940000,
            'is_auto_recommended' => false,
            'requested_by' => $petugasPengadaan->id,
            'approved_by' => $kaLogistik->id,
            'approved_at' => Carbon::now()->subDay(),
            'approval_notes' => 'Disetujui sesuai anggaran bulan Desember',
        ]);
        PurchaseRequisitionLine::query()->create([
            'purchase_requisition_id' => $prApproved->id,
            'item_id' => $itemSusu->id,
            'unit_id' => $uomBox->id,
            'current_available_qty' => 25,
            'recommended_qty' => 40,
            'requested_qty' => 40,
            'approved_qty' => 40,
            'estimated_unit_price' => 95000,
        ]);
        PurchaseRequisitionLine::query()->create([
            'purchase_requisition_id' => $prApproved->id,
            'item_id' => $itemKantongLimbah->id,
            'unit_id' => $uomPack->id,
            'current_available_qty' => 18,
            'recommended_qty' => 30,
            'requested_qty' => 30,
            'approved_qty' => 30,
            'estimated_unit_price' => 38000,
        ]);

        // PR #4: Rejected (shows audit & rejection reason)
        $prRejected = PurchaseRequisition::query()->create([
            'pr_no' => 'PR-202612-0004',
            'warehouse_id' => $whMain->id,
            'request_date' => Carbon::today()->subDays(5),
            'priority' => 'normal',
            'status' => 'rejected',
            'reason' => 'Usulan pembelian tambahan Set Sprei Linen 40 set',
            'total_estimated_amount' => 5800000,
            'requested_by' => $petugasPengadaan->id,
            'approved_by' => $kaLogistik->id,
            'approved_at' => Carbon::now()->subDays(4),
            'approval_notes' => 'Ditolak: stok Linen masih 50 set (klasifikasi Non-Moving 30 hari terakhir).',
        ]);
        PurchaseRequisitionLine::query()->create([
            'purchase_requisition_id' => $prRejected->id,
            'item_id' => $itemLinen->id,
            'unit_id' => $uomSet->id,
            'current_available_qty' => 50,
            'recommended_qty' => 0,
            'requested_qty' => 40,
            'approved_qty' => 0,
            'estimated_unit_price' => 145000,
        ]);

        // PO #2: Fully Received this month (populates Supplier On-Time scorecard & Financial Report!)
        $poCompleted = PurchaseOrder::query()->create([
            'po_no' => 'PO-202612-0002',
            'supplier_id' => $supKimia->id,
            'warehouse_id' => $whMain->id,
            'order_date' => Carbon::today()->subDays(5),
            'expected_date' => Carbon::today()->subDays(3),
            'status' => 'ordered',
            'subtotal' => 4990000,
            'tax_amount' => 548900,
            'total_amount' => 5538900,
            'payment_terms' => 'TOP 30 Hari',
            'shipping_address' => 'Gudang Utama Logistik RS',
            'followup_notes' => 'Diterima tepat waktu sesuai jadwal ekspres PBF.',
            'created_by' => $petugasPengadaan->id,
            'approved_by' => $kaLogistik->id,
            'approved_at' => Carbon::now()->subDays(5),
        ]);
        $po2Line1 = PurchaseOrderLine::query()->create([
            'purchase_order_id' => $poCompleted->id,
            'item_id' => $itemNacl->id,
            'unit_id' => $uomBtl->id,
            'ordered_qty' => 100,
            'received_qty' => 0,
            'unit_price' => 14500,
            'line_total' => 1450000,
        ]);
        $po2Line2 = PurchaseOrderLine::query()->create([
            'purchase_order_id' => $poCompleted->id,
            'item_id' => $itemTape->id,
            'unit_id' => $uomPcs->id,
            'ordered_qty' => 30,
            'received_qty' => 0,
            'unit_price' => 48000,
            'line_total' => 1440000,
        ]);
        $po2Line3 = PurchaseOrderLine::query()->create([
            'purchase_order_id' => $poCompleted->id,
            'item_id' => $itemFlowmeterKit->id,
            'unit_id' => $uomPcs->id,
            'ordered_qty' => 12,
            'received_qty' => 0,
            'unit_price' => 175000,
            'line_total' => 2100000,
        ]);

        // Verify GR for PO #2 (including 1 batch in 1–29 days "Segera Exp" tier & serial-tracked Flowmeter!)
        $grPo2 = GoodsReceipt::query()->create([
            'receipt_no' => 'GR-202612-0003',
            'purchase_order_id' => $poCompleted->id,
            'is_non_po' => false,
            'supplier_id' => $supKimia->id,
            'warehouse_id' => $whMain->id,
            'receipt_date' => Carbon::now()->subDays(4),
            'delivery_note_no' => 'SJ-KMF-4402',
            'status' => 'draft',
            'received_by' => $petugasGudang->id,
            'inspection_notes' => 'Pengiriman lengkap sesuai PO, suhu terjaga.',
        ]);
        GoodsReceiptLine::query()->create([
            'goods_receipt_id' => $grPo2->id,
            'purchase_order_line_id' => $po2Line1->id,
            'item_id' => $itemNacl->id,
            'batch_number' => 'NACL-URG-01',
            'manufacture_date' => Carbon::today()->subMonths(22),
            'expiry_date' => Carbon::today()->addDays(21),
            'ordered_qty' => 100,
            'received_qty' => 100,
            'accepted_qty' => 100,
            'unit_price' => 14500,
            'item_condition' => 'good',
        ]);
        GoodsReceiptLine::query()->create([
            'goods_receipt_id' => $grPo2->id,
            'purchase_order_line_id' => $po2Line2->id,
            'item_id' => $itemTape->id,
            'ordered_qty' => 30,
            'received_qty' => 30,
            'accepted_qty' => 30,
            'unit_price' => 48000,
            'item_condition' => 'good',
        ]);
        GoodsReceiptLine::query()->create([
            'goods_receipt_id' => $grPo2->id,
            'purchase_order_line_id' => $po2Line3->id,
            'item_id' => $itemFlowmeterKit->id,
            'batch_number' => 'FLW-LOT-26A',
            'serial_number' => 'SN-FLW-2026-001..012',
            'ordered_qty' => 12,
            'received_qty' => 12,
            'accepted_qty' => 12,
            'unit_price' => 175000,
            'item_condition' => 'good',
        ]);
        $txGrPo2 = $ledger->verifyGoodsReceipt($grPo2, $petugasGudang);
        $txGrPo2->update(['transaction_date' => Carbon::now()->subDays(4)]);

        // PO #3: Partially Received (with damaged/quarantine items during inspection + 60–90 days "Perhatian" expiry tier!)
        $poPartial = PurchaseOrder::query()->create([
            'po_no' => 'PO-202612-0003',
            'supplier_id' => $supMedika->id,
            'warehouse_id' => $whMain->id,
            'order_date' => Carbon::today()->subDays(3),
            'expected_date' => Carbon::today()->addDays(2),
            'status' => 'ordered',
            'subtotal' => 6900000,
            'tax_amount' => 759000,
            'total_amount' => 7659000,
            'payment_terms' => 'TOP 30 Hari',
            'shipping_address' => 'Gudang Utama Logistik RS',
            'followup_notes' => 'Pengiriman tahap 1 diterima 35 box (3 dikarantina), sisa 22 box menyusul lusa.',
            'created_by' => $petugasPengadaan->id,
            'approved_by' => $kaLogistik->id,
            'approved_at' => Carbon::now()->subDays(3),
        ]);
        $po3Line = PurchaseOrderLine::query()->create([
            'purchase_order_id' => $poPartial->id,
            'item_id' => $itemInfusSet->id,
            'unit_id' => $uomBox->id,
            'ordered_qty' => 60,
            'received_qty' => 0,
            'unit_price' => 115000,
            'line_total' => 6900000,
        ]);

        $grPo3 = GoodsReceipt::query()->create([
            'receipt_no' => 'GR-202612-0004',
            'purchase_order_id' => $poPartial->id,
            'is_non_po' => false,
            'supplier_id' => $supMedika->id,
            'warehouse_id' => $whMain->id,
            'receipt_date' => Carbon::now()->subDays(2),
            'delivery_note_no' => 'SJ-MDK-9104',
            'status' => 'draft',
            'received_by' => $petugasGudang->id,
            'inspection_notes' => '40 box tiba: 35 box baik, 3 box lembap dikarantina, 2 box rusak ditolak di tempat.',
        ]);
        // Expiry in +74 days -> populates "Perhatian (60–90 Hr)" card in /monitoring/batches!
        GoodsReceiptLine::query()->create([
            'goods_receipt_id' => $grPo3->id,
            'purchase_order_line_id' => $po3Line->id,
            'item_id' => $itemInfusSet->id,
            'batch_number' => 'INF-ATT-74D',
            'expiry_date' => Carbon::today()->addDays(74),
            'ordered_qty' => 60,
            'received_qty' => 40,
            'accepted_qty' => 35,
            'quarantine_qty' => 3,
            'rejected_qty' => 2,
            'unit_price' => 115000,
            'item_condition' => 'damaged',
            'notes' => '3 box dikarantina untuk klaim penggantian supplier',
        ]);
        $txGrPo3 = $ledger->verifyGoodsReceipt($grPo3, $petugasGudang);
        $txGrPo3->update(['transaction_date' => Carbon::now()->subDays(2)]);

        // PO #4: Ordered (Active, on schedule for Gudang Gizi & Linen)
        $poActive = PurchaseOrder::query()->create([
            'po_no' => 'PO-202612-0004',
            'supplier_id' => $supNutrisi->id,
            'warehouse_id' => $whGiziLinen->id,
            'order_date' => Carbon::today()->subDay(),
            'expected_date' => Carbon::today()->addDays(3),
            'status' => 'ordered',
            'subtotal' => 3740000,
            'tax_amount' => 411400,
            'total_amount' => 4151400,
            'payment_terms' => 'TOP 14 Hari',
            'shipping_address' => 'Gudang Gizi & Linen Sentral',
            'followup_notes' => 'Konfirmasi armada pengiriman terjadwal.',
            'created_by' => $petugasPengadaan->id,
            'approved_by' => $kaLogistik->id,
            'approved_at' => Carbon::now()->subDay(),
        ]);
        $po4Line = PurchaseOrderLine::query()->create([
            'purchase_order_id' => $poActive->id,
            'item_id' => $itemSusu->id,
            'unit_id' => $uomBox->id,
            'ordered_qty' => 40,
            'received_qty' => 0,
            'unit_price' => 93500,
            'line_total' => 3740000,
        ]);

        // Seed Gudang Gizi & Linen stock + another 60–90 day batch & Kantong Limbah stock
        $grGizi = GoodsReceipt::query()->create([
            'receipt_no' => 'GR-202612-0005',
            'is_non_po' => true,
            'supplier_id' => $supNutrisi->id,
            'warehouse_id' => $whGiziLinen->id,
            'receipt_date' => Carbon::now()->subDays(5),
            'delivery_note_no' => 'SJ-NTR-502',
            'status' => 'draft',
            'received_by' => $petugasGudang->id,
        ]);
        GoodsReceiptLine::query()->create([
            'goods_receipt_id' => $grGizi->id,
            'item_id' => $itemSusu->id,
            'batch_number' => 'SUSU-ATT-81D',
            'expiry_date' => Carbon::today()->addDays(81),
            'warehouse_location_id' => $rackGiziDry->id,
            'ordered_qty' => 28,
            'received_qty' => 28,
            'accepted_qty' => 28,
            'unit_price' => 93500,
            'item_condition' => 'good',
        ]);
        GoodsReceiptLine::query()->create([
            'goods_receipt_id' => $grGizi->id,
            'item_id' => $itemLinen->id,
            'warehouse_location_id' => $rackGiziDry->id,
            'ordered_qty' => 24,
            'received_qty' => 24,
            'accepted_qty' => 24,
            'unit_price' => 145000,
            'item_condition' => 'good',
        ]);
        $ledger->verifyGoodsReceipt($grGizi, $petugasGudang);

        $grLimbah = GoodsReceipt::query()->create([
            'receipt_no' => 'GR-202612-0006',
            'is_non_po' => true,
            'supplier_id' => $supGraha->id,
            'warehouse_id' => $whMain->id,
            'receipt_date' => Carbon::now()->subDays(3),
            'delivery_note_no' => 'SJ-GRH-319',
            'status' => 'draft',
            'received_by' => $petugasGudang->id,
        ]);
        GoodsReceiptLine::query()->create([
            'goods_receipt_id' => $grLimbah->id,
            'item_id' => $itemKantongLimbah->id,
            'batch_number' => 'LMB-2026-K1',
            'ordered_qty' => 45,
            'received_qty' => 45,
            'accepted_qty' => 45,
            'unit_price' => 38000,
            'item_condition' => 'good',
        ]);
        $ledger->verifyGoodsReceipt($grLimbah, $petugasGudang);

        // Unverified DRAFT Goods Receipt (so Dashboard "GR belum verifikasi" > 0 and "Verifikasi Sekarang" button shows!)
        $grDraft = GoodsReceipt::query()->create([
            'receipt_no' => 'GR-202612-0007',
            'purchase_order_id' => $poActive->id,
            'is_non_po' => false,
            'supplier_id' => $supNutrisi->id,
            'warehouse_id' => $whGiziLinen->id,
            'receipt_date' => Carbon::now()->subHours(2),
            'delivery_note_no' => 'SJ-NTR-599',
            'status' => 'draft',
            'received_by' => $petugasGudang->id,
            'inspection_notes' => 'Barang baru tiba di loading dock, menunggu cek fisik akhir & verifikasi.',
        ]);
        GoodsReceiptLine::query()->create([
            'goods_receipt_id' => $grDraft->id,
            'purchase_order_line_id' => $po4Line->id,
            'item_id' => $itemSusu->id,
            'batch_number' => 'SUSU-2027-NEW',
            'expiry_date' => Carbon::today()->addMonths(14),
            'ordered_qty' => 40,
            'received_qty' => 20,
            'accepted_qty' => 20,
            'unit_price' => 93500,
            'item_condition' => 'good',
        ]);

        // 5. Inter-Warehouse Transfers (/warehouse/transfers & Report #9)
        $maskBatch = $itemMask->batches()->first();
        // Transfer #1: Completed (Gudang Utama -> Gudang Satelit, 5 box Masker — leaves 95 box at Gudang Utama, still way above ROP 44)
        $trfDone = WarehouseTransfer::query()->create([
            'transfer_no' => 'TRF-202612-0001',
            'source_warehouse_id' => $whMain->id,
            'destination_warehouse_id' => $whSat->id,
            'status' => 'approved',
            'reason' => 'Pengisian buffer stok masker ruang tindakan Gudang Satelit Bedah',
            'requested_by' => $petugasGudang->id,
            'approved_by' => $kaLogistik->id,
        ]);
        WarehouseTransferLine::query()->create([
            'warehouse_transfer_id' => $trfDone->id,
            'item_id' => $itemMask->id,
            'batch_id' => $maskBatch?->id,
            'quantity' => 5,
        ]);
        $ledger->dispatchWarehouseTransfer($trfDone, $petugasGudang);
        $ledger->receiveWarehouseTransfer($trfDone->fresh(), $kaLogistik);

        // Transfer #2: In-Transit! (Gudang Satelit -> Gudang Utama, 6 pack Apron — leaves 32 pack at Satelit [still > ROP 8 so redistribution surplus remains active!], ready to click "Konfirmasi Terima"!)
        $apronSatBatch = ItemBatch::query()->where('batch_number', 'APR-SAT-09')->first();
        $trfInTransit = WarehouseTransfer::query()->create([
            'transfer_no' => 'TRF-202612-0002',
            'source_warehouse_id' => $whSat->id,
            'destination_warehouse_id' => $whMain->id,
            'status' => 'approved',
            'reason' => 'Redistribusi cepat stok Apron Pelindung ke Gudang Utama (Skenario D)',
            'requested_by' => $kaLogistik->id,
            'approved_by' => $kaLogistik->id,
        ]);
        WarehouseTransferLine::query()->create([
            'warehouse_transfer_id' => $trfInTransit->id,
            'item_id' => $itemApron->id,
            'batch_id' => $apronSatBatch?->id,
            'quantity' => 6,
        ]);
        $ledger->dispatchWarehouseTransfer($trfInTransit, $petugasGudang);

        // Transfer #3: Completed move to Area Karantina (GDG-KRN) so GDG-KRN has stock too!
        $infBatch = ItemBatch::query()->where('batch_number', 'INF-ATT-74D')->first();
        $trfKarantina = WarehouseTransfer::query()->create([
            'transfer_no' => 'TRF-202612-0003',
            'source_warehouse_id' => $whMain->id,
            'destination_warehouse_id' => $whKarantina->id,
            'status' => 'approved',
            'reason' => 'Pemindahan sampel uji mutu batch mendekati masa perhatian ke Area Karantina',
            'requested_by' => $petugasGudang->id,
            'approved_by' => $kaLogistik->id,
        ]);
        WarehouseTransferLine::query()->create([
            'warehouse_transfer_id' => $trfKarantina->id,
            'item_id' => $itemInfusSet->id,
            'batch_id' => $infBatch?->id,
            'quantity' => 2,
        ]);
        $ledger->dispatchWarehouseTransfer($trfKarantina, $petugasGudang);
        $ledger->receiveWarehouseTransfer($trfKarantina->fresh(), $kaLogistik);
        // Mark the GDG-KRN balance rack location
        $krnBal = $ledger->getOrCreateBalance($itemInfusSet->id, 'warehouse', $whKarantina->id, $infBatch?->id, $rackKrnRed->id);
        $krnBal->update(['quarantine_qty' => 2, 'warehouse_location_id' => $rackKrnRed->id]);

        // Also place stock in Gudang Satelit for Spuit so GDG-SAT has multi-item inventory
        $spuitBatch = $itemSpuit->batches()->first();
        $trfSpuitSat = WarehouseTransfer::query()->create([
            'transfer_no' => 'TRF-202612-0004',
            'source_warehouse_id' => $whMain->id,
            'destination_warehouse_id' => $whSat->id,
            'status' => 'approved',
            'reason' => 'Suplai rutin Spuit 3 ml ke Gudang Satelit OK/IGD',
            'requested_by' => $petugasGudang->id,
            'approved_by' => $kaLogistik->id,
        ]);
        WarehouseTransferLine::query()->create([
            'warehouse_transfer_id' => $trfSpuitSat->id,
            'item_id' => $itemSpuit->id,
            'batch_id' => $spuitBatch?->id,
            'quantity' => 8,
        ]);
        $ledger->dispatchWarehouseTransfer($trfSpuitSat, $petugasGudang);
        $ledger->receiveWarehouseTransfer($trfSpuitSat->fresh(), $petugasGudang);
        $satSpuitBal = $ledger->getOrCreateBalance($itemSpuit->id, 'warehouse', $whSat->id, $spuitBatch?->id, $rackSatA1->id);
        $satSpuitBal->update(['warehouse_location_id' => $rackSatA1->id]);

        // 6. Diverse Requisitions, FEFO Picking Queue, In-Transit Deliveries, & Delivery Exception
        // Requisition #3: APPROVED (shows immediately in /distributions "1. Antrean Picking List & Saran Batch FEFO"!)
        $reqApprovedIcu = Requisition::query()->create([
            'requisition_no' => 'REQ-202612-0003',
            'requesting_unit_id' => $unitIcu->id,
            'warehouse_id' => $whMain->id,
            'request_type' => 'urgent',
            'urgency' => 'emergency',
            'request_date' => Carbon::now()->subHours(3),
            'needed_date' => Carbon::today(),
            'status' => 'approved',
            'reason' => 'Kebutuhan tindakan operasi cito & perawatan intensif ICU',
            'requested_by' => $petugasIcu->id,
            'approved_by' => $kaLogistik->id,
            'approved_at' => Carbon::now()->subHours(2),
            'approval_notes' => 'Prioritaskan batch FEFO terdekat untuk pengiriman segera.',
        ]);
        RequisitionLine::query()->create([
            'requisition_id' => $reqApprovedIcu->id,
            'item_id' => $itemInfusSet->id,
            'unit_id' => $uomBox->id,
            'requested_qty' => 6,
            'approved_qty' => 6,
        ]);
        $ledger->allocateForRequisition($reqApprovedIcu);
        Approval::query()->create([
            'reference_type' => Requisition::class,
            'reference_id' => $reqApprovedIcu->id,
            'approver_id' => $kaLogistik->id,
            'decision' => 'approved',
            'notes' => 'ACC Cito ICU',
            'approved_at' => Carbon::now()->subHours(2),
        ]);

        // Requisition #4: Overdue Waiting Approval (>24h ago -> triggers Pending Request SLA Alert!)
        $reqOverdueSla = Requisition::query()->create([
            'requisition_no' => 'REQ-202612-0004',
            'requesting_unit_id' => $unitFarmasi->id,
            'warehouse_id' => $whMain->id,
            'request_type' => 'replenishment',
            'urgency' => 'high',
            'request_date' => Carbon::now()->subHours(30),
            'needed_date' => Carbon::today(),
            'status' => 'waiting_approval',
            'reason' => 'Auto-Replenishment Cairan Infus NaCl 0.9% depo farmasi rawat jalan',
            'is_auto_generated' => true,
            'requested_by' => $petugasFarmasi->id,
        ]);
        RequisitionLine::query()->create([
            'requisition_id' => $reqOverdueSla->id,
            'item_id' => $itemNacl->id,
            'unit_id' => $uomBtl->id,
            'requested_qty' => 25,
        ]);

        // Requisition #5: DRAFT (saved by Instalasi Gizi, ready to click "Kirim Persetujuan")
        $reqDraft = Requisition::query()->create([
            'requisition_no' => 'REQ-202612-0005',
            'requesting_unit_id' => $unitGizi->id,
            'warehouse_id' => $whGiziLinen->id,
            'request_type' => 'regular',
            'urgency' => 'normal',
            'request_date' => Carbon::now()->subHour(),
            'needed_date' => Carbon::today()->addDays(2),
            'status' => 'draft',
            'reason' => 'Persiapan stok susu enteral pasien bangsal akhir pekan',
            'requested_by' => $petugasGizi->id,
        ]);
        RequisitionLine::query()->create([
            'requisition_id' => $reqDraft->id,
            'item_id' => $itemSusu->id,
            'unit_id' => $uomBox->id,
            'requested_qty' => 8,
        ]);

        // Requisition #6: REVISION REQUESTED
        $reqRevision = Requisition::query()->create([
            'requisition_no' => 'REQ-202612-0006',
            'requesting_unit_id' => $unitCssd->id,
            'warehouse_id' => $whMain->id,
            'request_type' => 'regular',
            'urgency' => 'normal',
            'request_date' => Carbon::now()->subDays(2),
            'needed_date' => Carbon::today()->addDay(),
            'status' => 'revision_requested',
            'reason' => 'Pengajuan Autoclave Indicator Tape bulanan',
            'requested_by' => $petugasCssd->id,
            'approved_by' => $kaLogistik->id,
            'approved_at' => Carbon::now()->subDay(),
            'approval_notes' => 'Mohon sesuaikan jumlah dengan kuota mingguan CSSD (maks 10 pcs).',
        ]);
        RequisitionLine::query()->create([
            'requisition_id' => $reqRevision->id,
            'item_id' => $itemTape->id,
            'unit_id' => $uomPcs->id,
            'requested_qty' => 25,
        ]);

        // Requisition #7: REJECTED
        $reqRejected = Requisition::query()->create([
            'requisition_no' => 'REQ-202612-0007',
            'requesting_unit_id' => $unitRanap->id,
            'warehouse_id' => $whMain->id,
            'request_type' => 'regular',
            'urgency' => 'normal',
            'request_date' => Carbon::now()->subDays(4),
            'status' => 'rejected',
            'reason' => 'Permintaan duplikat disinfektan lantai',
            'requested_by' => $petugasRanap->id,
            'approved_by' => $kaLogistik->id,
            'approved_at' => Carbon::now()->subDays(4)->addHours(2),
            'approval_notes' => 'Ditolak karena sudah dipenuhi pada distribusi sebelumnya.',
        ]);
        RequisitionLine::query()->create([
            'requisition_id' => $reqRejected->id,
            'item_id' => $itemDisinfektan->id,
            'unit_id' => $uomBtl->id,
            'requested_qty' => 10,
        ]);

        // Delivery #2: IN-TRANSIT to Rawat Inap (dispatched 15 hours ago -> triggers Unconfirmed Delivery Alert & lights up In-Transit badge!)
        $naclBatch = ItemBatch::query()->where('batch_number', 'NACL-URG-01')->first();
        $reqInTransit = Requisition::query()->create([
            'requisition_no' => 'REQ-202612-0008',
            'requesting_unit_id' => $unitRanap->id,
            'warehouse_id' => $whMain->id,
            'request_type' => 'regular',
            'urgency' => 'high',
            'request_date' => Carbon::now()->subHours(18),
            'needed_date' => Carbon::today(),
            'status' => 'approved',
            'reason' => 'Suplai cairan infus pasien Rawat Inap Paviliun Melati',
            'requested_by' => $petugasRanap->id,
            'approved_by' => $kaLogistik->id,
            'approved_at' => Carbon::now()->subHours(16),
        ]);
        $rlInTransit = RequisitionLine::query()->create([
            'requisition_id' => $reqInTransit->id,
            'item_id' => $itemNacl->id,
            'unit_id' => $uomBtl->id,
            'requested_qty' => 12,
            'approved_qty' => 12,
        ]);
        $pckInTransit = PickingOrder::query()->create([
            'picking_no' => 'PCK-202612-0001',
            'requisition_id' => $reqInTransit->id,
            'warehouse_id' => $whMain->id,
            'status' => 'ready_to_dispatch',
            'picked_by' => $petugasGudang->id,
            'picked_at' => Carbon::now()->subHours(15),
        ]);
        PickingOrderLine::query()->create([
            'picking_order_id' => $pckInTransit->id,
            'requisition_line_id' => $rlInTransit->id,
            'item_id' => $itemNacl->id,
            'batch_id' => $naclBatch?->id,
            'suggested_batch_id' => $naclBatch?->id,
            'quantity' => 12,
        ]);
        $dlvInTransit = Delivery::query()->create([
            'delivery_no' => 'DLV-202612-0002',
            'requisition_id' => $reqInTransit->id,
            'picking_order_id' => $pckInTransit->id,
            'warehouse_id' => $whMain->id,
            'hospital_unit_id' => $unitRanap->id,
            'status' => 'ready_to_dispatch',
            'notes' => 'Dikirim via troli logistik lantai 3',
        ]);
        DeliveryLine::query()->create([
            'delivery_id' => $dlvInTransit->id,
            'requisition_line_id' => $rlInTransit->id,
            'item_id' => $itemNacl->id,
            'batch_id' => $naclBatch?->id,
            'quantity_sent' => 12,
        ]);
        $ledger->dispatchDelivery($dlvInTransit, $petugasGudang);
        $dlvInTransit->update(['dispatched_at' => Carbon::now()->subHours(15)]);

        // Delivery #3: IN-TRANSIT to IGD (Spuit 3 ml — so when testing as Petugas Unit IGD, "Konfirmasi Penerimaan Unit" form is immediately visible!)
        $reqIgdSpuit = Requisition::query()->create([
            'requisition_no' => 'REQ-202612-0009',
            'requesting_unit_id' => $unitIgd->id,
            'warehouse_id' => $whMain->id,
            'request_type' => 'regular',
            'urgency' => 'high',
            'request_date' => Carbon::now()->subHours(4),
            'needed_date' => Carbon::today(),
            'status' => 'approved',
            'reason' => 'Tambahan Spuit Steril 3 ml ruang tindakan IGD',
            'requested_by' => $petugasUnitIgd->id,
            'approved_by' => $kepalaUnitIgd->id,
            'approved_at' => Carbon::now()->subHours(3),
        ]);
        $rlIgdSpuit = RequisitionLine::query()->create([
            'requisition_id' => $reqIgdSpuit->id,
            'item_id' => $itemSpuit->id,
            'unit_id' => $uomBox->id,
            'requested_qty' => 6,
            'approved_qty' => 6,
        ]);
        $dlvIgdInTransit = Delivery::query()->create([
            'delivery_no' => 'DLV-202612-0003',
            'requisition_id' => $reqIgdSpuit->id,
            'warehouse_id' => $whMain->id,
            'hospital_unit_id' => $unitIgd->id,
            'status' => 'ready_to_dispatch',
            'notes' => 'Pengiriman sore ke loket logistik IGD',
        ]);
        DeliveryLine::query()->create([
            'delivery_id' => $dlvIgdInTransit->id,
            'requisition_line_id' => $rlIgdSpuit->id,
            'item_id' => $itemSpuit->id,
            'batch_id' => $spuitBatch?->id,
            'quantity_sent' => 6,
        ]);
        $ledger->dispatchDelivery($dlvIgdInTransit, $petugasGudang);

        // Delivery #4: EXCEPTION status (discrepancy recorded during unit receipt at CSSD!)
        $pouchBatch = $itemPouch->batches()->first();
        $reqCssd = Requisition::query()->create([
            'requisition_no' => 'REQ-202612-0010',
            'requesting_unit_id' => $unitCssd->id,
            'warehouse_id' => $whMain->id,
            'request_type' => 'regular',
            'urgency' => 'normal',
            'request_date' => Carbon::now()->subDays(2),
            'needed_date' => Carbon::today()->subDay(),
            'status' => 'approved',
            'reason' => 'Kebutuhan Sterilization Pouch pengemasan instrumen bedah',
            'requested_by' => $petugasCssd->id,
            'approved_by' => $kaLogistik->id,
            'approved_at' => Carbon::now()->subDays(2)->addHour(),
        ]);
        $rlCssd = RequisitionLine::query()->create([
            'requisition_id' => $reqCssd->id,
            'item_id' => $itemPouch->id,
            'unit_id' => $uomPack->id,
            'requested_qty' => 5,
            'approved_qty' => 5,
        ]);
        $dlvCssd = Delivery::query()->create([
            'delivery_no' => 'DLV-202612-0004',
            'requisition_id' => $reqCssd->id,
            'warehouse_id' => $whMain->id,
            'hospital_unit_id' => $unitCssd->id,
            'status' => 'ready_to_dispatch',
        ]);
        $dlCssdLine = DeliveryLine::query()->create([
            'delivery_id' => $dlvCssd->id,
            'requisition_line_id' => $rlCssd->id,
            'item_id' => $itemPouch->id,
            'batch_id' => $pouchBatch?->id,
            'quantity_sent' => 5,
        ]);
        $ledger->dispatchDelivery($dlvCssd, $petugasGudang);
        $ledger->confirmUnitDelivery(
            $dlvCssd->fresh(),
            [$dlCssdLine->id => 4],
            $petugasCssd,
            [$dlCssdLine->id => '1 pack indikator berubah warna sebelum dipakai'],
            'Selisih 1 pack ditolak saat serah terima CSSD',
        );

        // Also seed current-month unit stocks & consumptions across ICU, Gizi, Farmasi, CSSD, Rawat Inap
        $dlvMulti = Delivery::query()->create([
            'delivery_no' => 'DLV-202612-0005',
            'warehouse_id' => $whMain->id,
            'hospital_unit_id' => $unitCssd->id,
            'status' => 'ready_to_dispatch',
        ]);
        $dlTape = DeliveryLine::query()->create([
            'delivery_id' => $dlvMulti->id,
            'item_id' => $itemTape->id,
            'quantity_sent' => 8,
        ]);
        $ledger->dispatchDelivery($dlvMulti, $petugasGudang);
        $ledger->confirmUnitDelivery($dlvMulti->fresh(), [$dlTape->id => 8], $petugasCssd);

        // Current-month consumptions so Laporan Keuangan & Pemakaian Unit show active numbers for every division
        $ledger->recordUnitConsumption($unitFarmasi, $itemNacl, 8, null, 'Dispensing resep infus pasien rawat inap', $petugasFarmasi);
        $ledger->recordUnitConsumption($unitIcu, $itemInfusSet, 2, null, 'Pemasangan jalur infus pasien ICU bed 3 & 5', $petugasIcu);
        $ledger->recordUnitConsumption($unitGizi, $itemSusu, 3, null, 'Pemberian diet enteral tinggi protein pasien HCU', $petugasGizi);
        $ledger->recordUnitConsumption($unitCssd, $itemTape, 2, null, 'Sterilisasi set instrumen bedah mayor', $petugasCssd);
        $ledger->recordUnitConsumption($unitRanap, $itemDisinfektan, 1, null, 'Dekontaminasi ruang isolasi Paviliun Melati', $petugasRanap);

        // 7. Returns (/returns — Both Unit-to-Warehouse & Warehouse-to-Supplier, Completed & Pending Inspection!)
        // Return #1: Unit -> Warehouse (Completed -> Quarantine)
        $retUnitDone = ReturnOrder::query()->create([
            'return_no' => 'RET-202612-0001',
            'return_type' => 'unit_to_warehouse',
            'hospital_unit_id' => $unitFarmasi->id,
            'warehouse_id' => $whMain->id,
            'reason' => '2 botol Cairan Infus NaCl ditemukan retak rambut pada leher botol',
            'status' => 'submitted',
            'requested_by' => $petugasFarmasi->id,
        ]);
        $ret1Line = ReturnLine::query()->create([
            'return_id' => $retUnitDone->id,
            'item_id' => $itemNacl->id,
            'quantity' => 2,
            'item_condition' => 'damaged',
            'disposition' => 'pending',
        ]);
        $ledger->inspectAndCompleteReturn($retUnitDone, [$ret1Line->id => 'quarantine'], $petugasGudang, 'Diterima di zona karantina untuk berita acara pemusnahan/klaim.');

        // Return #2: Unit -> Warehouse (Completed -> Restock to available stock)
        $retUnitRestock = ReturnOrder::query()->create([
            'return_no' => 'RET-202612-0002',
            'return_type' => 'unit_to_warehouse',
            'hospital_unit_id' => $unitCssd->id,
            'warehouse_id' => $whMain->id,
            'reason' => 'Kelebihan permintaan Sterilization Pouch ukuran 20 cm (segel utuh)',
            'status' => 'submitted',
            'requested_by' => $petugasCssd->id,
        ]);
        $ret2Line = ReturnLine::query()->create([
            'return_id' => $retUnitRestock->id,
            'item_id' => $itemPouch->id,
            'batch_id' => $pouchBatch?->id,
            'quantity' => 1,
            'item_condition' => 'good',
            'disposition' => 'pending',
        ]);
        $ledger->inspectAndCompleteReturn($retUnitRestock, [$ret2Line->id => 'restock'], $petugasGudang, 'Kemasan utuh & indikator steril baik, layak kembali ke rak utama.');

        // Return #3: Unit -> Warehouse (SUBMITTED — Pending warehouse inspection in UI!)
        $retUnitPending = ReturnOrder::query()->create([
            'return_no' => 'RET-202612-0003',
            'return_type' => 'unit_to_warehouse',
            'hospital_unit_id' => $unitIcu->id,
            'warehouse_id' => $whMain->id,
            'reason' => 'Pengembalian 1 box Infus Set Makro karena pasien dialihkan ke set mikro pediatrik',
            'status' => 'submitted',
            'requested_by' => $petugasIcu->id,
        ]);
        ReturnLine::query()->create([
            'return_id' => $retUnitPending->id,
            'item_id' => $itemInfusSet->id,
            'quantity' => 1,
            'item_condition' => 'wrong_spec',
            'disposition' => 'pending',
        ]);

        // Return #4: Warehouse -> Supplier (Completed — returning quarantined Infus Set to PT Medika)
        $retSupDone = ReturnOrder::query()->create([
            'return_no' => 'RET-202612-0004',
            'return_type' => 'warehouse_to_supplier',
            'warehouse_id' => $whMain->id,
            'supplier_id' => $supMedika->id,
            'goods_receipt_id' => $grPo3->id,
            'reason' => 'Retur klaim 2 box Infus Set kemasan lembap dari penerimaan GR-202612-0004',
            'status' => 'submitted',
            'requested_by' => $petugasGudang->id,
        ]);
        $ret4Line = ReturnLine::query()->create([
            'return_id' => $retSupDone->id,
            'item_id' => $itemInfusSet->id,
            'batch_id' => $infBatch?->id,
            'quantity' => 2,
            'item_condition' => 'damaged',
            'disposition' => 'pending',
        ]);
        $ledger->inspectAndCompleteReturn($retSupDone, [$ret4Line->id => 'return_supplier'], $kaLogistik, 'Diserahkan kepada ekspedisi PT Medika dengan tanda terima retur.');

        // Return #5: Warehouse -> Supplier (SUBMITTED — Pending inspection/completion!)
        $retSupPending = ReturnOrder::query()->create([
            'return_no' => 'RET-202612-0005',
            'return_type' => 'warehouse_to_supplier',
            'warehouse_id' => $whMain->id,
            'supplier_id' => $supGraha->id,
            'reason' => 'Pengajuan tukar guling 2 pack Kantong Limbah Kuning salah ukuran cetak',
            'status' => 'submitted',
            'requested_by' => $petugasGudang->id,
        ]);
        ReturnLine::query()->create([
            'return_id' => $retSupPending->id,
            'item_id' => $itemKantongLimbah->id,
            'quantity' => 2,
            'item_condition' => 'wrong_spec',
            'disposition' => 'pending',
        ]);

        // 8. Stock Opname, Stock Adjustments & Reversal Transaction (/warehouse/opnames, /reports?type=opname, /monitoring/fraud)
        // NOTE: Keep ATK-001 Paper physical_qty untouched at 85.0 (verified via 0-diff opname!) so LG-014 test stays 100% green!
        $paperBal = $ledger->getOrCreateBalance(Item::query()->where('item_code', 'ATK-001')->value('id'), 'warehouse', $whMain->id);
        $opnMatch = StockOpname::query()->create([
            'opname_no' => 'OPN-202612-0001',
            'warehouse_id' => $whMain->id,
            'opname_date' => Carbon::today()->subDays(5),
            'status' => 'approved',
            'counted_by' => $petugasGudang->id,
            'verified_by' => $kaLogistik->id,
            'verified_at' => Carbon::now()->subDays(5),
            'notes' => 'Cycle count mingguan zona ATK cocok 100%',
        ]);
        StockOpnameLine::query()->create([
            'stock_opname_id' => $opnMatch->id,
            'item_id' => $paperBal->item_id,
            'system_qty' => $paperBal->physical_qty,
            'physical_qty' => $paperBal->physical_qty,
            'difference_qty' => 0,
            'reason' => 'Sesuai fisik rak B02',
        ]);

        // Opname #2: Discrepancy Approved (-2 Botol Disinfektan pecah di gudang -> Adjustment Approved!)
        $disBal = \App\Models\InventoryBalance::query()
            ->where('item_id', $itemDisinfektan->id)
            ->where('location_type', 'warehouse')
            ->where('location_id', $whMain->id)
            ->where('physical_qty', '>=', 2)
            ->firstOrFail();
        $sysDis = $disBal->physical_qty;
        $physDis = max(0.0, $sysDis - 2);
        $opnApprovedDiff = StockOpname::query()->create([
            'opname_no' => 'OPN-202612-0002',
            'warehouse_id' => $whMain->id,
            'opname_date' => Carbon::today()->subDays(3),
            'status' => 'waiting_verification',
            'counted_by' => $petugasGudang->id,
            'notes' => 'Ditemukan 2 jeriken/botol disinfektan bocor di palet bawah',
        ]);
        StockOpnameLine::query()->create([
            'stock_opname_id' => $opnApprovedDiff->id,
            'item_id' => $itemDisinfektan->id,
            'batch_id' => $disBal->batch_id,
            'system_qty' => $sysDis,
            'physical_qty' => $physDis,
            'difference_qty' => -2,
            'reason' => 'Kemasan bocor & cairan menguap, dibuat berita acara kerusakan',
        ]);
        $adjApproved = StockAdjustment::query()->create([
            'adjustment_no' => 'ADJ-202612-0001',
            'location_type' => 'warehouse',
            'location_id' => $whMain->id,
            'stock_opname_id' => $opnApprovedDiff->id,
            'adjustment_type' => 'opname',
            'reason' => 'Rekonsiliasi selisih -2 Botol Disinfektan hasil Stok Opname OPN-202612-0002',
            'approval_status' => 'pending',
            'created_by' => $petugasGudang->id,
        ]);
        StockAdjustmentLine::query()->create([
            'stock_adjustment_id' => $adjApproved->id,
            'item_id' => $itemDisinfektan->id,
            'batch_id' => $disBal->batch_id,
            'qty_before' => $sysDis,
            'qty_change' => -2,
            'qty_after' => $physDis,
            'notes' => 'Penghapusan barang rusak terverifikasi',
        ]);
        $ledger->approveStockAdjustment($adjApproved, $kaLogistik, 'Disetujui sesuai BA pemeriksaan fisik gudang.');

        // Opname #3: Waiting Verification (+3 Pcs Autoclave Tape found -> Pending Stock Adjustment + triggers Stock Discrepancy Alert!)
        $tapeBal = $ledger->getOrCreateBalance($itemTape->id, 'warehouse', $whMain->id);
        $sysTape = $tapeBal->physical_qty;
        $opnPending = StockOpname::query()->create([
            'opname_no' => 'OPN-202612-0003',
            'warehouse_id' => $whMain->id,
            'opname_date' => Carbon::today(),
            'status' => 'waiting_verification',
            'counted_by' => $petugasGudang->id,
            'notes' => 'Selisih lebih +2 pcs ditemukan pada box transit CSSD',
        ]);
        StockOpnameLine::query()->create([
            'stock_opname_id' => $opnPending->id,
            'item_id' => $itemTape->id,
            'system_qty' => $sysTape,
            'physical_qty' => $sysTape + 2,
            'difference_qty' => 2,
            'reason' => '2 roll indikator belum tercatat saat relokasi rak',
        ]);
        $adjPending = StockAdjustment::query()->create([
            'adjustment_no' => 'ADJ-202612-0002',
            'location_type' => 'warehouse',
            'location_id' => $whMain->id,
            'stock_opname_id' => $opnPending->id,
            'adjustment_type' => 'opname',
            'reason' => 'Penyesuaian selisih +2 Pcs Autoclave Indicator Tape (OPN-202612-0003)',
            'approval_status' => 'pending',
            'created_by' => $petugasGudang->id,
        ]);
        StockAdjustmentLine::query()->create([
            'stock_adjustment_id' => $adjPending->id,
            'item_id' => $itemTape->id,
            'qty_before' => $sysTape,
            'qty_change' => 2,
            'qty_after' => $sysTape + 2,
            'notes' => 'Menunggu otorisasi Kepala Logistik',
        ]);

        // Seed a genuine Reversal Transaction (create a mistaken manual adjustment of -1 Pack Kantong Limbah, then reverse it!)
        $limbahBal = $ledger->getOrCreateBalance($itemKantongLimbah->id, 'warehouse', $whMain->id, ItemBatch::query()->where('batch_number', 'LMB-2026-K1')->value('id'));
        $adjMistake = StockAdjustment::query()->create([
            'adjustment_no' => 'ADJ-202612-0003',
            'location_type' => 'warehouse',
            'location_id' => $whMain->id,
            'adjustment_type' => 'correction',
            'reason' => 'Input koreksi salah pilih item kantong limbah',
            'approval_status' => 'pending',
            'created_by' => $petugasGudang->id,
        ]);
        StockAdjustmentLine::query()->create([
            'stock_adjustment_id' => $adjMistake->id,
            'item_id' => $itemKantongLimbah->id,
            'batch_id' => $limbahBal->batch_id,
            'qty_before' => $limbahBal->physical_qty,
            'qty_change' => -1,
            'qty_after' => $limbahBal->physical_qty - 1,
        ]);
        $mistakeTx = $ledger->approveStockAdjustment($adjMistake, $kaLogistik, 'Posting awal');
        $ledger->reverseTransaction($mistakeTx, 'Koreksi salah input kode barang — saldo dikembalikan utuh via reversal ledger', $kaLogistik);

        // 9. Sync Alerts + Seed Rich Alert Follow-up States (Acknowledged, In Progress, Resolved, & Price Anomaly!)
        $smart->syncAlerts();

        // Transition one alert to 'acknowledged' and one to 'in_progress' so all filter tabs on /monitoring/alerts have data
        $delayedPoAlert = InventoryAlert::query()->where('alert_type', 'delayed_po')->first();
        if ($delayedPoAlert !== null) {
            $delayedPoAlert->update(['status' => 'in_progress']);
            AlertAction::query()->create([
                'inventory_alert_id' => $delayedPoAlert->id,
                'action' => 'in_progress',
                'user_id' => $petugasPengadaan->id,
                'notes' => 'Sudah menghubungi ekspedisi PT Husada Steril, armada tiba besok pagi.',
                'action_date' => Carbon::now()->subHour(),
            ]);
        }

        $opnameAlert = InventoryAlert::query()->where('alert_type', 'stock_discrepancy')->first();
        if ($opnameAlert !== null) {
            $opnameAlert->update(['status' => 'acknowledged']);
            AlertAction::query()->create([
                'inventory_alert_id' => $opnameAlert->id,
                'action' => 'acknowledged',
                'user_id' => $kaLogistik->id,
                'notes' => 'Dijadwalkan verifikasi silang bersama tim SPI sore ini.',
                'action_date' => Carbon::now()->subMinutes(40),
            ]);
        }

        // Seed 1 Price Anomaly Alert (active) + 1 Historical Resolved Alert (so Resolved tab & KPI Avg Alert Response Time > 0!)
        InventoryAlert::query()->create([
            'alert_type' => 'price_anomaly',
            'priority' => 'warning',
            'item_id' => $itemPouch->id,
            'location_type' => 'warehouse',
            'location_id' => $whMain->id,
            'title' => 'Anomali Kenaikan Harga Beli — Sterilization Pouch Flat 20 cm',
            'message' => 'Kenaikan harga penawaran supplier +18.0% (Rp 195.000 → Rp 230.000/Pack) melewati ambang batas toleransi 15%.',
            'recommendation' => 'Tinjau ulang kontrak harga tahunan atau bandingkan kuotasi supplier pembanding sebelum menerbitkan PO baru.',
            'status' => 'new',
            'assigned_role' => 'kepala_logistik',
            'triggered_at' => Carbon::now()->subHours(5),
        ]);

        $resolvedAlert = InventoryAlert::query()->create([
            'alert_type' => 'low_stock',
            'priority' => 'warning',
            'item_id' => $itemNacl->id,
            'location_type' => 'warehouse',
            'location_id' => $whMain->id,
            'title' => 'Reorder Alert Terselesaikan — Cairan Infus NaCl 0.9% 500 ml',
            'message' => 'Stok sempat menyentuh 55 Botol (di bawah ROP 70 Botol) sebelum kedatangan PO-202612-0002.',
            'recommendation' => 'Telah dipenuhi melalui penerimaan GR-202612-0003 sejumlah 100 Botol.',
            'status' => 'resolved',
            'assigned_role' => 'petugas_pengadaan',
            'triggered_at' => Carbon::now()->subDays(5),
            'resolved_at' => Carbon::now()->subDays(4)->subHours(18),
            'resolved_by' => $kaLogistik->id,
            'resolution_notes' => 'Stok kembali aman setelah verifikasi GR-202612-0003.',
        ]);
        AlertAction::query()->create([
            'inventory_alert_id' => $resolvedAlert->id,
            'action' => 'resolved',
            'user_id' => $kaLogistik->id,
            'notes' => 'PO diterima tepat waktu, saldo mencukupi.',
            'action_date' => Carbon::now()->subDays(4)->subHours(18),
        ]);

        // 10. Rich Sensitive Audit Logs & Additional Team Messages across Channels
        $audit->record(
            'update_purchase_price',
            Item::class,
            $itemPouch->id,
            'Update harga CSSD-001: Rp 195.000 -> Rp 230.000 (Penyesuaian kurs bahan baku film medis)',
            'CSSD-001',
            ['standard_cost' => 195000],
            ['standard_cost' => 230000, 'pct_change' => 17.9],
            $petugasPengadaan,
        );
        $audit->record(
            'quarantine_batch',
            ItemBatch::class,
            ItemBatch::query()->where('batch_number', 'HRB-EXP-2026')->value('id'),
            'Sistem mendeteksi & memblokir otomatis Batch HRB-EXP-2026 karena melewati tanggal kedaluwarsa',
            'HRB-EXP-2026',
            ['status' => 'active'],
            ['status' => 'expired'],
            $kaLogistik,
        );
        $audit->record(
            'update_user_rbac',
            User::class,
            $petugasGudang->id,
            'Verifikasi penugasan lokasi Gudang Utama Logistik (GDG-UTM) pada akun Petugas Gudang',
            null,
            ['warehouse_id' => $whMain->id],
            ['warehouse_id' => $whMain->id],
            $admin,
        );

        // Extra Team Chat messages for remaining roles (manajemen, auditor, admin, petugas_pengadaan)
        $extraMessages = [
            ['sender_id' => $kaLogistik->id, 'target_role' => 'manajemen', 'message' => 'Laporan valuasi aset & belanja PO bulan berjalan siap ditinjau di menu Laporan Keuangan.'],
            ['sender_id' => $admin->id, 'target_role' => 'auditor', 'message' => 'Seluruh jejak opname OPN-202612-0002 & transaksi pembalik sudah tercatat di Anti-Fraud Monitor.'],
            ['sender_id' => $kaLogistik->id, 'target_role' => 'petugas_pengadaan', 'message' => 'PR-202612-0003 sudah saya ACC, silakan lanjutkan penerbitan PO ke supplier.'],
        ];
        foreach ($extraMessages as $msg) {
            TeamMessage::query()->create($msg);
        }

        // Mark 1 completed task example so workspace shows both active and completed tasks
        RoleTask::query()->create([
            'target_role' => 'kepala_logistik',
            'title' => 'ACC Purchase Requisition Nutrisi & Limbah (PR-202612-0003)',
            'priority' => 'normal',
            'due_date' => Carbon::today()->subDay(),
            'is_completed' => true,
            'completed_by' => $kaLogistik->id,
            'completed_at' => Carbon::now()->subDay(),
            'created_by' => $petugasPengadaan->id,
        ]);
    }
}
