@extends('layouts.app')

@section('title', 'Dashboard Logistik')
@section('header', 'Dashboard Kendali Logistik & Persediaan RS')
@section('subheader', 'Pemantauan Stok Gudang, Stok Unit Pelayanan, Batch FEFO, Pengadaan & Decision Support Alert')

@section('content')
@php
    $canViewPrices = auth()->user()?->roleEnum()->canViewPrices() ?? false;
@endphp

<!-- Filter Bar & Tindakan Cepat (Bab 5.1) -->
<div class="bg-white rounded-2xl border border-slate-200 p-4 flex flex-wrap items-center justify-between gap-4">
    <form method="GET" action="{{ route('dashboard') }}" class="flex flex-wrap items-center gap-2.5 text-xs">
        <select name="warehouse_id" class="rounded-lg border border-slate-300 px-3 py-1.5 bg-white">
            <option value="">Semua Gudang</option>
            @foreach($warehouses as $wh)
                <option value="{{ $wh->id }}" @selected($selectedWarehouseId === $wh->id)>{{ $wh->name }}</option>
            @endforeach
        </select>
        <select name="category_id" class="rounded-lg border border-slate-300 px-3 py-1.5 bg-white">
            <option value="">Semua Kategori</option>
            @foreach($categories as $cat)
                <option value="{{ $cat->id }}" @selected($selectedCategoryId === $cat->id)>{{ $cat->name }}</option>
            @endforeach
        </select>
        <select name="stock_status" class="rounded-lg border border-slate-300 px-3 py-1.5 bg-white">
            <option value="">Semua Status Stok</option>
            <option value="normal" @selected($selectedStockStatus === 'normal')>Normal</option>
            <option value="reorder_alert" @selected($selectedStockStatus === 'reorder_alert')>Reorder Alert (≤ ROP)</option>
            <option value="critical" @selected($selectedStockStatus === 'critical')>Critical (&lt; Safety Stock)</option>
            <option value="out_of_stock" @selected($selectedStockStatus === 'out_of_stock')>Out of Stock (0)</option>
        </select>
        <button type="submit" class="px-3.5 py-1.5 rounded-lg bg-slate-900 text-white font-semibold cursor-pointer">Terapkan Filter</button>
    </form>

    <!-- Tindakan Cepat -->
    <div class="flex flex-wrap items-center gap-2 text-xs">
        <a href="{{ route('procurement.planning') }}" class="px-3 py-1.5 rounded-lg bg-main text-slate-900 font-semibold hover:bg-main-hover">+ Buat PR Pengadaan</a>
        <a href="{{ route('requisitions.index') }}" class="px-3 py-1.5 rounded-lg bg-indigo-600 text-white font-semibold hover:bg-indigo-700">Proses Permintaan Unit</a>
        <a href="{{ route('receipts.index') }}" class="px-3 py-1.5 rounded-lg bg-slate-800 text-white font-semibold hover:bg-slate-900">Catat Penerimaan</a>
        <a href="{{ route('warehouse.opnames') }}" class="px-3 py-1.5 rounded-lg border border-slate-300 text-slate-700 font-semibold hover:bg-slate-50">Stok Opname</a>
    </div>
</div>

<!-- KPI Summary Cards (Bab 5.1 & Bab 17) -->
<div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
    <div class="bg-white rounded-2xl border border-slate-200 p-5">
        <div class="text-xs font-medium text-slate-500">Jenis Barang Aktif &amp; Status Stok</div>
        <div class="mt-1 flex items-baseline justify-between">
            <div class="text-2xl font-bold text-slate-900">{{ $totalActiveItems }} <span class="text-xs font-normal text-slate-500">Item</span></div>
            @if($canViewPrices)
                <div class="text-xs font-semibold text-main-dark">Rp {{ number_format($totalInventoryValue, 0, ',', '.') }}</div>
            @endif
        </div>
        <div class="mt-3 grid grid-cols-4 gap-1.5 text-[11px] text-center">
            <div class="rounded-lg bg-emerald-50 text-emerald-700 py-1 font-semibold">Normal: {{ $stockCounts['normal'] }}</div>
            <div class="rounded-lg bg-amber-50 text-amber-700 py-1 font-semibold">ROP: {{ $stockCounts['reorder_alert'] }}</div>
            <div class="rounded-lg bg-orange-50 text-orange-700 py-1 font-semibold">Kritis: {{ $stockCounts['critical'] }}</div>
            <div class="rounded-lg bg-rose-50 text-rose-700 py-1 font-semibold">Kosong: {{ $stockCounts['out_of_stock'] }}</div>
        </div>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200 p-5">
        <div class="text-xs font-medium text-slate-500">Permintaan &amp; Distribusi Unit</div>
        <div class="mt-1 flex items-baseline justify-between">
            <div class="text-2xl font-bold text-indigo-700">{{ $pendingApprovalsCount }} <span class="text-xs font-normal text-slate-500">Menunggu Approval</span></div>
            <span class="text-xs font-semibold text-emerald-700">Fill Rate {{ $kpis['fill_rate'] }}%</span>
        </div>
        <div class="mt-3 flex items-center justify-between text-xs text-slate-600">
            <span>Belum terpenuhi: <strong>{{ $unfulfilledRequisitionsCount }}</strong></span>
            <span>In-Transit: <strong>{{ $inTransitDeliveriesCount }}</strong></span>
        </div>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200 p-5">
        <div class="text-xs font-medium text-slate-500">Pengadaan &amp; Penerimaan Supplier</div>
        <div class="mt-1 flex items-baseline justify-between">
            <div class="text-2xl font-bold text-amber-600">{{ $openPoCount }} <span class="text-xs font-normal text-slate-500">PO Aktif</span></div>
            <span class="text-xs font-semibold text-slate-700">On-Time {{ $kpis['supplier_on_time_rate'] }}%</span>
        </div>
        <div class="mt-3 flex items-center justify-between text-xs text-slate-600">
            <span>GR belum verifikasi: <strong>{{ $unverifiedReceiptsCount }}</strong></span>
            <a href="{{ route('procurement.pos') }}" class="text-main-dark font-semibold hover:underline">Pantau PO →</a>
        </div>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200 p-5">
        <div class="text-xs font-medium text-slate-500">Monitoring Batch, Expiry &amp; Karantina</div>
        <div class="mt-1 flex items-baseline justify-between">
            <div class="text-2xl font-bold text-rose-600">{{ $nearExpiryCount }} <span class="text-xs font-normal text-slate-500">Mendekati Exp</span></div>
            <span class="text-xs font-semibold text-rose-700">Exp/Karantina: {{ $expiredOrQuarantineCount }}</span>
        </div>
        <div class="mt-3 flex items-center justify-between text-xs text-slate-600">
            <span>Akurasi Opname: <strong>{{ $kpis['inventory_accuracy'] }}%</strong></span>
            <a href="{{ route('monitoring.batches') }}" class="text-main-dark font-semibold hover:underline">Cek FEFO →</a>
        </div>
    </div>
</div>

