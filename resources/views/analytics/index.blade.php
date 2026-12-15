@extends('layouts.app')

@section('title', 'Analitik KPI & Evaluasi Persediaan')
@section('header', 'Analitik Pendukung Keputusan, Indikator Kinerja (KPI) & Evaluasi Supplier')
@section('subheader', 'Tahap 3 Optimasi: Stockout Rate, Fill Rate, Inventory Accuracy, Slow/Non-Moving Inventory, dan Ketepatan Waktu Supplier (Bab 9.2, Bab 14 & Bab 17)')

@section('content')
    @php $canViewPrices = auth()->user()?->roleEnum()->canViewPrices() ?? false; @endphp

    <!-- 8 KPI Cards (Bab 17) -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white rounded-2xl border border-slate-200 p-5">
            <div class="text-xs text-slate-500 font-medium">Service Level / Fill Rate</div>
            <div class="text-2xl font-bold text-emerald-700 mt-1">{{ $kpis['fill_rate'] }}%</div>
            <div class="text-[11px] text-slate-400 mt-1">Persentase unit barang permintaan yang terpenuhi</div>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200 p-5">
            <div class="text-xs text-slate-500 font-medium">Stockout Rate</div>
            <div class="text-2xl font-bold {{ $kpis['stockout_rate'] > 10 ? 'text-rose-600' : 'text-slate-900' }} mt-1">
                {{ $kpis['stockout_rate'] }}%</div>
            <div class="text-[11px] text-slate-400 mt-1">Frekuensi lokasi-barang berparameter yang kosong</div>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200 p-5">
            <div class="text-xs text-slate-500 font-medium">Inventory Accuracy</div>
            <div class="text-2xl font-bold text-indigo-700 mt-1">{{ $kpis['inventory_accuracy'] }}%</div>
            <div class="text-[11px] text-slate-400 mt-1">Kesesuaian stok sistem terhadap hasil opname fisik</div>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200 p-5">
            <div class="text-xs text-slate-500 font-medium">Supplier On-Time Delivery</div>
            <div class="text-2xl font-bold text-main-dark mt-1">{{ $kpis['supplier_on_time_rate'] }}%</div>
            <div class="text-[11px] text-slate-400 mt-1">Ketepatan waktu kedatangan PO sesuai estimasi</div>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200 p-5">
            <div class="text-xs text-slate-500 font-medium">Avg Replenishment Time</div>
            <div class="text-2xl font-bold text-slate-900 mt-1">{{ $kpis['avg_replenishment_hours'] }} jam</div>
            <div class="text-[11px] text-slate-400 mt-1">Rata-rata waktu permintaan unit hingga diterima</div>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200 p-5">
            <div class="text-xs text-slate-500 font-medium">Barang Slow / Non-Moving</div>
            <div class="text-2xl font-bold text-amber-600 mt-1">{{ $kpis['slow_moving_count'] }} item</div>
            <div class="text-[11px] text-slate-400 mt-1">Pergerakan keluar rendah dalam 30 hari terakhir</div>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200 p-5">
            <div class="text-xs text-slate-500 font-medium">Stok Expired Terdeteksi</div>
            <div class="text-2xl font-bold text-rose-600 mt-1">{{ $kpis['expired_qty'] }} unit</div>
            <div class="text-[11px] text-slate-400 mt-1">
                @if($canViewPrices) Nilai: Rp {{ number_format($kpis['expired_value'], 0, ',', '.') }} @else Otomatis
                diblokir FEFO @endif
            </div>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200 p-5">
            <div class="text-xs text-slate-500 font-medium">Avg Alert Response Time</div>
            <div class="text-2xl font-bold text-slate-900 mt-1">{{ $kpis['avg_alert_response_hours'] }} jam</div>
            <div class="text-[11px] text-slate-400 mt-1">Rata-rata durasi penyelesaian notifikasi</div>
        </div>
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-2 gap-6">
        <!-- Evaluasi Performa Supplier -->
        <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-200">
                <h2 class="text-sm font-bold text-slate-900">Evaluasi Kinerja Supplier (On-Time &amp; Fulfillment Rate)</h2>
            </div>
            <table class="w-full text-xs text-left">
                <thead class="bg-slate-50 text-slate-600 uppercase text-[11px] border-b border-slate-200">
                    <tr>
                        <th class="px-4 py-3">Supplier</th>
                        <th class="px-4 py-3 text-center">Lead Time</th>
                        <th class="px-4 py-3 text-center">Jml PO</th>
                        <th class="px-4 py-3 text-right">On-Time %</th>
                        <th class="px-4 py-3 text-right">Fulfillment %</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($supplier_performance as $sp)
                        <tr>
                            <td class="px-4 py-3 font-semibold text-slate-900">{{ $sp['supplier_name'] }} <span
                                    class="text-slate-400 font-mono">({{ $sp['supplier_code'] }})</span></td>
                            <td class="px-4 py-3 text-center">{{ $sp['lead_time_days'] }} hr</td>
                            <td class="px-4 py-3 text-center">{{ $sp['po_count'] }}</td>
                            <td
                                class="px-4 py-3 text-right font-bold {{ $sp['on_time_rate'] < 80 ? 'text-rose-600' : 'text-emerald-700' }}">
                                {{ $sp['on_time_rate'] }}%</td>
                            <td class="px-4 py-3 text-right font-bold text-indigo-700">{{ $sp['fulfillment_rate'] }}%</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <!-- Barang Konsumsi Tertinggi -->
        <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-200">
                <h2 class="text-sm font-bold text-slate-900">Barang dengan Pengeluaran / Konsumsi Tertinggi (30 Hari)</h2>
            </div>
            <table class="w-full text-xs text-left">
                <thead class="bg-slate-50 text-slate-600 uppercase text-[11px] border-b border-slate-200">
                    <tr>
                        <th class="px-4 py-3">Barang</th>
                        <th class="px-4 py-3">Kategori</th>
                        <th class="px-4 py-3 text-right">Keluar 30 Hr</th>
                        <th class="px-4 py-3 text-right">Stok Saat Ini</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($top_consumed_items as $tc)
                        <tr>
                            <td class="px-4 py-3 font-semibold text-slate-900">{{ $tc['item_name'] }}</td>
                            <td class="px-4 py-3 text-slate-500">{{ $tc['category_name'] }}</td>
                            <td class="px-4 py-3 text-right font-bold text-indigo-700">{{ $tc['outbound_30d_qty'] }}
                                {{ $tc['uom'] }}</td>
                            <td class="px-4 py-3 text-right">{{ $tc['total_physical_qty'] }} {{ $tc['uom'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <!-- Analisis Slow-Moving & Non-Moving -->
    <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-200">
            <h2 class="text-sm font-bold text-slate-900">Analisis Persediaan Slow-Moving &amp; Non-Moving (Pencegahan
                Overstock &amp; Risiko Kedaluwarsa)</h2>
        </div>
        <table class="w-full text-xs text-left">
            <thead class="bg-slate-50 text-slate-600 uppercase text-[11px] border-b border-slate-200">
                <tr>
                    <th class="px-4 py-3">Kode &amp; Nama Barang</th>
                    <th class="px-4 py-3">Kategori</th>
                    <th class="px-4 py-3 text-right">Total Stok Fisik</th>
                    <th class="px-4 py-3 text-right">Pengeluaran 30 Hr</th>
                    @if($canViewPrices)
                    <th class="px-4 py-3 text-right">Nilai Tertahan</th>@endif
                    <th class="px-4 py-3 text-center">Klasifikasi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($slow_moving_items as $sm)
                    <tr>
                        <td class="px-4 py-3 font-semibold text-slate-900">{{ $sm['item_code'] }} — {{ $sm['item_name'] }}</td>
                        <td class="px-4 py-3">{{ $sm['category_name'] }}</td>
                        <td class="px-4 py-3 text-right font-semibold">{{ $sm['total_physical_qty'] }} {{ $sm['uom'] }}</td>
                        <td class="px-4 py-3 text-right">{{ $sm['outbound_30d_qty'] }} {{ $sm['uom'] }}</td>
                        @if($canViewPrices)
                            <td class="px-4 py-3 text-right">Rp {{ number_format($sm['stock_value'], 0, ',', '.') }}</td>
                        @endif
                        <td class="px-4 py-3 text-center">
                            <span
                                class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold {{ $sm['movement_class'] === 'non_moving' ? 'bg-rose-100 text-rose-800' : 'bg-amber-100 text-amber-800' }}">
                                {{ strtoupper($sm['movement_class']) }}
                            </span>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="px-4 py-6 text-center text-slate-400">Seluruh barang persediaan bergerak aktif
                            (Fast-Moving).</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection