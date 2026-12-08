@extends('layouts.app')

@section('title', 'Kartu Stok')
@section('header', 'Kartu Stok & Riwayat Mutasi Pergerakan Barang')
@section('subheader', 'Jejak transaksi tidak dapat dihapus; koreksi dilakukan melalui Transaksi Pembalik dengan alasan dan otorisasi (Bab 5.8 & LG-018)')

@section('content')
@php $canReverse = auth()->user()?->roleEnum()->canApproveAdjustment() ?? false; @endphp

<form method="GET" action="{{ route('warehouse.stock-cards') }}" class="bg-white rounded-2xl border border-slate-200 p-4 flex flex-wrap items-center gap-3 text-xs">
    <select name="item_id" class="rounded-lg border border-slate-300 px-3 py-1.5 bg-white">
        <option value="">Semua Barang</option>
        @foreach($items as $item)
            <option value="{{ $item->id }}" @selected($selectedItemId === $item->id)>{{ $item->item_code }} — {{ $item->name }}</option>
        @endforeach
    </select>
    <select name="location_type" class="rounded-lg border border-slate-300 px-3 py-1.5 bg-white">
        <option value="">Semua Tipe Lokasi</option>
        <option value="warehouse" @selected($selectedLocationType === 'warehouse')>Gudang</option>
        <option value="unit" @selected($selectedLocationType === 'unit')>Unit Pelayanan</option>
    </select>
    <button type="submit" class="px-4 py-1.5 rounded-lg bg-slate-900 text-white font-semibold cursor-pointer">Filter Kartu Stok</button>
</form>

<div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full text-xs text-left">
            <thead class="bg-slate-50 text-slate-600 uppercase text-[11px] border-b border-slate-200">
                <tr>
                    <th class="px-4 py-3">Waktu &amp; No. Transaksi</th>
                    <th class="px-4 py-3">Jenis</th>
                    <th class="px-4 py-3">Lokasi</th>
                    <th class="px-4 py-3">Barang &amp; Batch</th>
                    <th class="px-4 py-3 text-right">Masuk</th>
                    <th class="px-4 py-3 text-right">Keluar</th>
                    <th class="px-4 py-3 text-right">Saldo Akhir</th>
                    <th class="px-4 py-3">Petugas &amp; Catatan</th>
                    @if($canReverse)<th class="px-4 py-3 text-right">Koreksi Pembalik</th>@endif
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($lines as $line)
                    @php
                        $tx = $line->transaction;
                        $locLabel = $line->location_type === 'warehouse'
                            ? ($warehouses[$line->location_id] ?? 'Gudang #'.$line->location_id)
                            : ($units[$line->location_id] ?? 'Unit #'.$line->location_id);
                    @endphp
                    <tr class="hover:bg-slate-50 {{ $tx?->is_reversed ? 'bg-rose-50/40' : '' }}">
                        <td class="px-4 py-3">
                            <div class="font-mono font-bold text-slate-900">{{ $tx?->transaction_no }}</div>
                            <div class="text-[11px] text-slate-400">{{ $tx?->transaction_date?->format('d M Y H:i') }}</div>
                        </td>
                        <td class="px-4 py-3">
                            <span class="px-2 py-0.5 rounded bg-slate-100 font-semibold text-slate-700">{{ $tx?->transaction_type }}</span>
                            @if($tx?->is_reversed)
                                <span class="px-1.5 py-0.5 rounded bg-rose-100 text-rose-700 text-[10px] font-bold">DIBALIK</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 font-medium">{{ $locLabel }}</td>
                        <td class="px-4 py-3">
                            <div class="font-semibold text-slate-900">{{ $line->item?->name }}</div>
                            <div class="text-[11px] text-slate-400">Batch: {{ $line->batch?->batch_number ?? '-' }}</div>
                        </td>
                        <td class="px-4 py-3 text-right font-semibold text-emerald-700">{{ $line->qty_in > 0 ? '+'.$line->qty_in : '-' }}</td>
                        <td class="px-4 py-3 text-right font-semibold text-rose-700">{{ $line->qty_out > 0 ? '-'.$line->qty_out : '-' }}</td>
                        <td class="px-4 py-3 text-right font-bold text-slate-900">{{ $line->balance_after }} {{ $line->unit?->name }}</td>
                        <td class="px-4 py-3">
                            <div class="font-medium">{{ $tx?->creator?->name ?? 'Sistem' }}</div>
                            <div class="text-[11px] text-slate-500">{{ $line->notes ?: $tx?->notes }}</div>
                        </td>
                        @if($canReverse)
                            <td class="px-4 py-3 text-right">
                                @if($tx && !$tx->is_reversed && $tx->transaction_type !== 'reversal')
                                    <form method="POST" action="{{ route('warehouse.transactions.reverse', $tx) }}" class="inline-flex items-center gap-1">
                                        @csrf
                                        <input type="text" name="reason" required placeholder="Alasan koreksi..." class="w-28 rounded border border-slate-300 px-2 py-1 text-[11px]">
                                        <button type="submit" class="px-2 py-1 rounded bg-rose-600 text-white text-[11px] font-semibold cursor-pointer">Balik</button>
                                    </form>
                                @else
                                    <span class="text-slate-400 text-[11px]">-</span>
                                @endif
                            </td>
                        @endif
                    </tr>
                @empty
                    <tr>
                        <td colspan="9" class="px-4 py-8 text-center text-slate-400">Belum ada catatan kartu stok.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