<!-- Main Grid: Decision Support Alerts + Unit Kritis & Tren Pergerakan -->
<div class="grid grid-cols-1 xl:grid-cols-3 gap-6">
    <!-- Actionable Decision Support Alerts (Bab 5.10.D, 5.11.C, Bab 8) -->
    <div class="xl:col-span-2 bg-white rounded-2xl border border-slate-200 overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between">
            <div>
                <h2 class="text-sm font-bold text-slate-900">Decision Support Alerts Aktif</h2>
                <p class="text-xs text-slate-500">Peringatan dini beserta konteks parameter, estimasi hari persediaan, dan rekomendasi tindakan</p>
            </div>
            <a href="{{ route('monitoring.alerts') }}" class="text-xs font-semibold text-main-dark hover:underline">Kelola Semua Alert →</a>
        </div>

        <div class="divide-y divide-slate-100">
            @forelse($activeAlerts as $alert)
                @php
                    $badgeStyle = match($alert->priority) {
                        'critical' => 'bg-rose-100 text-rose-800 border-rose-200',
                        'warning' => 'bg-amber-100 text-amber-800 border-amber-200',
                        'attention' => 'bg-sky-100 text-sky-800 border-sky-200',
                        default => 'bg-slate-100 text-slate-700 border-slate-200',
                    };
                @endphp
                <div class="p-4 hover:bg-slate-50/70 transition">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex items-center gap-2">
                            <span class="px-2 py-0.5 text-[10px] font-bold uppercase rounded-full border {{ $badgeStyle }}">{{ $alert->priority }}</span>
                            <span class="text-xs font-bold text-slate-900">{{ $alert->title }}</span>
                        </div>
                        <span class="text-[11px] text-slate-400">{{ $alert->triggered_at?->diffForHumans() }}</span>
                    </div>
                    <p class="text-xs text-slate-600 mt-1.5">{{ $alert->message }}</p>
                    @if($alert->recommendation)
                        <div class="mt-2 rounded-lg bg-main-soft/70 border border-main-border/70 px-3 py-2 text-xs text-main-dark flex flex-wrap items-center justify-between gap-2">
                            <span><strong>Rekomendasi:</strong> {{ $alert->recommendation }}</span>
                            @if(in_array($alert->alert_type, ['low_stock', 'critical_stock', 'out_of_stock']))
                                <a href="{{ route('procurement.planning') }}" class="text-[11px] font-bold text-main-dark underline whitespace-nowrap">Buat PR →</a>
                            @elseif($alert->alert_type === 'unit_stock_alert')
                                <a href="{{ route('unit-stocks.index', ['unit_id' => $alert->location_id]) }}" class="text-[11px] font-bold text-main-dark underline whitespace-nowrap">Replenish Unit →</a>
                            @elseif(in_array($alert->alert_type, ['expiry_warning', 'expired_item']))
                                <a href="{{ route('monitoring.batches') }}" class="text-[11px] font-bold text-main-dark underline whitespace-nowrap">Tindak Lanjut Batch →</a>
                            @endif
                        </div>
                    @endif
                </div>
            @empty
                <div class="p-8 text-center text-xs text-slate-400">Tidak ada alert aktif saat ini. Seluruh parameter persediaan berada dalam batas aman.</div>
            @endforelse
        </div>
    </div>

    <!-- Right Column: Unit dengan Stok Kritis & Tren Barang Masuk/Keluar -->
    <div class="space-y-6">
        <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between">
                <h2 class="text-sm font-bold text-slate-900">Unit Pelayanan dengan Stok Kritis</h2>
                <a href="{{ route('unit-stocks.index') }}" class="text-xs font-semibold text-main-dark hover:underline">Replenishment →</a>
            </div>
            <div class="divide-y divide-slate-100">
                @forelse($criticalUnits as $cu)
                    <div class="p-3.5 text-xs flex items-center justify-between gap-3">
                        <div>
                            <div class="font-bold text-slate-900">{{ $cu['unit_name'] }} — {{ $cu['item_name'] }}</div>
                            <div class="text-slate-500 mt-0.5">
                                Stok Unit: <strong class="text-rose-600">{{ $cu['available_qty'] }} {{ $cu['uom'] }}</strong>
                                (Min: {{ $cu['min_stock'] }} • Gudang: {{ $cu['warehouse_available_qty'] }} {{ $cu['uom'] }})
                            </div>
                        </div>
                        <a href="{{ route('unit-stocks.index', ['unit_id' => $cu['unit_id']]) }}" class="px-2.5 py-1 rounded-lg bg-indigo-50 text-indigo-700 font-semibold whitespace-nowrap">
                            +{{ $cu['recommended_replenish_qty'] }} {{ $cu['uom'] }}
                        </a>
                    </div>
                @empty
                    <div class="p-6 text-center text-xs text-slate-400">Seluruh stok unit pelayanan berada di atas batas minimum.</div>
                @endforelse
            </div>
        </div>

        <!-- Tren Barang Masuk & Keluar 7 Hari Terakhir -->
        <div class="bg-white rounded-2xl border border-slate-200 p-5">
            <h2 class="text-sm font-bold text-slate-900 mb-1">Tren Pergerakan Stok (7 Hari Terakhir)</h2>
            <p class="text-xs text-slate-500 mb-4">Perbandingan total unit barang masuk vs barang keluar/konsumsi</p>
            @php
                $maxVal = max(1, collect($movementTrend)->max(fn ($d) => max($d['inbound'], $d['outbound'])));
            @endphp
            <div class="space-y-2.5 text-xs">
                @foreach($movementTrend as $day)
                    <div>
                        <div class="flex justify-between text-[11px] text-slate-600 mb-1">
                            <span class="font-semibold">{{ $day['label'] }}</span>
                            <span>Masuk: <strong class="text-emerald-700">{{ $day['inbound'] }}</strong> • Keluar: <strong class="text-indigo-700">{{ $day['outbound'] }}</strong></span>
                        </div>
                        <div class="w-full bg-slate-100 rounded-full h-2 overflow-hidden flex gap-0.5">
                            <div class="bg-emerald-500 h-2 rounded-l-full" style="width: {{ round(($day['inbound'] / $maxVal) * 50, 1) }}%"></div>
                            <div class="bg-indigo-500 h-2 rounded-r-full" style="width: {{ round(($day['outbound'] / $maxVal) * 50, 1) }}%"></div>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
