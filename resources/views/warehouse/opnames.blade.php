@extends('layouts.app')

@section('title', 'Stok Opname & Penyesuaian')
@section('header', 'Stok Opname Fisik & Persetujuan Penyesuaian Stok')
@section('subheader', 'Rekonsiliasi stok sistem vs fisik dengan persetujuan berjenjang dan jejak audit (Bab 7, LG-014 & LG-015)')

@section('content')
@php
    $canWarehouse = auth()->user()?->roleEnum()->canManageWarehouse() ?? false;
    $canApproveAdj = auth()->user()?->roleEnum()->canApproveAdjustment() ?? false;
@endphp

@if($canWarehouse)
<div class="bg-white rounded-2xl border border-slate-200 p-5">
    <h2 class="text-sm font-bold text-slate-900 mb-3">+ Catat Penghitungan Fisik Stok Opname</h2>
    <form method="POST" action="{{ route('warehouse.opnames.store') }}" class="grid grid-cols-1 md:grid-cols-6 gap-3 text-xs items-end">
        @csrf
        <div>
            <label class="font-semibold block mb-1">Gudang *</label>
            <select name="warehouse_id" required class="w-full rounded-lg border border-slate-300 px-3 py-1.5 bg-white">
                @foreach($warehouses as $wh)
                    <option value="{{ $wh->id }}">{{ $wh->name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="font-semibold block mb-1">Tanggal Opname *</label>
            <input type="date" name="opname_date" value="{{ now()->format('Y-m-d') }}" required class="w-full rounded-lg border border-slate-300 px-3 py-1.5">
        </div>
        <div class="md:col-span-2">
            <label class="font-semibold block mb-1">Pilih Saldo Barang / Batch *</label>
            <select name="balance_id" required class="w-full rounded-lg border border-slate-300 px-3 py-1.5 bg-white">
                @foreach($balances as $b)
                    <option value="{{ $b->id }}">
                        Gudang #{{ $b->location_id }} — {{ $b->item?->name }} @if($b->batch) [Batch {{ $b->batch->batch_number }}] @endif (Sistem: {{ $b->physical_qty }} {{ $b->item?->baseUnit?->name }})
                    </option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="font-semibold block mb-1">Hasil Hitung Fisik *</label>
            <input type="number" step="0.01" min="0" name="physical_qty" required placeholder="Contoh: 28" class="w-full rounded-lg border border-slate-300 px-3 py-1.5">
        </div>
        <div>
            <label class="font-semibold block mb-1">Alasan / Keterangan</label>
            <input type="text" name="reason" placeholder="Kemasan rusak / selisih hitung" class="w-full rounded-lg border border-slate-300 px-3 py-1.5">
        </div>
        <div class="md:col-span-6 flex justify-end">
            <button type="submit" class="px-4 py-2 rounded-xl bg-slate-900 text-white font-semibold cursor-pointer">Simpan Hasil Stok Opname</button>
        </div>
    </form>
</div>
@endif

<div class="grid grid-cols-1 xl:grid-cols-2 gap-6">
    <!-- Daftar Stok Opname -->
    <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-200">
            <h2 class="text-sm font-bold text-slate-900">Riwayat Sesi Stok Opname</h2>
        </div>
        <table class="w-full text-xs text-left">
            <thead class="bg-slate-50 text-slate-600 uppercase text-[11px] border-b border-slate-200">
                <tr>
                    <th class="px-4 py-3">No. Opname</th>
                    <th class="px-4 py-3">Barang &amp; Gudang</th>
                    <th class="px-4 py-3 text-right">Sistem vs Fisik</th>
                    <th class="px-4 py-3 text-center">Status</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($opnames as $opn)
                    @php $firstLine = $opn->lines->first(); @endphp
                    <tr>
                        <td class="px-4 py-3">
                            <div class="font-mono font-bold">{{ $opn->opname_no }}</div>
                            <div class="text-[11px] text-slate-400">{{ $opn->opname_date?->format('d M Y') }}</div>
                        </td>
                        <td class="px-4 py-3">
                            <div class="font-semibold text-slate-900">{{ $firstLine?->item?->name }}</div>
                            <div class="text-[11px] text-slate-500">{{ $opn->warehouse?->name }} @if($firstLine?->batch) • Batch {{ $firstLine->batch->batch_number }} @endif</div>
                        </td>
                        <td class="px-4 py-3 text-right">
                            <div>{{ $firstLine?->system_qty }} → <strong>{{ $firstLine?->physical_qty }}</strong></div>
                            <div class="text-[11px] font-bold {{ ($firstLine?->difference_qty ?? 0) < 0 ? 'text-rose-600' : 'text-main-dark' }}">
                                Selisih: {{ $firstLine?->difference_qty }}
                            </div>
                        </td>
                        <td class="px-4 py-3 text-center">
                            <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $opn->status === 'approved' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">
                                {{ $opn->status }}
                            </span>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="px-4 py-6 text-center text-slate-400">Belum ada sesi stok opname.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <!-- Persetujuan Stock Adjustment -->
    <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-200">
            <h2 class="text-sm font-bold text-slate-900">Dokumen Penyesuaian Stok (Stock Adjustments)</h2>
        </div>
        <table class="w-full text-xs text-left">
            <thead class="bg-slate-50 text-slate-600 uppercase text-[11px] border-b border-slate-200">
                <tr>
                    <th class="px-4 py-3">No. Adjustment</th>
                    <th class="px-4 py-3">Barang &amp; Alasan</th>
                    <th class="px-4 py-3 text-right">Perubahan</th>
                    <th class="px-4 py-3 text-right">Otorisasi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($adjustments as $adj)
                    @php $adjLine = $adj->lines->first(); @endphp
                    <tr>
                        <td class="px-4 py-3 font-mono font-bold">{{ $adj->adjustment_no }}</td>
                        <td class="px-4 py-3">
                            <div class="font-semibold text-slate-900">{{ $adjLine?->item?->name }}</div>
                            <div class="text-[11px] text-slate-500">{{ $adj->reason }}</div>
                        </td>
                        <td class="px-4 py-3 text-right font-bold {{ ($adjLine?->qty_change ?? 0) < 0 ? 'text-rose-600' : 'text-emerald-700' }}">
                            {{ ($adjLine?->qty_change ?? 0) > 0 ? '+'.$adjLine?->qty_change : $adjLine?->qty_change }}
                        </td>
                        <td class="px-4 py-3 text-right">
                            @if($adj->approval_status === 'pending' && $canApproveAdj)
                                <form method="POST" action="{{ route('warehouse.adjustments.approve', $adj) }}">
                                    @csrf
                                    <button type="submit" class="px-3 py-1 rounded-lg bg-main hover:bg-main-hover text-slate-900 font-semibold cursor-pointer">Setujui &amp; Posting</button>
                                </form>
                            @else
                                <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $adj->approval_status === 'approved' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">
                                    {{ strtoupper($adj->approval_status) }}
                                </span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="px-4 py-6 text-center text-slate-400">Belum ada pengajuan penyesuaian stok.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
