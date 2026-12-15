@extends('layouts.app')

@section('title', 'Dashboard')
@section('header', 'Dashboard Logistik')
@section('subheader', 'Smart Inventory & Anti-Fraud Control')

@section('content')
@php
    $canViewPrices = auth()->user()?->roleEnum()->canViewPrices() ?? false;
    $normalPct = $totalActiveItems > 0 ? round(($stockCounts['normal'] / $totalActiveItems) * 100) : 100;
@endphp

<!-- Filter & Quick Actions -->
<div class="bg-white rounded-3xl border border-slate-200/70 p-4 flex flex-wrap items-center justify-between gap-3">
    <form method="GET" action="{{ route('dashboard') }}" class="flex flex-wrap items-center gap-2 text-xs">
        <select name="warehouse_id" class="rounded-full border border-slate-200 bg-[#f4f6f9] px-3.5 py-1.5 font-medium text-slate-700 focus:outline-none">
            <option value="">Semua Gudang</option>
            @foreach($warehouses as $wh)
                <option value="{{ $wh->id }}" @selected($selectedWarehouseId === $wh->id)>{{ $wh->name }}</option>
            @endforeach
        </select>
        <select name="category_id" class="rounded-full border border-slate-200 bg-[#f4f6f9] px-3.5 py-1.5 font-medium text-slate-700 focus:outline-none">
            <option value="">Semua Kategori</option>
            @foreach($categories as $cat)
                <option value="{{ $cat->id }}" @selected($selectedCategoryId === $cat->id)>{{ $cat->name }}</option>
            @endforeach
        </select>
        <select name="stock_status" class="rounded-full border border-slate-200 bg-[#f4f6f9] px-3.5 py-1.5 font-medium text-slate-700 focus:outline-none">
            <option value="">Semua Status</option>
            <option value="normal" @selected($selectedStockStatus === 'normal')>Normal</option>
            <option value="reorder_alert" @selected($selectedStockStatus === 'reorder_alert')>≤ ROP</option>
            <option value="critical" @selected($selectedStockStatus === 'critical')>Kritis</option>
            <option value="out_of_stock" @selected($selectedStockStatus === 'out_of_stock')>Kosong</option>
        </select>
        <button type="submit" class="px-4 py-1.5 rounded-full bg-slate-900 text-white font-semibold cursor-pointer hover:bg-slate-800 transition">Filter</button>
    </form>

    <div class="flex flex-wrap items-center gap-2 text-xs">
        <a href="{{ route('procurement.planning') }}" class="px-4 py-1.5 rounded-full bg-[#ff6b3d] text-white font-semibold hover:bg-[#e85a2c] shadow-sm shadow-orange-500/20 transition">+ Buat PR</a>
        <a href="{{ route('requisitions.index') }}" class="px-3.5 py-1.5 rounded-full bg-slate-900 text-white font-semibold hover:bg-slate-800 transition">Permintaan</a>
        <a href="{{ route('distributions.index') }}" class="px-3.5 py-1.5 rounded-full bg-[#f4f6f9] text-slate-700 font-semibold hover:bg-slate-200/70 transition">Distribusi</a>
        <a href="{{ route('warehouse.opnames') }}" class="px-3.5 py-1.5 rounded-full bg-[#f4f6f9] text-slate-700 font-semibold hover:bg-slate-200/70 transition">Opname</a>
    </div>
</div>

