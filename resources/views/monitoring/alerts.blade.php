@extends('layouts.app')

@section('title', 'Perlu Tindakan')
@section('header', 'Perlu Tindakan')
@section('subheader', 'Stok menipis, kedaluwarsa & PO terlambat')

@section('content')
<!-- Filter Bar -->
<div class="bg-white rounded-3xl border border-slate-200/80 p-4 flex flex-wrap items-center justify-between gap-3">
    <div class="flex flex-wrap items-center gap-1.5 text-xs">
        <a href="{{ route('monitoring.alerts', ['status' => 'active']) }}"
           class="px-3.5 py-1.5 rounded-full font-semibold transition {{ $selectedStatus === 'active' && $selectedPriority === '' ? 'bg-slate-900 text-white' : 'bg-[#f4f6f9] text-slate-600 hover:bg-slate-200' }}">
            Semua Aktif
        </a>
        <a href="{{ route('monitoring.alerts', ['status' => 'active', 'priority' => 'critical']) }}"
           class="px-3.5 py-1.5 rounded-full font-semibold transition {{ $selectedPriority === 'critical' ? 'bg-rose-600 text-white' : 'bg-rose-50 text-rose-700 hover:bg-rose-100' }}">
            Kritis
        </a>
        <a href="{{ route('monitoring.alerts', ['status' => 'active', 'priority' => 'warning']) }}"
           class="px-3.5 py-1.5 rounded-full font-semibold transition {{ $selectedPriority === 'warning' ? 'bg-amber-500 text-white' : 'bg-amber-50 text-amber-700 hover:bg-amber-100' }}">
            Peringatan
        </a>
        <a href="{{ route('monitoring.alerts', ['status' => 'resolved']) }}"
           class="px-3.5 py-1.5 rounded-full font-semibold transition {{ $selectedStatus === 'resolved' ? 'bg-emerald-600 text-white' : 'bg-[#f4f6f9] text-slate-600 hover:bg-slate-200' }}">
            Selesai
        </a>
    </div>

    <form method="POST" action="{{ route('monitoring.alerts.sync') }}">
        @csrf
        <button type="submit" class="px-4 py-1.5 rounded-full bg-[#ff6b3d] hover:bg-[#e85a2c] text-white text-xs font-bold transition cursor-pointer">
            ↻ Refresh Data
        </button>
    </form>
</div>

<!-- Actionable List (Ringkas & Jelas) -->
<div class="bg-white rounded-3xl border border-slate-200/80 divide-y divide-slate-100 overflow-hidden">
    @forelse($alerts as $alert)
        @php
            [$typeLabel, $typeColor] = match($alert->alert_type) {
                'expired_item' => ['Kedaluwarsa', 'bg-rose-100 text-rose-700'],
                'expiry_warning' => ['Hampir Expired', 'bg-amber-100 text-amber-700'],
                'out_of_stock' => ['Stok Habis', 'bg-rose-100 text-rose-700'],
                'critical_stock' => ['Stok Kritis', 'bg-orange-100 text-[#ff6b3d]'],
                'low_stock' => ['Perlu Order', 'bg-amber-100 text-amber-700'],
                'unit_stock_alert' => ['Stok Unit Tipis', 'bg-sky-100 text-sky-700'],
                'delayed_po' => ['PO Terlambat', 'bg-violet-100 text-violet-700'],
                'stock_discrepancy' => ['Selisih Opname', 'bg-rose-100 text-rose-700'],
                'price_anomaly' => ['Harga Naik ≥15%', 'bg-amber-100 text-amber-700'],
                default => ['Info', 'bg-slate-100 text-slate-700'],
            };

            [$actionLabel, $actionUrl, $actionBtn] = match(true) {
                in_array($alert->alert_type, ['low_stock', 'critical_stock', 'out_of_stock'], true)
                    => ['Buat PR →', route('procurement.planning'), 'bg-slate-900 hover:bg-slate-800 text-white'],
                $alert->alert_type === 'unit_stock_alert'
                    => ['Kirim ke Unit →', route('unit-stocks.index', ['unit_id' => $alert->location_id]), 'bg-indigo-600 hover:bg-indigo-700 text-white'],
                in_array($alert->alert_type, ['expiry_warning', 'expired_item'], true)
                    => ['Cek Batch →', route('monitoring.batches'), 'bg-[#ff6b3d] hover:bg-[#e85a2c] text-white'],
                $alert->alert_type === 'delayed_po'
                    => ['Cek PO →', route('procurement.pos'), 'bg-slate-900 hover:bg-slate-800 text-white'],
                $alert->alert_type === 'stock_discrepancy'
                    => ['Cek Opname →', route('warehouse.opnames'), 'bg-slate-900 hover:bg-slate-800 text-white'],
                $alert->alert_type === 'price_anomaly'
                    => ['Cek Harga →', route('master.prices'), 'bg-amber-600 hover:bg-amber-700 text-white'],
                default
                    => ['Lihat →', route('dashboard'), 'bg-slate-900 text-white'],
            };
        @endphp

        <div class="px-5 py-4 flex flex-col sm:flex-row sm:items-center justify-between gap-4 hover:bg-slate-50/70 transition">
            <div class="min-w-0 flex-1 space-y-1">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold {{ $typeColor }}">{{ $typeLabel }}</span>
                    <span class="text-sm font-bold text-slate-900 truncate">{{ $alert->title }}</span>
                    <span class="text-[10px] text-slate-400">{{ $alert->triggered_at?->diffForHumans() }}</span>
                </div>
                <div class="text-xs text-slate-500 truncate">{{ \Illuminate\Support\Str::limit($alert->message, 110) }}</div>
            </div>

            <div class="flex items-center gap-2 flex-shrink-0 text-xs">
                <a href="{{ $actionUrl }}" class="px-4 py-2 rounded-full font-bold transition {{ $actionBtn }}">
                    {{ $actionLabel }}
                </a>

                @if($alert->status !== 'resolved')
                    <form method="POST" action="{{ route('monitoring.alerts.status', $alert) }}">
                        @csrf
                        <button type="submit" name="status" value="resolved" title="Tandai Selesai"
                                class="px-3.5 py-2 rounded-full bg-emerald-50 hover:bg-emerald-100 text-emerald-700 font-bold transition cursor-pointer">
                            Selesai ✓
                        </button>
                    </form>
                @else
                    <span class="px-3 py-1.5 rounded-full bg-emerald-50 text-emerald-700 font-bold text-[11px]">Selesai</span>
                @endif
            </div>
        </div>
    @empty
        <div class="p-12 text-center text-xs text-slate-400">
            Semua stok dan pesanan dalam kondisi aman. Tidak ada tindakan yang diperlukan.
        </div>
    @endforelse
</div>
@endsection
