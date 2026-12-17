<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\Delivery;
use App\Models\DeliveryLine;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptLine;
use App\Models\HospitalUnit;
use App\Models\InventoryParameter;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderLine;
use App\Models\PurchaseRequisition;
use App\Models\PurchaseRequisitionLine;
use App\Models\Requisition;
use App\Models\RequisitionLine;
use App\Models\RoleTask;
use App\Models\Supplier;
use App\Models\SystemSetting;
use App\Models\TeamMessage;
use App\Models\UnitOfMeasure;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseLocation;
use App\Services\SmartInventoryService;
use App\Services\StockLedgerService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed realistic hospital logistics data including Scenarios A, B, C, and D (Bab 16).
     */
    public function run(): void
    {
        // 1. System Settings
        $defaultSettings = [
            ['setting_key' => 'expiry_alert_days', 'setting_group' => 'monitoring', 'setting_label' => 'Horizon Peringatan Kedaluwarsa (Hari)', 'setting_value' => '90', 'value_type' => 'int', 'description' => 'Batch dengan sisa masa berlaku di bawah nilai ini akan masuk pemantauan Expiry Alert.'],
            ['setting_key' => 'requisition_sla_hours', 'setting_group' => 'workflow', 'setting_label' => 'SLA Persetujuan Permintaan Unit (Jam)', 'setting_value' => '24', 'value_type' => 'int', 'description' => 'Batas waktu maksimal sebelum sistem memicu alert permintaan tertunda.'],
            ['setting_key' => 'allow_non_po_receipt', 'setting_group' => 'procurement', 'setting_label' => 'Izinkan Penerimaan Non-PO / Hibah', 'setting_value' => 'true', 'value_type' => 'bool', 'description' => 'Mengizinkan pencatatan barang masuk darurat atau hibah tanpa referensi PO.'],
            ['setting_key' => 'enable_unit_consumption_tracking', 'setting_group' => 'unit', 'setting_label' => 'Aktifkan Pencatatan Konsumsi Aktual Unit', 'setting_value' => 'true', 'value_type' => 'bool', 'description' => 'Memungkinkan petugas unit mencatat penggunaan harian untuk akurasi ROP.'],
        ];
        foreach ($defaultSettings as $st) {
            SystemSetting::query()->updateOrCreate(['setting_key' => $st['setting_key']], $st);
        }

        // 2. Units of Measure & Categories (Bab 1.3)
        $uomBox = UnitOfMeasure::query()->firstOrCreate(['code' => 'BOX'], ['name' => 'Box', 'description' => 'Kemasan kotak standar']);
        $uomPcs = UnitOfMeasure::query()->firstOrCreate(['code' => 'PCS'], ['name' => 'Pcs', 'description' => 'Satuan terkecil buah/lembar']);
        $uomPack = UnitOfMeasure::query()->firstOrCreate(['code' => 'PACK'], ['name' => 'Pack', 'description' => 'Kemasan pak']);
        $uomBtl = UnitOfMeasure::query()->firstOrCreate(['code' => 'BTL'], ['name' => 'Botol', 'description' => 'Kemasan botol cairan']);
        $uomRim = UnitOfMeasure::query()->firstOrCreate(['code' => 'RIM'], ['name' => 'Rim', 'description' => '500 lembar kertas']);
        $uomSet = UnitOfMeasure::query()->firstOrCreate(['code' => 'SET'], ['name' => 'Set', 'description' => 'Set perlengkapan linen/medis']);

        $catBmhp = ItemCategory::query()->firstOrCreate(['code' => 'BMHP'], ['name' => 'Bahan Medis Habis Pakai (BMHP)', 'description' => 'Sarung tangan, masker, kasa steril, spuit, apron']);
        $catAtk = ItemCategory::query()->firstOrCreate(['code' => 'ATK'], ['name' => 'Alat Tulis Kantor (ATK)', 'description' => 'Kertas rekam medis, label gelang pasien, tinta']);
        $catLinen = ItemCategory::query()->firstOrCreate(['code' => 'LINEN'], ['name' => 'Linen & Tekstil Rumah Sakit', 'description' => 'Sprei tempat tidur pasien, duk operasi, baju pasien']);
        $catSanitasi = ItemCategory::query()->firstOrCreate(['code' => 'SANITASI'], ['name' => 'Bahan Kebersihan & Sanitasi', 'description' => 'Antiseptik, disinfektan permukaan, kantong limbah infeksius']);
        $catDapur = ItemCategory::query()->firstOrCreate(['code' => 'GIZI'], ['name' => 'Bahan Makanan & Kebutuhan Dapur', 'description' => 'Bahan pangan kering dan kemasan nutrisi pasien']);

        // 3. Warehouses & Storage Racks
        $whMain = Warehouse::query()->firstOrCreate(
            ['code' => 'GDG-UTM'],
            ['name' => 'Gudang Utama Logistik', 'warehouse_type' => 'main', 'pic_name' => 'Hendra Wijaya, S.Farm', 'location' => 'Gedung Penunjang Lt. 1']
        );
        $whSat = Warehouse::query()->firstOrCreate(
            ['code' => 'GDG-SAT'],
            ['name' => 'Gudang Satelit Bedah & Darurat', 'warehouse_type' => 'satellite', 'pic_name' => 'Dedi Kurniawan, A.Md', 'location' => 'Gedung IGD & OK Lt. 2']
        );
        $whKarantina = Warehouse::query()->firstOrCreate(
            ['code' => 'GDG-KRN'],
            ['name' => 'Area Karantina & Barang Tidak Layak', 'warehouse_type' => 'quarantine', 'pic_name' => 'Tim Mutu Logistik', 'location' => 'Gedung Penunjang Zona Merah']
        );

        $rackA1 = WarehouseLocation::query()->firstOrCreate(
            ['warehouse_id' => $whMain->id, 'location_code' => 'RAK-BMHP-A01'],
            ['area_name' => 'Zona Steril BMHP', 'rack_code' => 'A01', 'bin_code' => '01', 'is_quarantine_zone' => false]
        );
        WarehouseLocation::query()->firstOrCreate(
            ['warehouse_id' => $whMain->id, 'location_code' => 'RAK-UMUM-B02'],
            ['area_name' => 'Zona ATK & Linen', 'rack_code' => 'B02', 'bin_code' => '01', 'is_quarantine_zone' => false]
        );
        WarehouseLocation::query()->firstOrCreate(
            ['warehouse_id' => $whMain->id, 'location_code' => 'ZONA-KARANTINA-Q1'],
            ['area_name' => 'Ruang Karantina Terkunci', 'rack_code' => 'Q01', 'bin_code' => '99', 'is_quarantine_zone' => true]
        );

        // 4. Hospital Units
        $unitIgd = HospitalUnit::query()->firstOrCreate(
            ['unit_code' => 'UNT-IGD'],
            ['unit_name' => 'Instalasi Gawat Darurat (IGD)', 'unit_type' => 'igd', 'pic_name' => 'dr. Pratama, Sp.EM', 'track_consumption' => true, 'auto_replenish_enabled' => true]
        );
        $unitRanap = HospitalUnit::query()->firstOrCreate(
            ['unit_code' => 'UNT-RNP'],
            ['unit_name' => 'Rawat Inap Paviliun Melati', 'unit_type' => 'rawat_inap', 'pic_name' => 'Ns. Sari Dewi, S.Kep', 'track_consumption' => true, 'auto_replenish_enabled' => true]
        );
        $unitIcu = HospitalUnit::query()->firstOrCreate(
            ['unit_code' => 'UNT-ICU'],
            ['unit_name' => 'Instalasi Care Unit (ICU & OK)', 'unit_type' => 'icu', 'pic_name' => 'dr. Anita, Sp.An', 'track_consumption' => true, 'auto_replenish_enabled' => true]
        );
        $unitGizi = HospitalUnit::query()->firstOrCreate(
            ['unit_code' => 'UNT-GZI'],
            ['unit_name' => 'Instalasi Gizi & Dapur', 'unit_type' => 'penunjang', 'pic_name' => 'Lestari, S.Gz', 'track_consumption' => true, 'auto_replenish_enabled' => false]
        );
        $unitFarmasi = HospitalUnit::query()->firstOrCreate(
            ['unit_code' => 'UNT-FRM'],
            ['unit_name' => 'Instalasi Farmasi RS', 'unit_type' => 'farmasi', 'pic_name' => 'apt. Nadia Kusuma, S.Farm', 'track_consumption' => true, 'auto_replenish_enabled' => true]
        );
        $unitCssd = HospitalUnit::query()->firstOrCreate(
            ['unit_code' => 'UNT-CSSD'],
            ['unit_name' => 'CSSD & Sterilisasi Sentral', 'unit_type' => 'cssd', 'pic_name' => 'Yudi Prasetyo, A.Md', 'track_consumption' => true, 'auto_replenish_enabled' => true]
        );

        // 5. All 8 RBAC Demo Users (Bab 3)
        $password = Hash::make('password');
        $admin = User::query()->updateOrCreate(['email' => 'admin@simrs.local'], [
            'name' => 'Arif Rahman (Admin SIMRS)', 'password' => $password, 'role' => UserRole::Admin, 'can_access_all_locations' => true, 'is_active' => true,
        ]);
        $kaLogistik = User::query()->updateOrCreate(['email' => 'kepala.logistik@simrs.local'], [
            'name' => 'dr. Budi Santoso, MARS', 'password' => $password, 'role' => UserRole::KepalaLogistik, 'warehouse_id' => $whMain->id, 'can_access_all_locations' => true, 'is_active' => true,
        ]);
        $petugasGudang = User::query()->updateOrCreate(['email' => 'gudang@simrs.local'], [
            'name' => 'Hendra Wijaya (Gudang)', 'password' => $password, 'role' => UserRole::PetugasGudang, 'warehouse_id' => $whMain->id, 'can_access_all_locations' => false, 'is_active' => true,
        ]);
        $petugasPengadaan = User::query()->updateOrCreate(['email' => 'pengadaan@simrs.local'], [
            'name' => 'Maya Putri (Pengadaan)', 'password' => $password, 'role' => UserRole::PetugasPengadaan, 'warehouse_id' => $whMain->id, 'can_access_all_locations' => true, 'is_active' => true,
        ]);
        $kepalaUnitIgd = User::query()->updateOrCreate(['email' => 'kepala.igd@simrs.local'], [
            'name' => 'dr. Pratama (Ka. IGD)', 'password' => $password, 'role' => UserRole::KepalaUnit, 'hospital_unit_id' => $unitIgd->id, 'can_access_all_locations' => false, 'is_active' => true,
        ]);
        $petugasUnitIgd = User::query()->updateOrCreate(['email' => 'perawat.igd@simrs.local'], [
            'name' => 'Ns. Riko Saputra (IGD)', 'password' => $password, 'role' => UserRole::PetugasUnit, 'hospital_unit_id' => $unitIgd->id, 'can_access_all_locations' => false, 'is_active' => true,
        ]);
        $petugasUnitRanap = User::query()->updateOrCreate(['email' => 'perawat.ranap@simrs.local'], [
            'name' => 'Ns. Sari Dewi (Rawat Inap)', 'password' => $password, 'role' => UserRole::PetugasUnit, 'hospital_unit_id' => $unitRanap->id, 'can_access_all_locations' => false, 'is_active' => true,
        ]);
        $petugasUnitIcu = User::query()->updateOrCreate(['email' => 'perawat.icu@simrs.local'], [
            'name' => 'Ns. Dimas Putra (ICU & OK)', 'password' => $password, 'role' => UserRole::PetugasUnit, 'hospital_unit_id' => $unitIcu->id, 'can_access_all_locations' => false, 'is_active' => true,
        ]);
        $petugasUnitGizi = User::query()->updateOrCreate(['email' => 'petugas.gizi@simrs.local'], [
            'name' => 'Lestari (Instalasi Gizi)', 'password' => $password, 'role' => UserRole::PetugasUnit, 'hospital_unit_id' => $unitGizi->id, 'can_access_all_locations' => false, 'is_active' => true,
        ]);
        $petugasUnitFarmasi = User::query()->updateOrCreate(['email' => 'petugas.farmasi@simrs.local'], [
            'name' => 'apt. Nadia (Farmasi)', 'password' => $password, 'role' => UserRole::PetugasUnit, 'hospital_unit_id' => $unitFarmasi->id, 'can_access_all_locations' => false, 'is_active' => true,
        ]);
        $petugasUnitCssd = User::query()->updateOrCreate(['email' => 'petugas.cssd@simrs.local'], [
            'name' => 'Yudi Prasetyo (CSSD)', 'password' => $password, 'role' => UserRole::PetugasUnit, 'hospital_unit_id' => $unitCssd->id, 'can_access_all_locations' => false, 'is_active' => true,
        ]);
        User::query()->updateOrCreate(['email' => 'manajemen@simrs.local'], [
            'name' => 'Direktur Operasional RS', 'password' => $password, 'role' => UserRole::Manajemen, 'can_access_all_locations' => true, 'is_active' => true,
        ]);
        User::query()->updateOrCreate(['email' => 'auditor@simrs.local'], [
            'name' => 'SPI / Auditor Internal', 'password' => $password, 'role' => UserRole::Auditor, 'can_access_all_locations' => true, 'is_active' => true,
        ]);

        // 6. Suppliers
        $supMedika = Supplier::query()->firstOrCreate(['code' => 'SUP-001'], [
            'name' => 'PT Medika Alkesindo Jaya', 'contact_person' => 'Bpk. Antonius', 'phone' => '021-5550192', 'email' => 'order@medikaalkes.co.id',
            'address' => 'Kawasan Industri Pulogadung Jakarta', 'license_number' => 'PAK-3172-2025', 'supplied_categories' => 'BMHP, Sanitasi Medis', 'lead_time_days' => 4,
        ]);
        $supSteril = Supplier::query()->firstOrCreate(['code' => 'SUP-002'], [
            'name' => 'PT Husada Steril Nusantara', 'contact_person' => 'Ibu Ratna', 'phone' => '021-8891203', 'email' => 'sales@husadasteril.id',
            'address' => 'Jl. Raya Bekasi Km 22', 'license_number' => 'PAK-9012-2025', 'supplied_categories' => 'Kasa Steril, Linen Medis', 'lead_time_days' => 3,
        ]);
        $supGraha = Supplier::query()->firstOrCreate(['code' => 'SUP-003'], [
            'name' => 'CV Graha Sarana Rumah Sakit', 'contact_person' => 'Bpk. Lukman', 'phone' => '022-7319022', 'email' => 'info@grahasarana.id',
            'address' => 'Jl. Soekarno Hatta Bandung', 'license_number' => 'SIUP-4410-2024', 'supplied_categories' => 'ATK, Kebersihan, Gizi', 'lead_time_days' => 5,
        ]);

        // 7. Master Items covering Scenarios A, B, C, D + Slow/Non-moving
        $itemGloves = Item::query()->firstOrCreate(['item_code' => 'BMHP-001'], [
            'name' => 'Sarung Tangan Medis Nitrile (Box 100)', 'category_id' => $catBmhp->id, 'specification' => 'Powder-free nitrile examination gloves isi 100 pcs/box',
            'base_unit_id' => $uomBox->id, 'purchase_unit_id' => $uomBox->id, 'conversion_factor' => 1, 'barcode' => '899100200001',
            'has_batch' => true, 'has_expiry' => true, 'storage_requirement' => 'Suhu ruang < 28°C', 'standard_cost' => 68000,
            'default_warehouse_id' => $whMain->id, 'preferred_supplier_id' => $supMedika->id, 'is_critical' => true, 'status' => 'active',
        ]);
        $itemMask = Item::query()->firstOrCreate(['item_code' => 'BMHP-002'], [
            'name' => 'Masker Bedah Medis 3-Ply Earloop', 'category_id' => $catBmhp->id, 'specification' => 'BFE >= 98%, isi 50 pcs/box',
            'base_unit_id' => $uomBox->id, 'purchase_unit_id' => $uomBox->id, 'conversion_factor' => 1, 'barcode' => '899100200002',
            'has_batch' => true, 'has_expiry' => true, 'storage_requirement' => 'Kering & bersih', 'standard_cost' => 35000,
            'default_warehouse_id' => $whMain->id, 'preferred_supplier_id' => $supMedika->id, 'is_critical' => true, 'status' => 'active',
        ]);
        $itemGauze = Item::query()->firstOrCreate(['item_code' => 'BMHP-003'], [
            'name' => 'Kasa Steril Hidrofil 16x16 cm', 'category_id' => $catBmhp->id, 'specification' => 'Steril EO gas, 16 lembar/box',
            'base_unit_id' => $uomBox->id, 'purchase_unit_id' => $uomBox->id, 'conversion_factor' => 1, 'barcode' => '899100200003',
            'has_batch' => true, 'has_expiry' => true, 'storage_requirement' => 'Zona steril kering', 'standard_cost' => 18500,
            'default_warehouse_id' => $whMain->id, 'preferred_supplier_id' => $supSteril->id, 'is_critical' => true, 'status' => 'active',
        ]);
        $itemHandrub = Item::query()->firstOrCreate(['item_code' => 'SNT-001'], [
            'name' => 'Cairan Antiseptik Handrub 500 ml', 'category_id' => $catSanitasi->id, 'specification' => 'Chlorhexidine 0.5% + Alcohol 70%',
            'base_unit_id' => $uomBtl->id, 'purchase_unit_id' => $uomBtl->id, 'conversion_factor' => 1, 'barcode' => '899100200004',
            'has_batch' => true, 'has_expiry' => true, 'storage_requirement' => 'Jauhkan dari panas/api (< 25°C)', 'standard_cost' => 42000,
            'default_warehouse_id' => $whMain->id, 'preferred_supplier_id' => $supMedika->id, 'is_critical' => false, 'status' => 'active',
        ]);
        $itemApron = Item::query()->firstOrCreate(['item_code' => 'BMHP-004'], [
            'name' => 'Apron Medis Pelindung Sekali Pakai', 'category_id' => $catBmhp->id, 'specification' => 'PE waterproof isi 25 pcs/pack',
            'base_unit_id' => $uomPack->id, 'purchase_unit_id' => $uomPack->id, 'conversion_factor' => 1, 'barcode' => '899100200005',
            'has_batch' => true, 'has_expiry' => true, 'standard_cost' => 55000,
            'default_warehouse_id' => $whMain->id, 'preferred_supplier_id' => $supSteril->id, 'is_critical' => true, 'status' => 'active',
        ]);
        $itemLinen = Item::query()->firstOrCreate(['item_code' => 'LIN-001'], [
            'name' => 'Set Sprei & Sarung Bantal Pasien Standar', 'category_id' => $catLinen->id, 'specification' => 'Katun anti-bakteri hijau medis',
            'base_unit_id' => $uomSet->id, 'conversion_factor' => 1, 'barcode' => '899100200006',
            'has_batch' => false, 'has_expiry' => false, 'standard_cost' => 145000,
            'default_warehouse_id' => $whMain->id, 'preferred_supplier_id' => $supSteril->id, 'is_critical' => false, 'status' => 'active',
        ]);
        $itemPaper = Item::query()->firstOrCreate(['item_code' => 'ATK-001'], [
            'name' => 'Kertas Formulir Rekam Medis A4 80gsm', 'category_id' => $catAtk->id, 'specification' => '500 lembar/rim',
            'base_unit_id' => $uomRim->id, 'conversion_factor' => 1, 'barcode' => '899100200007',
            'has_batch' => false, 'has_expiry' => false, 'standard_cost' => 52000,
            'default_warehouse_id' => $whMain->id, 'preferred_supplier_id' => $supGraha->id, 'is_critical' => false, 'status' => 'active',
        ]);
        $itemSpuit = Item::query()->firstOrCreate(['item_code' => 'BMHP-005'], [
            'name' => 'Spuit Steril 3 ml Luer Lock (Box 100)', 'category_id' => $catBmhp->id, 'specification' => 'Disposable syringe 3ml needle 23G',
            'base_unit_id' => $uomBox->id, 'purchase_unit_id' => $uomBox->id, 'conversion_factor' => 1, 'barcode' => '899100200008',
            'has_batch' => true, 'has_expiry' => true, 'standard_cost' => 82000,
            'default_warehouse_id' => $whMain->id, 'preferred_supplier_id' => $supMedika->id, 'is_critical' => true, 'status' => 'active',
        ]);
        $itemInfusSet = Item::query()->firstOrCreate(['item_code' => 'BMHP-006'], [
            'name' => 'Infus Set Makro Dewasa Steril', 'category_id' => $catBmhp->id, 'specification' => '20 drops/ml, air-vented spike',
            'base_unit_id' => $uomBox->id, 'purchase_unit_id' => $uomBox->id, 'conversion_factor' => 1, 'barcode' => '899100200009',
            'has_batch' => true, 'has_expiry' => true, 'standard_cost' => 115000,
            'default_warehouse_id' => $whMain->id, 'preferred_supplier_id' => $supMedika->id, 'is_critical' => true, 'status' => 'active',
        ]);
        $itemNacl = Item::query()->firstOrCreate(['item_code' => 'FRM-001'], [
            'name' => 'Cairan Infus NaCl 0.9% 500 ml', 'category_id' => $catBmhp->id, 'specification' => 'Larutan isotonis steril infus intravena',
            'base_unit_id' => $uomBtl->id, 'purchase_unit_id' => $uomBtl->id, 'conversion_factor' => 1, 'barcode' => '899100200010',
            'has_batch' => true, 'has_expiry' => true, 'standard_cost' => 14500,
            'default_warehouse_id' => $whMain->id, 'preferred_supplier_id' => $supMedika->id, 'is_critical' => true, 'status' => 'active',
        ]);
        $itemPouch = Item::query()->firstOrCreate(['item_code' => 'CSSD-001'], [
            'name' => 'Sterilization Pouch Flat 20 cm x 200 m', 'category_id' => $catBmhp->id, 'specification' => 'Medical grade paper + film indikator steam/EO',
            'base_unit_id' => $uomPack->id, 'purchase_unit_id' => $uomPack->id, 'conversion_factor' => 1, 'barcode' => '899100200011',
            'has_batch' => true, 'has_expiry' => true, 'standard_cost' => 230000,
            'default_warehouse_id' => $whMain->id, 'preferred_supplier_id' => $supSteril->id, 'is_critical' => false, 'status' => 'active',
        ]);
        $itemTape = Item::query()->firstOrCreate(['item_code' => 'CSSD-002'], [
            'name' => 'Autoclave Indicator Tape 19 mm', 'category_id' => $catBmhp->id, 'specification' => 'Indikator kimia eksternal sterilisasi uap',
            'base_unit_id' => $uomPcs->id, 'purchase_unit_id' => $uomPcs->id, 'conversion_factor' => 1, 'barcode' => '899100200012',
            'has_batch' => false, 'has_expiry' => false, 'standard_cost' => 48000,
            'default_warehouse_id' => $whMain->id, 'preferred_supplier_id' => $supSteril->id, 'is_critical' => false, 'status' => 'active',
        ]);
        $itemSusu = Item::query()->firstOrCreate(['item_code' => 'GIZI-001'], [
            'name' => 'Susu Nutrisi Klinis Tinggi Protein 400 g', 'category_id' => $catDapur->id, 'specification' => 'Formula enteral pasien rawat inap',
            'base_unit_id' => $uomBox->id, 'purchase_unit_id' => $uomBox->id, 'conversion_factor' => 1, 'barcode' => '899100200013',
            'has_batch' => true, 'has_expiry' => true, 'standard_cost' => 95000,
            'default_warehouse_id' => $whMain->id, 'preferred_supplier_id' => $supGraha->id, 'is_critical' => false, 'status' => 'active',
        ]);
        $itemDisinfektan = Item::query()->firstOrCreate(['item_code' => 'SNT-002'], [
            'name' => 'Disinfektan Lantai Medis Konsentrat 5 L', 'category_id' => $catSanitasi->id, 'specification' => 'Quaternary ammonium hospital grade',
            'base_unit_id' => $uomBtl->id, 'purchase_unit_id' => $uomBtl->id, 'conversion_factor' => 1, 'barcode' => '899100200014',
            'has_batch' => true, 'has_expiry' => true, 'standard_cost' => 165000,
            'default_warehouse_id' => $whMain->id, 'preferred_supplier_id' => $supGraha->id, 'is_critical' => false, 'status' => 'active',
        ]);

        // 8. Inventory Parameters matching Bab 5.10.B & Bab 16 Scenarios
        // Skenario A: Sarung Tangan Medis di Gudang Utama -> daily=5, LT=4, Safety=10 -> ROP=30, Target=130 (usulan PR = 100 saat stok=30!)
        InventoryParameter::query()->updateOrCreate(
            ['item_id' => $itemGloves->id, 'location_type' => 'warehouse', 'location_id' => $whMain->id],
            ['min_stock' => 20, 'max_stock' => 130, 'safety_stock' => 10, 'lead_time_days' => 4, 'daily_usage_rate' => 5, 'usage_source' => 'manual', 'reorder_point' => 30, 'target_stock' => 130]
        );
        InventoryParameter::query()->updateOrCreate(
            ['item_id' => $itemMask->id, 'location_type' => 'warehouse', 'location_id' => $whMain->id],
            ['min_stock' => 30, 'max_stock' => 150, 'safety_stock' => 20, 'lead_time_days' => 4, 'daily_usage_rate' => 6, 'usage_source' => 'manual', 'reorder_point' => 44, 'target_stock' => 150]
        );
        InventoryParameter::query()->updateOrCreate(
            ['item_id' => $itemGauze->id, 'location_type' => 'warehouse', 'location_id' => $whMain->id],
            ['min_stock' => 25, 'max_stock' => 120, 'safety_stock' => 15, 'lead_time_days' => 3, 'daily_usage_rate' => 4, 'usage_source' => 'manual', 'reorder_point' => 27, 'target_stock' => 120]
        );
        InventoryParameter::query()->updateOrCreate(
            ['item_id' => $itemApron->id, 'location_type' => 'warehouse', 'location_id' => $whMain->id],
            ['min_stock' => 15, 'max_stock' => 80, 'safety_stock' => 10, 'lead_time_days' => 3, 'daily_usage_rate' => 3, 'usage_source' => 'manual', 'reorder_point' => 19, 'target_stock' => 80]
        );
        InventoryParameter::query()->updateOrCreate(
            ['item_id' => $itemApron->id, 'location_type' => 'warehouse', 'location_id' => $whSat->id],
            ['min_stock' => 5, 'max_stock' => 40, 'safety_stock' => 5, 'lead_time_days' => 3, 'daily_usage_rate' => 1, 'usage_source' => 'manual', 'reorder_point' => 8, 'target_stock' => 40]
        );

        // Skenario B: IGD minimum stock 10 box, target 30 box
        InventoryParameter::query()->updateOrCreate(
            ['item_id' => $itemMask->id, 'location_type' => 'unit', 'location_id' => $unitIgd->id],
            ['min_stock' => 10, 'max_stock' => 30, 'safety_stock' => 5, 'lead_time_days' => 1, 'daily_usage_rate' => 3, 'usage_source' => 'manual', 'reorder_point' => 10, 'target_stock' => 30]
        );
        InventoryParameter::query()->updateOrCreate(
            ['item_id' => $itemGloves->id, 'location_type' => 'unit', 'location_id' => $unitIgd->id],
            ['min_stock' => 10, 'max_stock' => 25, 'safety_stock' => 5, 'lead_time_days' => 1, 'daily_usage_rate' => 2.5, 'usage_source' => 'manual', 'reorder_point' => 10, 'target_stock' => 25]
        );
        InventoryParameter::query()->updateOrCreate(
            ['item_id' => $itemGauze->id, 'location_type' => 'unit', 'location_id' => $unitRanap->id],
            ['min_stock' => 8, 'max_stock' => 24, 'safety_stock' => 4, 'lead_time_days' => 1, 'daily_usage_rate' => 2, 'usage_source' => 'manual', 'reorder_point' => 8, 'target_stock' => 24]
        );

        // Only run transactional seeding once so re-seeding is idempotent
        if (GoodsReceipt::query()->exists()) {
            $this->call(ComprehensiveDummyDataSeeder::class);

            return;
        }

        /** @var StockLedgerService $ledger */
        $ledger = app(StockLedgerService::class);
        /** @var SmartInventoryService $smart */
        $smart = app(SmartInventoryService::class);

        // 9. Seed Verified Goods Receipts to establish single-source-of-truth Warehouse Balances & Batches
        $gr1 = GoodsReceipt::query()->create([
            'receipt_no' => 'GR-202612-0001',
            'is_non_po' => true,
            'supplier_id' => $supMedika->id,
            'warehouse_id' => $whMain->id,
            'receipt_date' => Carbon::now()->subDays(10),
            'delivery_note_no' => 'SJ-MDK-8801',
            'status' => 'draft',
            'received_by' => $petugasGudang->id,
            'inspection_notes' => 'Saldo awal terverifikasi sistem logistik',
        ]);

        // Skenario A: 30 box Sarung Tangan Medis di Gudang Utama (tepat di ROP = 30!) + 15 box untuk didistribusikan ke IGD
        GoodsReceiptLine::query()->create([
            'goods_receipt_id' => $gr1->id, 'item_id' => $itemGloves->id, 'batch_number' => 'GLV-2027-01',
            'expiry_date' => Carbon::today()->addMonths(10), 'warehouse_location_id' => $rackA1->id,
            'ordered_qty' => 45, 'received_qty' => 45, 'accepted_qty' => 45, 'unit_price' => 68000, 'item_condition' => 'good',
        ]);
        // Skenario B: 105 box Masker Bedah di Gudang Utama (5 dikirim ke IGD -> Gudang Utama = 100 box, IGD = 5 box < min 10!)
        GoodsReceiptLine::query()->create([
            'goods_receipt_id' => $gr1->id, 'item_id' => $itemMask->id, 'batch_number' => 'MSK-2027-04',
            'expiry_date' => Carbon::today()->addMonths(14), 'warehouse_location_id' => $rackA1->id,
            'ordered_qty' => 105, 'received_qty' => 105, 'accepted_qty' => 105, 'unit_price' => 35000, 'item_condition' => 'good',
        ]);
        // Skenario C: Kasa Steril Batch B001 (20 box, kedaluwarsa 7 hari lagi / 15 Des 2026!) + Batch B002 (60 box, kedaluwarsa 9 bulan lagi)
        GoodsReceiptLine::query()->create([
            'goods_receipt_id' => $gr1->id, 'item_id' => $itemGauze->id, 'batch_number' => 'B001',
            'expiry_date' => Carbon::today()->addDays(7), 'warehouse_location_id' => $rackA1->id,
            'ordered_qty' => 20, 'received_qty' => 20, 'accepted_qty' => 20, 'unit_price' => 18500, 'item_condition' => 'good',
        ]);
        GoodsReceiptLine::query()->create([
            'goods_receipt_id' => $gr1->id, 'item_id' => $itemGauze->id, 'batch_number' => 'B002',
            'expiry_date' => Carbon::today()->addMonths(9), 'warehouse_location_id' => $rackA1->id,
            'ordered_qty' => 60, 'received_qty' => 60, 'accepted_qty' => 60, 'unit_price' => 18500, 'item_condition' => 'good',
        ]);
        // Handrub batch aktif + 1 batch lama yang sudah melewati tanggal kedaluwarsa (simulasi deteksi expired otomatis)
        GoodsReceiptLine::query()->create([
            'goods_receipt_id' => $gr1->id, 'item_id' => $itemHandrub->id, 'batch_number' => 'HRB-2027-02',
            'expiry_date' => Carbon::today()->addDays(48), 'warehouse_location_id' => $rackA1->id,
            'ordered_qty' => 40, 'received_qty' => 40, 'accepted_qty' => 40, 'unit_price' => 42000, 'item_condition' => 'good',
        ]);
        // Skenario D: Apron Medis kritis di Gudang Utama (hanya 4 pack < safety stock 10)
        GoodsReceiptLine::query()->create([
            'goods_receipt_id' => $gr1->id, 'item_id' => $itemApron->id, 'batch_number' => 'APR-MAIN-01',
            'expiry_date' => Carbon::today()->addMonths(12), 'warehouse_location_id' => $rackA1->id,
            'ordered_qty' => 4, 'received_qty' => 4, 'accepted_qty' => 4, 'unit_price' => 55000, 'item_condition' => 'good',
        ]);
        // Non-moving items for Phase 3 Slow/Non-Moving analytics
        GoodsReceiptLine::query()->create([
            'goods_receipt_id' => $gr1->id, 'item_id' => $itemLinen->id,
            'ordered_qty' => 50, 'received_qty' => 50, 'accepted_qty' => 50, 'unit_price' => 145000, 'item_condition' => 'good',
        ]);
        GoodsReceiptLine::query()->create([
            'goods_receipt_id' => $gr1->id, 'item_id' => $itemPaper->id,
            'ordered_qty' => 85, 'received_qty' => 85, 'accepted_qty' => 85, 'unit_price' => 52000, 'item_condition' => 'good',
        ]);

        $ledger->verifyGoodsReceipt($gr1, $petugasGudang);

        // Seed Satellite Warehouse surplus for Apron (38 pack > ROP 8 -> surplus 30 pack for Skenario D redistribution!)
        $grSat = GoodsReceipt::query()->create([
            'receipt_no' => 'GR-202612-0002',
            'is_non_po' => true,
            'supplier_id' => $supSteril->id,
            'warehouse_id' => $whSat->id,
            'receipt_date' => Carbon::now()->subDays(8),
            'delivery_note_no' => 'SJ-HST-201',
            'status' => 'draft',
            'received_by' => $petugasGudang->id,
        ]);
        GoodsReceiptLine::query()->create([
            'goods_receipt_id' => $grSat->id, 'item_id' => $itemApron->id, 'batch_number' => 'APR-SAT-09',
            'expiry_date' => Carbon::today()->addMonths(11),
            'ordered_qty' => 38, 'received_qty' => 38, 'accepted_qty' => 38, 'unit_price' => 55000, 'item_condition' => 'good',
        ]);
        $ledger->verifyGoodsReceipt($grSat, $petugasGudang);

        // Create an historical batch that has now passed its expiry date to demonstrate Expired Item blocking & Alert
        $grOld = GoodsReceipt::query()->create([
            'receipt_no' => 'GR-202601-0099',
            'is_non_po' => true,
            'supplier_id' => $supMedika->id,
            'warehouse_id' => $whMain->id,
            'receipt_date' => Carbon::now()->subMonths(11),
            'delivery_note_no' => 'SJ-OLD-112',
            'status' => 'draft',
            'received_by' => $petugasGudang->id,
        ]);
        GoodsReceiptLine::query()->create([
            'goods_receipt_id' => $grOld->id, 'item_id' => $itemHandrub->id, 'batch_number' => 'HRB-EXP-2026',
            'expiry_date' => Carbon::today()->subDays(5),
            'ordered_qty' => 8, 'received_qty' => 8, 'accepted_qty' => 8, 'unit_price' => 42000, 'item_condition' => 'good',
        ]);
        $ledger->verifyGoodsReceipt($grOld, $petugasGudang);

        // 10. Distribute initial stock to IGD so:
        // - Gudang Utama Sarung Tangan drops from 45 -> 30 box (hitting ROP = 30 exactly for Skenario A!)
        // - Gudang Utama Masker drops from 105 -> 100 box, and IGD Masker becomes 5 box (< min 10 for Skenario B!)
        $reqInit = Requisition::query()->create([
            'requisition_no' => 'REQ-202612-0001',
            'requesting_unit_id' => $unitIgd->id,
            'warehouse_id' => $whMain->id,
            'request_type' => 'regular',
            'urgency' => 'normal',
            'request_date' => Carbon::now()->subDays(3),
            'needed_date' => Carbon::today()->subDays(2),
            'status' => 'approved',
            'reason' => 'Distribusi stok operasional IGD awal pekan',
            'requested_by' => $petugasUnitIgd->id,
            'approved_by' => $kepalaUnitIgd->id,
            'approved_at' => Carbon::now()->subDays(3)->addHour(),
        ]);
        $rlGlove = RequisitionLine::query()->create([
            'requisition_id' => $reqInit->id, 'item_id' => $itemGloves->id, 'unit_id' => $uomBox->id,
            'requested_qty' => 15, 'approved_qty' => 15,
        ]);
        $rlMask = RequisitionLine::query()->create([
            'requisition_id' => $reqInit->id, 'item_id' => $itemMask->id, 'unit_id' => $uomBox->id,
            'requested_qty' => 10, 'approved_qty' => 10,
        ]);

        $gloveBatch = $itemGloves->batches()->first();
        $maskBatch = $itemMask->batches()->first();

        $dlvInit = Delivery::query()->create([
            'delivery_no' => 'DLV-202612-0001',
            'requisition_id' => $reqInit->id,
            'warehouse_id' => $whMain->id,
            'hospital_unit_id' => $unitIgd->id,
            'status' => 'ready_to_dispatch',
        ]);
        $dl1 = DeliveryLine::query()->create([
            'delivery_id' => $dlvInit->id, 'requisition_line_id' => $rlGlove->id,
            'item_id' => $itemGloves->id, 'batch_id' => $gloveBatch?->id, 'quantity_sent' => 15,
        ]);
        $dl2 = DeliveryLine::query()->create([
            'delivery_id' => $dlvInit->id, 'requisition_line_id' => $rlMask->id,
            'item_id' => $itemMask->id, 'batch_id' => $maskBatch?->id, 'quantity_sent' => 5,
        ]);
        $ledger->dispatchDelivery($dlvInit, $petugasGudang);
        $ledger->confirmUnitDelivery($dlvInit->fresh(), [$dl1->id => 15, $dl2->id => 5], $petugasUnitIgd);

        // Record actual consumption at IGD (3 box Gloves -> leaving 12 box Gloves & 5 box Masks at IGD)
        $ledger->recordUnitConsumption($unitIgd, $itemGloves, 3, $gloveBatch?->id, 'Pelayanan tindakan triase & resusitasi IGD', $petugasUnitIgd);

        // 11. Seed 1 Waiting Approval Requisition from Rawat Inap + 1 Delayed PO for Monitoring Demo
        $reqPending = Requisition::query()->create([
            'requisition_no' => 'REQ-202612-0002',
            'requesting_unit_id' => $unitRanap->id,
            'warehouse_id' => $whMain->id,
            'request_type' => 'regular',
            'urgency' => 'high',
            'request_date' => Carbon::now()->subHours(4),
            'needed_date' => Carbon::today()->addDay(),
            'status' => 'waiting_approval',
            'reason' => 'Kebutuhan ganti balutan luka pasien Rawat Inap Paviliun Melati',
            'requested_by' => $petugasUnitIgd->id,
        ]);
        RequisitionLine::query()->create([
            'requisition_id' => $reqPending->id, 'item_id' => $itemGauze->id, 'unit_id' => $uomBox->id, 'requested_qty' => 12,
        ]);

        $prDemo = PurchaseRequisition::query()->create([
            'pr_no' => 'PR-202612-0001',
            'warehouse_id' => $whMain->id,
            'request_date' => Carbon::today()->subDays(7),
            'priority' => 'high',
            'status' => 'converted_to_po',
            'reason' => 'Pengadaan rutin Apron Medis pelindung',
            'total_estimated_amount' => 2750000,
            'requested_by' => $petugasPengadaan->id,
            'approved_by' => $kaLogistik->id,
            'approved_at' => Carbon::now()->subDays(6),
        ]);
        PurchaseRequisitionLine::query()->create([
            'purchase_requisition_id' => $prDemo->id, 'item_id' => $itemApron->id, 'unit_id' => $uomPack->id,
            'current_available_qty' => 4, 'recommended_qty' => 50, 'requested_qty' => 50, 'approved_qty' => 50, 'estimated_unit_price' => 55000,
        ]);

        $poDelayed = PurchaseOrder::query()->create([
            'po_no' => 'PO-202612-0001',
            'purchase_requisition_id' => $prDemo->id,
            'supplier_id' => $supSteril->id,
            'warehouse_id' => $whMain->id,
            'order_date' => Carbon::today()->subDays(6),
            'expected_date' => Carbon::today()->subDays(2),
            'status' => 'ordered',
            'subtotal' => 2750000,
            'tax_amount' => 302500,
            'total_amount' => 3052500,
            'payment_terms' => 'TOP 30 Hari',
            'shipping_address' => 'Gudang Utama Logistik RS',
            'created_by' => $petugasPengadaan->id,
            'approved_by' => $kaLogistik->id,
            'approved_at' => Carbon::now()->subDays(6),
        ]);
        PurchaseOrderLine::query()->create([
            'purchase_order_id' => $poDelayed->id, 'item_id' => $itemApron->id, 'unit_id' => $uomPack->id,
            'ordered_qty' => 50, 'received_qty' => 0, 'unit_price' => 55000, 'line_total' => 2750000,
        ]);

        // Synchronize all Smart Inventory Decision Alerts
        $smart->syncAlerts();

        // 9B. Seed 3-Month Historical Inbound & Outbound Transactions (90 days monitoring + Dana Keluar)
        $historyDays = [82, 68, 54, 41, 29, 18, 9];
        $histItems = [
            [$itemSpuit, $uomBox, $unitFarmasi, $petugasUnitFarmasi, 40, 12],
            [$itemInfusSet, $uomBox, $unitIcu, $petugasUnitIcu, 30, 8],
            [$itemNacl, $uomBtl, $unitFarmasi, $petugasUnitFarmasi, 120, 35],
            [$itemPouch, $uomPack, $unitCssd, $petugasUnitCssd, 20, 5],
            [$itemSusu, $uomBox, $unitGizi, $petugasUnitGizi, 35, 10],
            [$itemDisinfektan, $uomBtl, $unitRanap, $petugasUnitRanap, 25, 6],
        ];

        foreach ($historyDays as $idx => $daysAgo) {
            $histDate = Carbon::now()->subDays($daysAgo);
            [$hItem, $hUom, $hUnit, $hUser, $inQty, $outQty] = $histItems[$idx % count($histItems)];

            $grHist = GoodsReceipt::query()->create([
                'receipt_no' => 'GR-HIST-'.str_pad((string) ($idx + 1), 4, '0', STR_PAD_LEFT),
                'is_non_po' => true,
                'supplier_id' => $hItem->preferred_supplier_id ?? $supMedika->id,
                'warehouse_id' => $whMain->id,
                'receipt_date' => $histDate,
                'delivery_note_no' => 'SJ-HIST-'.($idx + 101),
                'status' => 'draft',
                'received_by' => $petugasGudang->id,
            ]);
            GoodsReceiptLine::query()->create([
                'goods_receipt_id' => $grHist->id,
                'item_id' => $hItem->id,
                'received_qty' => $inQty,
                'accepted_qty' => $inQty,
                'batch_number' => 'HIST-'.$histDate->format('Ym').'-0'.($idx + 1),
                'expiry_date' => Carbon::today()->addMonths(12),
                'unit_price' => $hItem->standard_cost,
                'item_condition' => 'good',
            ]);
            $grTx = $ledger->verifyGoodsReceipt($grHist->fresh(['lines.item']), $petugasGudang);
            $grTx->update(['transaction_date' => $histDate, 'created_at' => $histDate]);

            // Record backdated outbound issue/consumption across the 3-month window
            $whBal = $ledger->getOrCreateBalance($hItem->id, 'warehouse', $whMain->id);
            $whBal->update([
                'physical_qty' => max(0, round($whBal->physical_qty - $outQty, 2)),
                'last_movement_at' => $histDate,
            ]);
            $unitBal = $ledger->getOrCreateBalance($hItem->id, 'unit', $hUnit->id);
            $unitBal->update([
                'physical_qty' => round($unitBal->physical_qty + $outQty, 2),
                'last_movement_at' => $histDate,
            ]);

            $outTx = \App\Models\InventoryTransaction::query()->create([
                'transaction_no' => 'TRX-HIST-'.str_pad((string) ($idx + 1), 4, '0', STR_PAD_LEFT),
                'transaction_type' => 'issue_to_unit',
                'transaction_date' => $histDate,
                'created_by' => $hUser->id,
                'notes' => "Distribusi historis ke {$hUnit->unit_name}",
            ]);
            \App\Models\InventoryTransactionLine::query()->create([
                'inventory_transaction_id' => $outTx->id,
                'location_type' => 'warehouse',
                'location_id' => $whMain->id,
                'item_id' => $hItem->id,
                'unit_id' => $hUom->id,
                'qty_in' => 0,
                'qty_out' => $outQty,
                'balance_after' => $whBal->physical_qty,
                'unit_cost' => $hItem->standard_cost,
                'notes' => "Diambil oleh {$hUser->name}",
            ]);
            \App\Models\UnitConsumption::query()->create([
                'consumption_no' => 'CNS-HIST-'.str_pad((string) ($idx + 1), 4, '0', STR_PAD_LEFT),
                'hospital_unit_id' => $hUnit->id,
                'item_id' => $hItem->id,
                'quantity' => $outQty,
                'consumption_date' => $histDate,
                'activity_purpose' => 'Pemakaian operasional 3 bulan terakhir',
                'recorded_by' => $hUser->id,
            ]);
        }

        // 10. Seed Role-Based Team Chat & Tasks
        if (! TeamMessage::query()->exists()) {
            TeamMessage::query()->create(['sender_id' => $admin->id, 'target_role' => 'all', 'message' => 'Semua transaksi stok terkunci. Pastikan ACC sebelum distribusi unit.']);
            TeamMessage::query()->create(['sender_id' => $kaLogistik->id, 'target_role' => 'petugas_gudang', 'message' => 'Prioritaskan picking Batch B001 (FEFO) untuk Rawat Inap.']);
            TeamMessage::query()->create(['sender_id' => $petugasPengadaan->id, 'target_role' => 'kepala_logistik', 'message' => 'PO-202612-0001 Apron Medis lewat ETA, mohon arahan follow-up.']);
            TeamMessage::query()->create(['sender_id' => $petugasUnitIgd->id, 'target_role' => 'kepala_unit', 'message' => 'Stok Masker 3-Ply di IGD tinggal 5 Box, mohon ACC replenishment.']);
            TeamMessage::query()->create(['sender_id' => $petugasGudang->id, 'target_role' => 'petugas_unit', 'message' => 'Pengiriman Kasa Steril siap dikirim setelah ACC disetujui.']);
        }

        if (! RoleTask::query()->exists()) {
            $seedTasks = [
                ['target_role' => 'admin', 'title' => 'Review Matrix Role & Sinkronisasi Modul SIMRS', 'priority' => 'high', 'due_date' => Carbon::today(), 'created_by' => $admin->id],
                ['target_role' => 'kepala_logistik', 'title' => 'ACC Permintaan Unit Rawat Inap (REQ-202612-0002)', 'priority' => 'high', 'due_date' => Carbon::today(), 'created_by' => $admin->id],
                ['target_role' => 'kepala_logistik', 'title' => 'Verifikasi Anomali Harga & Persetujuan PR ROP', 'priority' => 'medium', 'due_date' => Carbon::today()->addDay(), 'created_by' => $admin->id],
                ['target_role' => 'petugas_gudang', 'title' => 'Picking FEFO Batch B001 (Kasa Steril)', 'priority' => 'high', 'due_date' => Carbon::today(), 'created_by' => $kaLogistik->id],
                ['target_role' => 'petugas_gudang', 'title' => 'Karantina Batch Expired HRB-EXP-2026', 'priority' => 'high', 'due_date' => Carbon::today(), 'created_by' => $kaLogistik->id],
                ['target_role' => 'petugas_pengadaan', 'title' => 'Buat PR Sarung Tangan Nitrile (≤ ROP 30 Box)', 'priority' => 'high', 'due_date' => Carbon::today(), 'created_by' => $kaLogistik->id],
                ['target_role' => 'petugas_pengadaan', 'title' => 'Follow-up PO-202612-0001 (Terlambat ETA)', 'priority' => 'medium', 'due_date' => Carbon::today(), 'created_by' => $kaLogistik->id],
                ['target_role' => 'kepala_unit', 'title' => 'ACC Permintaan Replenishment Masker IGD', 'priority' => 'high', 'due_date' => Carbon::today(), 'created_by' => $admin->id],
                ['target_role' => 'petugas_unit', 'title' => 'Catat Pemakaian Harian & Konfirmasi Terima Barang', 'priority' => 'medium', 'due_date' => Carbon::today(), 'created_by' => $kepalaUnitIgd->id],
                ['target_role' => 'manajemen', 'title' => 'Unduh Laporan Keuangan & Valuasi Aset Bulanan', 'priority' => 'low', 'due_date' => Carbon::today()->addDays(2), 'created_by' => $admin->id],
                ['target_role' => 'auditor', 'title' => 'Audit Selisih Stok Opname & Reversal Ledger', 'priority' => 'high', 'due_date' => Carbon::today(), 'created_by' => $admin->id],
            ];
            foreach ($seedTasks as $t) {
                RoleTask::query()->create($t);
            }
        }

        $this->call(ComprehensiveDummyDataSeeder::class);
    }
}