<!-- 4 Pastel KPI Cards -->
<div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
    <div class="rounded-3xl bg-violet-50/80 border border-violet-100 p-5">
        <div class="flex items-center justify-between text-xs font-semibold text-violet-700">
            <span>Stok Aktif</span>
            <span>{{ $normalPct }}% Aman</span>
        </div>
        <div class="mt-2 flex items-baseline justify-between">
            <div class="text-2xl font-extrabold text-slate-900">{{ $totalActiveItems }} <span class="text-xs font-medium text-slate-500">Item</span></div>
            @if($canViewPrices)
                <div class="text-xs font-bold text-violet-700">Rp {{ number_format($totalInventoryValue, 0, ',', '.') }}</div>
            @endif
        </div>
        <div class="mt-3 w-full h-1.5 rounded-full bg-violet-200/70 overflow-hidden">
            <div class="h-full bg-violet-600 rounded-full" style="width: {{ $normalPct }}%"></div>
        </div>
        <div class="mt-3 flex items-center justify-between text-[11px] font-semibold">
            <span class="text-emerald-700">Normal {{ $stockCounts['normal'] }}</span>
            <span class="text-amber-700">ROP {{ $stockCounts['reorder_alert'] }}</span>
            <span class="text-rose-700">Kritis {{ $stockCounts['critical'] + $stockCounts['out_of_stock'] }}</span>
        </div>
    </div>

    <div class="rounded-3xl bg-sky-50/80 border border-sky-100 p-5">
        <div class="flex items-center justify-between text-xs font-semibold text-sky-700">
            <span>Permintaan &amp; ACC</span>
            <span>Fill {{ $kpis['fill_rate'] }}%</span>
        </div>
        <div class="mt-2 flex items-baseline justify-between">
            <div class="text-2xl font-extrabold text-slate-900">{{ $pendingApprovalsCount }} <span class="text-xs font-medium text-slate-500">Menunggu ACC</span></div>
        </div>
        <div class="mt-3 w-full h-1.5 rounded-full bg-sky-200/70 overflow-hidden">
            <div class="h-full bg-sky-600 rounded-full" style="width: {{ min(100, $kpis['fill_rate']) }}%"></div>
        </div>
        <div class="mt-3 flex items-center justify-between text-[11px] font-semibold text-slate-600">
            <span>Open: {{ $unfulfilledRequisitionsCount }}</span>
            <span>In-Transit: {{ $inTransitDeliveriesCount }}</span>
        </div>
    </div>

    <div class="rounded-3xl bg-orange-50/80 border border-orange-100 p-5">
        <div class="flex items-center justify-between text-xs font-semibold text-orange-700">
            <span>Pengadaan PO</span>
            <span>On-Time {{ $kpis['supplier_on_time_rate'] }}%</span>
        </div>
        <div class="mt-2 flex items-baseline justify-between">
            <div class="text-2xl font-extrabold text-slate-900">{{ $openPoCount }} <span class="text-xs font-medium text-slate-500">PO Aktif</span></div>
        </div>
        <div class="mt-3 w-full h-1.5 rounded-full bg-orange-200/70 overflow-hidden">
            <div class="h-full bg-[#ff6b3d] rounded-full" style="width: {{ min(100, $kpis['supplier_on_time_rate']) }}%"></div>
        </div>
        <div class="mt-3 flex items-center justify-between text-[11px] font-semibold text-slate-600">
            <span>GR Pending: {{ $unverifiedReceiptsCount }}</span>
            <a href="{{ route('procurement.pos') }}" class="text-orange-700 hover:underline">PO →</a>
        </div>
    </div>

    <div class="rounded-3xl bg-emerald-50/80 border border-emerald-100 p-5">
        <div class="flex items-center justify-between text-xs font-semibold text-emerald-700">
            <span>FEFO &amp; Akurasi</span>
            <span>{{ $kpis['inventory_accuracy'] }}%</span>
        </div>
        <div class="mt-2 flex items-baseline justify-between">
            <div class="text-2xl font-extrabold text-slate-900">{{ $nearExpiryCount }} <span class="text-xs font-medium text-slate-500">Near Exp</span></div>
            <span class="text-xs font-bold text-rose-600">Blokir: {{ $expiredOrQuarantineCount }}</span>
        </div>
        <div class="mt-3 w-full h-1.5 rounded-full bg-emerald-200/70 overflow-hidden">
            <div class="h-full bg-emerald-600 rounded-full" style="width: {{ min(100, $kpis['inventory_accuracy']) }}%"></div>
        </div>
        <div class="mt-3 flex items-center justify-between text-[11px] font-semibold text-slate-600">
            <a href="{{ route('monitoring.batches') }}" class="text-emerald-700 hover:underline">FEFO →</a>
            <a href="{{ route('monitoring.fraud') }}" class="text-rose-700 hover:underline">Anti-Fraud →</a>
        </div>
    </div>
