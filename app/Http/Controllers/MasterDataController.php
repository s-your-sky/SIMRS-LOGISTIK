<?php

namespace App\Http\Controllers;

use App\Models\HospitalUnit;
use App\Models\InventoryAlert;
use App\Models\InventoryParameter;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\ItemSupplier;
use App\Models\Supplier;
use App\Models\UnitOfMeasure;
use App\Models\Warehouse;
use App\Models\WarehouseLocation;
use App\Services\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class MasterDataController extends Controller
{
    public function __construct(public AuditService $auditService) {}

    public function items(Request $request): View
    {
        $query = Item::query()->with(['category', 'baseUnit', 'purchaseUnit', 'defaultWarehouse', 'preferredSupplier']);

        if ($request->filled('search')) {
            $term = '%'.$request->string('search')->toString().'%';
            $query->where(function ($q) use ($term): void {
                $q->where('item_code', 'like', $term)
                    ->orWhere('name', 'like', $term)
                    ->orWhere('barcode', 'like', $term);
            });
        }

        if ($request->filled('category_id')) {
            $query->where('category_id', $request->integer('category_id'));
        }

        return view('master.items', [
            'items' => $query->orderBy('item_code')->get(),
            'categories' => ItemCategory::query()->where('is_active', true)->orderBy('name')->get(),
            'units' => UnitOfMeasure::query()->orderBy('name')->get(),
            'warehouses' => Warehouse::query()->where('is_active', true)->orderBy('name')->get(),
            'suppliers' => Supplier::query()->where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    public function storeItem(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'item_code' => ['required', 'string', 'max:40', 'unique:items,item_code'],
            'name' => ['required', 'string', 'max:255'],
            'category_id' => ['required', 'exists:item_categories,id'],
            'subcategory' => ['nullable', 'string', 'max:120'],
            'specification' => ['nullable', 'string'],
            'base_unit_id' => ['required', 'exists:units_of_measure,id'],
            'purchase_unit_id' => ['nullable', 'exists:units_of_measure,id'],
            'conversion_factor' => ['nullable', 'numeric', 'min:0.0001'],
            'barcode' => ['nullable', 'string', 'max:80', 'unique:items,barcode'],
            'storage_requirement' => ['nullable', 'string', 'max:255'],
            'standard_cost' => ['nullable', 'numeric', 'min:0'],
            'default_warehouse_id' => ['nullable', 'exists:warehouses,id'],
            'preferred_supplier_id' => ['nullable', 'exists:suppliers,id'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
            'description' => ['nullable', 'string'],
        ]);

        $item = Item::query()->create(array_merge($validated, [
            'conversion_factor' => $validated['conversion_factor'] ?? 1,
            'standard_cost' => $validated['standard_cost'] ?? 0,
            'has_batch' => $request->boolean('has_batch'),
            'has_expiry' => $request->boolean('has_expiry'),
            'has_serial' => $request->boolean('has_serial'),
            'is_critical' => $request->boolean('is_critical'),
        ]));

        $this->auditService->record(
            'create_item',
            Item::class,
            $item->id,
            "Menambahkan master barang {$item->item_code} - {$item->name}",
            $item->item_code,
            null,
            $item->toArray(),
        );

        return redirect()->route('master.items')->with('success', "Master barang {$item->item_code} ({$item->name}) berhasil disimpan.");
    }

    public function toggleItemStatus(Item $item): RedirectResponse
    {
        $oldStatus = $item->status;
        $newStatus = $oldStatus === 'active' ? 'inactive' : 'active';
        $item->update(['status' => $newStatus]);

        $this->auditService->record(
            'update_item_status',
            Item::class,
            $item->id,
            "Mengubah status barang {$item->item_code} dari {$oldStatus} menjadi {$newStatus}",
            $item->item_code,
            ['status' => $oldStatus],
            ['status' => $newStatus],
        );

        return redirect()->back()->with('success', "Status barang {$item->name} diperbarui menjadi {$newStatus}.");
    }

    public function categoriesAndUnits(): View
    {
        return view('master.categories_units', [
            'categories' => ItemCategory::query()->withCount('items')->orderBy('code')->get(),
            'units' => UnitOfMeasure::query()->orderBy('code')->get(),
        ]);
    }

    public function storeCategory(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:30', 'unique:item_categories,code'],
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string'],
        ]);

        $category = ItemCategory::query()->create(array_merge($validated, ['is_active' => true]));
        $this->auditService->record('create_category', ItemCategory::class, $category->id, "Menambahkan kategori {$category->code} - {$category->name}", $category->code);

        return redirect()->route('master.categories-units')->with('success', "Kategori {$category->name} berhasil ditambahkan.");
    }

    public function storeUnit(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:20', 'unique:units_of_measure,code'],
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:255'],
        ]);

        $unit = UnitOfMeasure::query()->create($validated);
        $this->auditService->record('create_uom', UnitOfMeasure::class, $unit->id, "Menambahkan satuan {$unit->code} - {$unit->name}", $unit->code);

        return redirect()->route('master.categories-units')->with('success', "Satuan {$unit->name} berhasil ditambahkan.");
    }

    public function suppliers(): View
    {
        return view('master.suppliers', [
            'suppliers' => Supplier::query()->withCount('purchaseOrders')->orderBy('code')->get(),
        ]);
    }

    public function storeSupplier(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:30', 'unique:suppliers,code'],
            'name' => ['required', 'string', 'max:255'],
            'contact_person' => ['nullable', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string'],
            'license_number' => ['nullable', 'string', 'max:120'],
            'supplied_categories' => ['nullable', 'string', 'max:255'],
            'lead_time_days' => ['required', 'integer', 'min:1', 'max:180'],
            'rating_notes' => ['nullable', 'string'],
        ]);

        $supplier = Supplier::query()->create(array_merge($validated, ['is_active' => true]));
        $this->auditService->record('create_supplier', Supplier::class, $supplier->id, "Menambahkan supplier {$supplier->code} - {$supplier->name}", $supplier->code);

        return redirect()->route('master.suppliers')->with('success', "Supplier {$supplier->name} berhasil disimpan.");
    }

    public function warehouses(): View
    {
        return view('master.warehouses', [
            'warehouses' => Warehouse::query()->with('locations')->orderBy('code')->get(),
        ]);
    }

    public function storeWarehouse(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:30', 'unique:warehouses,code'],
            'name' => ['required', 'string', 'max:180'],
            'warehouse_type' => ['required', 'string', 'max:40'],
            'pic_name' => ['nullable', 'string', 'max:150'],
            'location' => ['nullable', 'string', 'max:255'],
        ]);

        $wh = Warehouse::query()->create(array_merge($validated, ['is_active' => true]));
        $this->auditService->record('create_warehouse', Warehouse::class, $wh->id, "Menambahkan gudang {$wh->code} - {$wh->name}", $wh->code);

        return redirect()->route('master.warehouses')->with('success', "Gudang {$wh->name} berhasil ditambahkan.");
    }

    public function storeWarehouseLocation(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'warehouse_id' => ['required', 'exists:warehouses,id'],
            'location_code' => ['required', 'string', 'max:50'],
            'area_name' => ['nullable', 'string', 'max:120'],
            'rack_code' => ['nullable', 'string', 'max:30'],
            'bin_code' => ['nullable', 'string', 'max:30'],
            'description' => ['nullable', 'string', 'max:255'],
        ]);

        $loc = WarehouseLocation::query()->create(array_merge($validated, [
            'is_quarantine_zone' => $request->boolean('is_quarantine_zone'),
            'is_active' => true,
        ]));

        $this->auditService->record('create_warehouse_location', WarehouseLocation::class, $loc->id, "Menambahkan lokasi penyimpanan {$loc->location_code}", $loc->location_code);

        return redirect()->route('master.warehouses')->with('success', "Lokasi rak/bin {$loc->location_code} berhasil ditambahkan.");
    }

    public function hospitalUnits(): View
    {
        return view('master.hospital_units', [
            'units' => HospitalUnit::query()->orderBy('unit_code')->get(),
        ]);
    }

    public function storeHospitalUnit(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'unit_code' => ['required', 'string', 'max:30', 'unique:hospital_units,unit_code'],
            'unit_name' => ['required', 'string', 'max:180'],
            'unit_type' => ['required', 'string', 'max:40'],
            'pic_name' => ['nullable', 'string', 'max:150'],
        ]);

        $unit = HospitalUnit::query()->create(array_merge($validated, [
            'track_consumption' => $request->boolean('track_consumption', true),
            'auto_replenish_enabled' => $request->boolean('auto_replenish_enabled', true),
            'is_active' => true,
        ]));

        $this->auditService->record('create_hospital_unit', HospitalUnit::class, $unit->id, "Menambahkan unit pelayanan {$unit->unit_code} - {$unit->unit_name}", $unit->unit_code);

        return redirect()->route('master.hospital-units')->with('success', "Unit {$unit->unit_name} berhasil ditambahkan.");
    }

    public function parameters(Request $request): View
    {
        $locationType = $request->string('location_type')->toString();

        $paramsQuery = InventoryParameter::query()->with(['item.baseUnit']);
        if (in_array($locationType, ['warehouse', 'unit'], true)) {
            $paramsQuery->where('location_type', $locationType);
        }

        $warehouses = Warehouse::query()->where('is_active', true)->get()->keyBy('id');
        $units = HospitalUnit::query()->where('is_active', true)->get()->keyBy('id');

        return view('master.parameters', [
            'parameters' => $paramsQuery->orderBy('location_type')->orderBy('location_id')->get(),
            'items' => Item::query()->with('baseUnit')->where('status', 'active')->orderBy('name')->get(),
            'warehouses' => $warehouses,
            'units' => $units,
            'selectedLocationType' => $locationType,
        ]);
    }

    public function storeParameter(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'item_id' => ['required', 'exists:items,id'],
            'location_type' => ['required', Rule::in(['warehouse', 'unit'])],
            'location_id' => ['required', 'integer'],
            'min_stock' => ['required', 'numeric', 'min:0'],
            'max_stock' => ['required', 'numeric', 'min:0'],
            'safety_stock' => ['required', 'numeric', 'min:0'],
            'lead_time_days' => ['required', 'integer', 'min:0', 'max:365'],
            'daily_usage_rate' => ['required', 'numeric', 'min:0'],
            'usage_source' => ['required', Rule::in(['manual', 'distribution', 'consumption'])],
            'target_stock' => ['nullable', 'numeric', 'min:0'],
        ]);

        $calculatedRop = round(($validated['daily_usage_rate'] * $validated['lead_time_days']) + $validated['safety_stock'], 2);
        $rop = $request->filled('reorder_point')
            ? round((float) $request->input('reorder_point'), 2)
            : max($calculatedRop, (float) $validated['min_stock']);

        $existing = InventoryParameter::query()
            ->where('item_id', $validated['item_id'])
            ->where('location_type', $validated['location_type'])
            ->where('location_id', $validated['location_id'])
            ->first();

        $oldValues = $existing?->toArray();

        $param = InventoryParameter::query()->updateOrCreate(
            [
                'item_id' => $validated['item_id'],
                'location_type' => $validated['location_type'],
                'location_id' => $validated['location_id'],
            ],
            [
                'min_stock' => $validated['min_stock'],
                'max_stock' => $validated['max_stock'],
                'safety_stock' => $validated['safety_stock'],
                'lead_time_days' => $validated['lead_time_days'],
                'daily_usage_rate' => $validated['daily_usage_rate'],
                'usage_source' => $validated['usage_source'],
                'reorder_point' => $rop,
                'target_stock' => $validated['target_stock'] ?? $validated['max_stock'],
            ]
        );

        $this->auditService->record(
            'upsert_inventory_parameter',
            InventoryParameter::class,
            $param->id,
            "Memperbarui parameter persediaan barang ID {$param->item_id} pada {$param->location_type}#{$param->location_id} (ROP={$rop})",
            null,
            $oldValues,
            $param->toArray(),
        );

        return redirect()->route('master.parameters')->with('success', "Parameter persediaan berhasil disimpan (ROP terhitung: {$rop}).");
    }

    /**
     * Master Harga Pembelian Logistik & Riwayat Perubahan Harga.
     */
    public function prices(Request $request): View
    {
        $query = Item::query()->with(['category', 'baseUnit', 'preferredSupplier', 'itemSuppliers.supplier']);

        if ($request->filled('search')) {
            $term = '%'.$request->string('search')->toString().'%';
            $query->where(function ($q) use ($term): void {
                $q->where('item_code', 'like', $term)
                    ->orWhere('name', 'like', $term);
            });
        }

        if ($request->filled('category_id')) {
            $query->where('category_id', $request->integer('category_id'));
        }

        return view('master.prices', [
            'items' => $query->orderBy('item_code')->get(),
            'categories' => ItemCategory::query()->where('is_active', true)->orderBy('name')->get(),
            'suppliers' => Supplier::query()->where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    /**
     * Update standard purchase price & preferred supplier contract price with anti-fraud audit trail.
     */
    public function updatePrice(Request $request, Item $item): RedirectResponse
    {
        $validated = $request->validate([
            'standard_cost' => ['required', 'numeric', 'min:0'],
            'supplier_id' => ['nullable', 'exists:suppliers,id'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $oldCost = (float) $item->standard_cost;
        $newCost = round((float) $validated['standard_cost'], 2);
        $supplierId = $validated['supplier_id'] ?? $item->preferred_supplier_id;

        $item->update([
            'standard_cost' => $newCost,
            'preferred_supplier_id' => $supplierId,
        ]);

        if ($supplierId !== null) {
            ItemSupplier::query()->updateOrCreate(
                ['item_id' => $item->id, 'supplier_id' => $supplierId],
                ['last_unit_price' => $newCost, 'is_preferred' => true]
            );
        }

        $pctChange = $oldCost > 0 ? round((($newCost - $oldCost) / $oldCost) * 100, 1) : 0.0;

        $this->auditService->record(
            'update_purchase_price',
            Item::class,
            $item->id,
            "Update harga {$item->item_code}: Rp ".number_format($oldCost, 0, ',', '.').' -> Rp '.number_format($newCost, 0, ',', '.').($validated['reason'] ? " ({$validated['reason']})" : ''),
            $item->item_code,
            ['standard_cost' => $oldCost],
            ['standard_cost' => $newCost, 'pct_change' => $pctChange, 'reason' => $validated['reason'] ?? null],
        );

        if ($oldCost > 0 && abs($pctChange) >= 15) {
            InventoryAlert::query()->create([
                'alert_type' => 'price_anomaly',
                'priority' => 'warning',
                'item_id' => $item->id,
                'location_type' => 'system',
                'location_id' => 0,
                'title' => "Anomali Harga — {$item->name}",
                'message' => "Perubahan harga {$pctChange}% (Rp ".number_format($oldCost, 0, ',', '.').' → Rp '.number_format($newCost, 0, ',', '.').').',
                'recommendation' => 'Verifikasi faktur supplier & ACC Kepala Logistik.',
                'status' => 'new',
                'triggered_at' => Carbon::now(),
            ]);
        }

        return redirect()->route('master.prices')->with('success', "Harga {$item->item_code} diperbarui ke Rp ".number_format($newCost, 0, ',', '.').'.');
    }
}