</div>

<!-- Evaluasi Posisi Persediaan Gudang & ROP Table -->
<div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
    <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between">
        <div>
            <h2 class="text-sm font-bold text-slate-900">Posisi Persediaan Gudang, ROP &amp; Estimasi Days of Supply</h2>
            <p class="text-xs text-slate-500">Rumus: Stok Tersedia = Fisik − Dialokasikan − Karantina • Inventory Position = Tersedia + On-Order − Permintaan Tertunda</p>
        </div>
        <a href="{{ route('warehouse.stocks') }}" class="text-xs font-semibold text-main-dark hover:underline">Detail Stok Gudang →</a>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full text-xs text-left">
            <thead class="bg-slate-50 text-slate-600 uppercase text-[11px] border-b border-slate-200">
                <tr>
                    <th class="px-4 py-3">Barang</th>
                    <th class="px-4 py-3">Gudang</th>
                    <th class="px-4 py-3 text-right">Fisik</th>
                    <th class="px-4 py-3 text-right">Dialokasikan</th>
                    <th class="px-4 py-3 text-right">Karantina/Exp</th>
                    <th class="px-4 py-3 text-right">Tersedia</th>
                    <th class="px-4 py-3 text-right">ROP / Safety</th>
                    <th class="px-4 py-3 text-right">Days of Supply</th>
                    <th class="px-4 py-3 text-right">Usulan PR</th>
                    <th class="px-4 py-3 text-center">Status</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($evaluations as $ev)
                    @php
                        $stBadge = match($ev['stock_status']) {
                            'out_of_stock' => ['Kosong', 'bg-rose-100 text-rose-800'],
                            'critical' => ['Kritis', 'bg-orange-100 text-orange-800'],
                            'reorder_alert' => ['≤ ROP', 'bg-amber-100 text-amber-800'],
                            default => ['Normal', 'bg-emerald-100 text-emerald-800'],
                        };
                    @endphp
                    <tr class="hover:bg-slate-50">
                        <td class="px-4 py-3">
                            <div class="font-bold text-slate-900">{{ $ev['item_name'] }}</div>
                            <div class="text-[11px] text-slate-400">{{ $ev['item_code'] }} • {{ $ev['unit_name'] }}</div>
                        </td>
                        <td class="px-4 py-3 text-slate-700">{{ $ev['warehouse_name'] }}</td>
                        <td class="px-4 py-3 text-right font-medium">{{ $ev['physical_qty'] }}</td>
                        <td class="px-4 py-3 text-right text-amber-700">{{ $ev['reserved_qty'] }}</td>
                        <td class="px-4 py-3 text-right text-rose-600">{{ $ev['quarantine_qty'] + $ev['expired_qty'] }}</td>
                        <td class="px-4 py-3 text-right font-bold text-slate-900">{{ $ev['available_qty'] }}</td>
                        <td class="px-4 py-3 text-right text-slate-600">{{ $ev['rop'] }} / {{ $ev['safety_stock'] }}</td>
                        <td class="px-4 py-3 text-right">
                            {{ $ev['days_of_supply'] !== null ? $ev['days_of_supply'].' hr' : 'N/A' }}
                        </td>
                        <td class="px-4 py-3 text-right font-semibold text-main-dark">
                            {{ $ev['recommended_order_qty'] > 0 ? '+'.$ev['recommended_order_qty'] : '-' }}
                        </td>
                        <td class="px-4 py-3 text-center">
                            <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $stBadge[1] }}">{{ $stBadge[0] }}</span>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="10" class="px-4 py-8 text-center text-slate-400">Belum ada data posisi persediaan sesuai filter.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