</div>

<!-- Visual Logistics Pipeline (Inspired by Reference UI) -->
<div class="bg-white rounded-3xl border border-slate-200/70 p-5">
    <div class="flex items-center justify-between mb-4">
        <h2 class="text-sm font-bold text-slate-900">Alur Operasional &amp; Kontrol</h2>
        <div class="flex items-center gap-2 text-[11px]">
            <a href="{{ route('reports.index') }}" class="px-3 py-1 rounded-full bg-[#f4f6f9] text-slate-700 font-semibold hover:bg-slate-200/70">Laporan Stok</a>
            @if($canViewPrices)
                <a href="{{ route('reports.financial') }}" class="px-3 py-1 rounded-full bg-[#f4f6f9] text-slate-700 font-semibold hover:bg-slate-200/70">Laporan Keuangan</a>
            @endif
        </div>
    </div>
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 text-xs">
        <a href="{{ route('requisitions.index') }}" class="p-4 rounded-2xl bg-[#f4f6f9] hover:bg-slate-100 transition flex items-center justify-between">
            <div>
                <div class="text-[11px] text-slate-400 font-semibold">1. Permintaan</div>
                <div class="text-sm font-bold text-slate-900 mt-0.5">ACC Admin / Unit</div>
            </div>
            <span class="px-2.5 py-1 rounded-full bg-white text-slate-900 font-bold border border-slate-200">{{ $pendingApprovalsCount }}</span>
        </a>
        <a href="{{ route('distributions.index') }}" class="p-4 rounded-2xl bg-[#f4f6f9] hover:bg-slate-100 transition flex items-center justify-between">
            <div>
                <div class="text-[11px] text-slate-400 font-semibold">2. Distribusi</div>
                <div class="text-sm font-bold text-slate-900 mt-0.5">Picking FEFO</div>
            </div>
            <span class="px-2.5 py-1 rounded-full bg-white text-slate-900 font-bold border border-slate-200">{{ $inTransitDeliveriesCount }}</span>
        </a>
        <a href="{{ route('receipts.index') }}" class="p-4 rounded-2xl bg-[#f4f6f9] hover:bg-slate-100 transition flex items-center justify-between">
            <div>
                <div class="text-[11px] text-slate-400 font-semibold">3. Penerimaan</div>
                <div class="text-sm font-bold text-slate-900 mt-0.5">Verifikasi GR</div>
            </div>
            <span class="px-2.5 py-1 rounded-full bg-white text-slate-900 font-bold border border-slate-200">{{ $unverifiedReceiptsCount }}</span>
        </a>
        <a href="{{ route('monitoring.fraud') }}" class="p-4 rounded-2xl bg-slate-900 text-white hover:bg-slate-800 transition flex items-center justify-between">
            <div>
                <div class="text-[11px] text-slate-400 font-semibold">4. Keamanan</div>
                <div class="text-sm font-bold mt-0.5">Anti-Fraud &amp; Lock</div>
            </div>
            <span class="px-2.5 py-1 rounded-full bg-[#ff6b3d] text-white font-bold text-[11px]">Aktif</span>
        </a>
    </div>
</div>

<!-- Main Grid: Alerts + Unit Kritis & Tren -->
<div class="grid grid-cols-1 xl:grid-cols-3 gap-5">
    <!-- Alerts & Warnings (Kept & Concise) -->
    <div class="xl:col-span-2 bg-white rounded-3xl border border-slate-200/70 overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between">
            <h2 class="text-sm font-bold text-slate-900">Alerts &amp; Peringatan</h2>
            <a href="{{ route('monitoring.alerts') }}" class="text-xs font-semibold text-[#ff6b3d] hover:underline">Semua Alert →</a>
        </div>

        <div class="divide-y divide-slate-100">
            @forelse($activeAlerts as $alert)
                @php
                    $badgeStyle = match($alert->priority) {
                        'critical' => 'bg-rose-100 text-rose-700',
                        'warning' => 'bg-amber-100 text-amber-700',
                        'attention' => 'bg-sky-100 text-sky-700',
                        default => 'bg-slate-100 text-slate-700',
                    };
                @endphp
                <div class="px-5 py-3.5 hover:bg-slate-50/70 transition flex flex-wrap items-center justify-between gap-3">
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center gap-2">
                            <span class="px-2 py-0.5 text-[10px] font-bold uppercase rounded-full {{ $badgeStyle }}">{{ $alert->priority }}</span>
                            <span class="text-xs font-bold text-slate-900 truncate">{{ $alert->title }}</span>
                            <span class="text-[10px] text-slate-400">{{ $alert->triggered_at?->diffForHumans() }}</span>
                        </div>
                        <div class="text-[11px] text-slate-500 mt-1 truncate">{{ $alert->message }}</div>
                    </div>
                    <div class="flex items-center gap-2">
                        @if(in_array($alert->alert_type, ['low_stock', 'critical_stock', 'out_of_stock']))
                            <a href="{{ route('procurement.planning') }}" class="px-3 py-1 rounded-full bg-orange-50 text-[#ff6b3d] text-[11px] font-bold hover:bg-orange-100">Buat PR</a>
                        @elseif($alert->alert_type === 'unit_stock_alert')
                            <a href="{{ route('unit-stocks.index', ['unit_id' => $alert->location_id]) }}" class="px-3 py-1 rounded-full bg-sky-50 text-sky-700 text-[11px] font-bold hover:bg-sky-100">Replenish</a>
                        @elseif(in_array($alert->alert_type, ['expiry_warning', 'expired_item']))
                            <a href="{{ route('monitoring.batches') }}" class="px-3 py-1 rounded-full bg-rose-50 text-rose-700 text-[11px] font-bold hover:bg-rose-100">Cek Batch</a>
                        @elseif($alert->alert_type === 'price_anomaly')
                            <a href="{{ route('master.prices') }}" class="px-3 py-1 rounded-full bg-amber-50 text-amber-700 text-[11px] font-bold hover:bg-amber-100">Cek Harga</a>
                        @endif
                    </div>
                </div>
            @empty
                <div class="p-8 text-center text-xs text-slate-400">Semua stok dalam batas aman.</div>
            @endforelse
        </div>
    </div>

    <!-- Right Widgets: Unit Kritis + Tren 7 Hari -->
    <div class="space-y-5">
        <div class="bg-white rounded-3xl border border-slate-200/70 overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between">
                <h2 class="text-sm font-bold text-slate-900">Stok Unit Kritis</h2>
                <a href="{{ route('unit-stocks.index') }}" class="text-xs font-semibold text-[#ff6b3d] hover:underline">Replenish →</a>
            </div>
            <div class="divide-y divide-slate-100">
                @forelse($criticalUnits as $cu)
                    <div class="px-5 py-3 text-xs flex items-center justify-between gap-2">
                        <div class="min-w-0">
                            <div class="font-bold text-slate-900 truncate">{{ $cu['unit_name'] }}</div>
                            <div class="text-[11px] text-slate-500 truncate">{{ $cu['item_name'] }} ({{ $cu['available_qty'] }}/{{ $cu['min_stock'] }} {{ $cu['uom'] }})</div>
                        </div>
                        <a href="{{ route('unit-stocks.index', ['unit_id' => $cu['unit_id']]) }}" class="px-2.5 py-1 rounded-full bg-rose-50 text-rose-700 font-bold text-[11px] whitespace-nowrap">
                            +{{ $cu['recommended_replenish_qty'] }}
                        </a>
                    </div>
                @empty
                    <div class="p-6 text-center text-xs text-slate-400">Stok unit aman.</div>
                @endforelse
            </div>
        </div>

        <div class="bg-white rounded-3xl border border-slate-200/70 p-5">
            <div class="flex items-center justify-between mb-3">
                <h2 class="text-sm font-bold text-slate-900">Pergerakan 7 Hari</h2>
                <span class="text-[11px] text-slate-400">Masuk / Keluar</span>
            </div>
            @php
                $maxVal = max(1, collect($movementTrend)->max(fn ($d) => max($d['inbound'], $d['outbound'])));
            @endphp
            <div class="space-y-2 text-xs">
                @foreach($movementTrend as $day)
                    <div>
                        <div class="flex justify-between text-[11px] text-slate-500 mb-1">
                            <span class="font-semibold text-slate-700">{{ $day['label'] }}</span>
                            <span><strong class="text-emerald-600">+{{ $day['inbound'] }}</strong> / <strong class="text-[#ff6b3d]">-{{ $day['outbound'] }}</strong></span>
                        </div>
                        <div class="w-full bg-slate-100 rounded-full h-1.5 overflow-hidden flex gap-0.5">
                            <div class="bg-emerald-500 h-1.5 rounded-l-full" style="width: {{ round(($day['inbound'] / $maxVal) * 50, 1) }}%"></div>
                            <div class="bg-[#ff6b3d] h-1.5 rounded-r-full" style="width: {{ round(($day['outbound'] / $maxVal) * 50, 1) }}%"></div>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
</div>

<!-- Warehouse Stock & ROP Table -->
<div class="bg-white rounded-3xl border border-slate-200/70 overflow-hidden">
    <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between">
        <h2 class="text-sm font-bold text-slate-900">Posisi Stok Gudang &amp; ROP</h2>
        <a href="{{ route('warehouse.stocks') }}" class="text-xs font-semibold text-[#ff6b3d] hover:underline">Detail →</a>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full text-xs text-left">
            <thead class="bg-[#f4f6f9] text-slate-500 uppercase text-[10px]">
                <tr>
                    <th class="px-5 py-3">Barang</th>
                    <th class="px-4 py-3">Gudang</th>
                    <th class="px-4 py-3 text-right">Fisik</th>
                    <th class="px-4 py-3 text-right">Tersedia</th>
                    <th class="px-4 py-3 text-right">ROP</th>
                    <th class="px-4 py-3 text-right">Estimasi</th>
                    <th class="px-4 py-3 text-right">Usulan PR</th>
                    <th class="px-5 py-3 text-center">Status</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($evaluations as $ev)
                    @php
                        $stBadge = match($ev['stock_status']) {
                            'out_of_stock' => ['Kosong', 'bg-rose-100 text-rose-700'],
                            'critical' => ['Kritis', 'bg-orange-100 text-orange-700'],
                            'reorder_alert' => ['≤ ROP', 'bg-amber-100 text-amber-700'],
                            default => ['Normal', 'bg-emerald-100 text-emerald-700'],
                        };
                    @endphp
                    <tr class="hover:bg-slate-50/70">
                        <td class="px-5 py-3">
                            <div class="font-bold text-slate-900">{{ $ev['item_name'] }}</div>
                            <div class="text-[10px] text-slate-400">{{ $ev['item_code'] }} • {{ $ev['unit_name'] }}</div>
                        </td>
                        <td class="px-4 py-3 text-slate-600">{{ $ev['warehouse_name'] }}</td>
                        <td class="px-4 py-3 text-right">{{ $ev['physical_qty'] }}</td>
                        <td class="px-4 py-3 text-right font-bold text-slate-900">{{ $ev['available_qty'] }}</td>
                        <td class="px-4 py-3 text-right text-slate-500">{{ $ev['rop'] }}</td>
                        <td class="px-4 py-3 text-right text-slate-600">{{ $ev['days_of_supply'] !== null ? $ev['days_of_supply'].' hr' : '-' }}</td>
                        <td class="px-4 py-3 text-right font-bold text-[#ff6b3d]">{{ $ev['recommended_order_qty'] > 0 ? '+'.$ev['recommended_order_qty'] : '-' }}</td>
                        <td class="px-5 py-3 text-center">
                            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold {{ $stBadge[1] }}">{{ $stBadge[0] }}</span>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="px-5 py-8 text-center text-slate-400">Tidak ada data.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
