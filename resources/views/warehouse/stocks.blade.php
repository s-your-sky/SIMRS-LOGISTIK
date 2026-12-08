@extends('layouts.app')

@section('title', 'Stok Gudang')
@section('header', 'Manajemen Stok Gudang & Rincian Batch')
@section('subheader', 'Pemisahan stok fisik, dialokasikan, karantina/expired, dalam perjalanan, dan stok tersedia (Bab 2.3 & Bab 5.8)')

@section('content')
<div class="bg-white rounded-2xl border border-slate-200 p-4 flex flex-wrap items-center justify-between gap-3">
    <div class="flex flex-wrap gap-2 text-xs">
        @foreach($warehouses as $wh)
            <a href="{{ route('warehouse.stocks', ['warehouse_id' => $wh->id]) }}"
               class="px-3.5 py-1.5 rounded-xl font-semibold border {{ $selectedWarehouse?->id === $wh->id ? 'bg-teal-600 border-teal-600 text-white' : 'bg-white border-slate-300 text-slate-700 hover:bg-slate-50' }}">
                {{ $wh->name }} ({{ $wh->code }})
            </a>
        @endforeach
    </div>
    <div class="flex gap-2 text-xs">
        <a href="{{ route('warehouse.transfers') }}" class="px-3 py-1.5 rounded-lg border border-slate-300 font-semibold text-slate-700">Mutasi Gudang</a>
        <a href="{{ route('warehouse.opnames') }}" class="px-3 py-1.5 rounded-lg bg-slate-900 text-white font-semibold">Stok Opname</a>
    </div>
</div>

<!-- Ringkasan Posisi Stok per Barang -->
<div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
    <div class="px-5 py-4 border-b border-slate-200">
        <h2 class="text-sm font-bold text-slate-900">Ringkasan Stok — {{ $selectedWarehouse?->name }}</h2>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full text-xs text-left">
            <thead class="bg-slate-50 text-slate-600 uppercase text-[11px] border-b border-slate-200">
                <tr>
                    <th class="px-4 py-3">Kode &amp; Barang</th>
                    <th class="px-4 py-3 text-right">Stok Fisik</th>
                    <th class="px-4 py-3 text-right">Dialokasikan</th>
                    <th class="px-4 py-3 text-right">Karantina / Exp</th>
                    <th class="px-4 py-3 text-right">Stok Tersedia</th>
                    <th class="px-4 py-3 text-right">On-Order PO</th>
                    <th class="px-4 py-3 text-right">Inv. Position</th>
                    <th class="px-4 py-3 text-right">ROP / Max</th>
                    <th class="px-4 py-3 text-center">Status</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach($stockRows as $row)
                    @php
                        $badge = match($row['stock_status']) {
                            'out_of_stock' => ['Out of Stock', 'bg-rose-100 text-rose-800'],
                            'critical' => ['Critical', 'bg-orange-100 text-orange-800'],
                            'reorder_alert' => ['Reorder Alert', 'bg-amber-100 text-amber-800'],
                            default => ['Normal', 'bg-emerald-100 text-emerald-800'],
                        };
                    @endphp
                    <tr class="hover:bg-slate-50">
                        <td class="px-4 py-3">
                            <div class="font-bold text-slate-900">{{ $row['item_name'] }}</div>
                            <div class="text-[11px] text-slate-400">{{ $row['item_code'] }} • {{ $row['unit_name'] }}</div>
                        </td>
                        <td class="px-4 py-3 text-right font-medium">{{ $row['physical_qty'] }}</td>
                        <td class="px-4 py-3 text-right text-amber-700">{{ $row['reserved_qty'] }}</td>
                        <td class="px-4 py-3 text-right text-rose-600">{{ $row['quarantine_qty'] + $row['expired_qty'] }}</td>
                        <td class="px-4 py-3 text-right font-bold text-slate-900">{{ $row['available_qty'] }}</td>
                        <td class="px-4 py-3 text-right text-indigo-700">{{ $row['on_order_qty'] }}</td>
                        <td class="px-4 py-3 text-right font-semibold">{{ $row['inventory_position'] }}</td>
                        <td class="px-4 py-3 text-right text-slate-500">{{ $row['rop'] }} / {{ $row['target_stock'] }}</td>
                        <td class="px-4 py-3 text-center">
                            <span class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold {{ $badge[1] }}">{{ $badge[0] }}</span>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>

<!-- Rincian Saldo per Batch & Rak -->
<div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
    <div class="px-5 py-4 border-b border-slate-200">
        <h2 class="text-sm font-bold text-slate-900">Rincian Saldo per Nomor Batch / Lot &amp; Lokasi Rak (Urutan FEFO)</h2>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full text-xs text-left">
            <thead class="bg-slate-50 text-slate-600 uppercase text-[11px] border-b border-slate-200">
                <tr>
                    <th class="px-4 py-3">Barang</th>
                    <th class="px-4 py-3">Batch / Lot</th>
                    <th class="px-4 py-3">Kedaluwarsa</th>
                    <th class="px-4 py-3">Lokasi Rak</th>
                    <th class="px-4 py-3 text-right">Fisik</th>
                    <th class="px-4 py-3 text-right">Dialokasikan</th>
                    <th class="px-4 py-3 text-right">In-Transit</th>
                    <th class="px-4 py-3 text-right">Karantina</th>
                    <th class="px-4 py-3 text-right">Tersedia Layak</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($batchBreakdown as $bal)
                    @php
                        $days = $bal->batch?->daysUntilExpiry();
                    @endphp
                    <tr class="hover:bg-slate-50">
                        <td class="px-4 py-2.5 font-semibold text-slate-900">{{ $bal->item?->name }}</td>
                        <td class="px-4 py-2.5 font-mono">{{ $bal->batch?->batch_number ?? 'NON-BATCH' }}</td>
                        <td class="px-4 py-2.5">
                            @if($bal->batch?->expiry_date)
                                <span class="{{ $days < 0 ? 'text-rose-700 font-bold' : ($days <= 30 ? 'text-amber-700 font-semibold' : 'text-slate-700') }}">
                                    {{ $bal->batch->expiry_date->format('d M Y') }} ({{ $days }} hr)
                                </span>
                            @else
                                <span class="text-slate-400">-</span>
                            @endif
                        </td>
                        <td class="px-4 py-2.5">{{ $bal->warehouseLocation?->location_code ?? 'Utama' }}</td>
                        <td class="px-4 py-2.5 text-right">{{ $bal->physical_qty }}</td>
                        <td class="px-4 py-2.5 text-right text-amber-700">{{ $bal->reserved_qty }}</td>
                        <td class="px-4 py-2.5 text-right text-sky-700">{{ $bal->in_transit_qty }}</td>
                        <td class="px-4 py-2.5 text-right text-rose-600">{{ $bal->quarantine_qty }}</td>
                        <td class="px-4 py-2.5 text-right font-bold text-emerald-700">{{ $bal->availableQty() }} {{ $bal->item?->baseUnit?->name }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="9" class="px-4 py-6 text-center text-slate-400">Belum ada saldo batch aktif di gudang ini.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
