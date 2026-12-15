@extends('layouts.app')

@section('title', 'Stok Unit & Replenishment')
@section('header', 'Manajemen Stok Unit Pelayanan & Smart Replenishment')
@section('subheader', 'Pemantauan stok fisik unit, In-Transit dari gudang, batas minimum unit, dan usulan pengisian ulang otomatis (Bab 5.9 & Skenario B)')

@section('content')
@php $canOperateUnit = auth()->user()?->roleEnum()->canOperateUnit() ?? false; @endphp

<div class="bg-white rounded-2xl border border-slate-200 p-4 flex flex-wrap items-center justify-between gap-3">
    <div class="flex flex-wrap gap-2 text-xs">
        @foreach($units as $u)
            <a href="{{ route('unit-stocks.index', ['unit_id' => $u->id]) }}"
               class="px-3.5 py-1.5 rounded-xl font-semibold border {{ $selectedUnit?->id === $u->id ? 'bg-indigo-600 border-indigo-600 text-white' : 'bg-white border-slate-300 text-slate-700 hover:bg-slate-50' }}">
                {{ $u->unit_name }} ({{ $u->unit_code }})
            </a>
        @endforeach
    </div>

    @if($selectedUnit && $canOperateUnit)
        <div class="flex gap-2 text-xs">
            <a href="{{ route('unit-stocks.consumptions', ['unit_id' => $selectedUnit->id]) }}" class="px-3 py-1.5 rounded-lg border border-slate-300 font-semibold text-slate-700">Catat Konsumsi Unit</a>
            <form method="POST" action="{{ route('unit-stocks.replenish', $selectedUnit) }}">
                @csrf
                <button type="submit" class="px-3.5 py-1.5 rounded-lg bg-main text-slate-900 font-semibold hover:bg-main-hover cursor-pointer">
                    ⚡ Buat Permintaan Replenishment Otomatis
                </button>
            </form>
        </div>
    @endif
</div>

<!-- Evaluasi Replenishment Unit -->
<div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
    <div class="px-5 py-4 border-b border-slate-200">
        <h2 class="text-sm font-bold text-slate-900">Evaluasi Persediaan &amp; Kebutuhan Replenishment — {{ $selectedUnit?->unit_name }}</h2>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full text-xs text-left">
            <thead class="bg-slate-50 text-slate-600 uppercase text-[11px] border-b border-slate-200">
                <tr>
                    <th class="px-4 py-3">Barang</th>
                    <th class="px-4 py-3 text-right">Stok Unit</th>
                    <th class="px-4 py-3 text-right">In-Transit</th>
                    <th class="px-4 py-3 text-right">Min / Target Unit</th>
                    <th class="px-4 py-3 text-right">Stok Gudang Utama</th>
                    <th class="px-4 py-3 text-right">Rekomendasi Replenish</th>
                    <th class="px-4 py-3 text-center">Status</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($replenishmentRows as $row)
                    <tr class="hover:bg-slate-50">
                        <td class="px-4 py-3">
                            <div class="font-bold text-slate-900">{{ $row['item_name'] }}</div>
                            <div class="text-[11px] text-slate-400">{{ $row['item_code'] }} • {{ $row['uom'] }}</div>
                        </td>
                        <td class="px-4 py-3 text-right font-bold {{ $row['available_qty'] <= $row['min_stock'] ? 'text-rose-600' : 'text-slate-900' }}">
                            {{ $row['available_qty'] }}
                        </td>
                        <td class="px-4 py-3 text-right text-sky-700 font-semibold">{{ $row['in_transit_qty'] }}</td>
                        <td class="px-4 py-3 text-right text-slate-600">{{ $row['min_stock'] }} / {{ $row['max_stock'] }}</td>
                        <td class="px-4 py-3 text-right font-semibold text-emerald-700">{{ $row['warehouse_available_qty'] }}</td>
                        <td class="px-4 py-3 text-right font-bold text-indigo-700">
                            {{ $row['recommended_replenish_qty'] > 0 ? '+'.$row['recommended_replenish_qty'].' '.$row['uom'] : '-' }}
                        </td>
                        <td class="px-4 py-3 text-center">
                            @if($row['status'] === 'out_of_stock')
                                <span class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-rose-100 text-rose-800">Habis di Unit</span>
                            @elseif($row['status'] === 'needs_replenishment')
                                <span class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-amber-100 text-amber-800">Perlu Replenishment</span>
                            @else
                                <span class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-100 text-emerald-800">Aman</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="px-4 py-8 text-center text-slate-400">Belum ada parameter stok minimum untuk unit ini. Atur pada menu Parameter ROP &amp; Safety Stock.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<!-- Rincian Saldo Batch di Unit -->
<div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
    <div class="px-5 py-4 border-b border-slate-200">
        <h2 class="text-sm font-bold text-slate-900">Rincian Saldo Fisik &amp; Batch di {{ $selectedUnit?->unit_name }}</h2>
    </div>
    <table class="w-full text-xs text-left">
        <thead class="bg-slate-50 text-slate-600 uppercase text-[11px] border-b border-slate-200">
            <tr>
                <th class="px-4 py-3">Barang</th>
                <th class="px-4 py-3">Nomor Batch</th>
                <th class="px-4 py-3">Kedaluwarsa</th>
                <th class="px-4 py-3 text-right">Stok Fisik Unit</th>
                <th class="px-4 py-3 text-right">Dalam Perjalanan (In-Transit)</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
            @forelse($unitBalances as $ub)
                <tr>
                    <td class="px-4 py-2.5 font-semibold text-slate-900">{{ $ub->item?->name }}</td>
                    <td class="px-4 py-2.5 font-mono">{{ $ub->batch?->batch_number ?? 'NON-BATCH' }}</td>
                    <td class="px-4 py-2.5">{{ $ub->batch?->expiry_date?->format('d M Y') ?? '-' }}</td>
                    <td class="px-4 py-2.5 text-right font-bold">{{ $ub->physical_qty }} {{ $ub->item?->baseUnit?->name }}</td>
                    <td class="px-4 py-2.5 text-right text-sky-700 font-semibold">{{ $ub->in_transit_qty }} {{ $ub->item?->baseUnit?->name }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="px-4 py-6 text-center text-slate-400">Belum ada saldo fisik atau pengiriman menuju unit ini.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection
