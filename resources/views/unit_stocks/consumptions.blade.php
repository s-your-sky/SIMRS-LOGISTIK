@extends('layouts.app')

@section('title', 'Penggunaan Barang Unit')
@section('header', 'Pencatatan Konsumsi / Penggunaan Barang di Unit Pelayanan')
@section('subheader', 'Mencatat konsumsi aktual unit untuk akurasi stok unit dan perhitungan rata-rata penggunaan harian (Bab 5.9)')

@section('content')
@php
    $user = auth()->user();
    $canOperateUnit = $user?->roleEnum()->canOperateUnit() ?? false;
    $isUnitLocked = ($user?->hospital_unit_id !== null) && ! ($user?->can_access_all_locations ?? false);
@endphp

@if($canOperateUnit)
<div class="bg-white rounded-2xl border border-slate-200 p-5">
    <h2 class="text-sm font-bold text-slate-900 mb-3">+ Catat Penggunaan Barang Pelayanan</h2>
    <form method="POST" action="{{ route('unit-stocks.consumptions.store') }}" class="grid grid-cols-1 md:grid-cols-5 gap-3 text-xs items-end">
        @csrf
        <div class="md:col-span-2">
            <label class="font-semibold block mb-1">Pilih Saldo Barang Unit *</label>
            <select name="balance_id" required class="w-full rounded-lg border border-slate-300 px-3 py-1.5 bg-white">
                @foreach($availableUnitBalances as $ub)
                    <option value="{{ $ub->id }}">
                        @if(! $isUnitLocked){{ $unitNames[$ub->location_id] ?? 'Unit' }} — @endif{{ $ub->item?->name }} @if($ub->batch) [Batch {{ $ub->batch->batch_number }}] @endif (Tersedia: {{ (int) $ub->availableQty() }} {{ $ub->item?->baseUnit?->name }})
                    </option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="font-semibold block mb-1">Jumlah Digunakan *</label>
            <input type="number" step="1" min="1" name="quantity" value="1" required class="w-full rounded-lg border border-slate-300 px-3 py-1.5">
        </div>
        <div>
            <label class="font-semibold block mb-1">Keperluan / Tindakan *</label>
            <input type="text" name="activity_purpose" required placeholder="Tindakan pasien IGD shift pagi" class="w-full rounded-lg border border-slate-300 px-3 py-1.5">
        </div>
        <button type="submit" class="px-4 py-2 rounded-xl bg-main hover:bg-main-hover text-slate-900 font-semibold cursor-pointer">Catat Konsumsi</button>
    </form>
</div>
@endif

<div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
    <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between">
        <h2 class="text-sm font-bold text-slate-900">Riwayat Penggunaan Barang Unit</h2>
    </div>
    <table class="w-full text-xs text-left">
        <thead class="bg-slate-50 text-slate-600 uppercase text-[11px] border-b border-slate-200">
            <tr>
                <th class="px-4 py-3">No. Konsumsi &amp; Waktu</th>
                @if(! $isUnitLocked)
                    <th class="px-4 py-3">Unit</th>
                @endif
                <th class="px-4 py-3">Barang &amp; Batch</th>
                <th class="px-4 py-3 text-right">Jumlah</th>
                <th class="px-4 py-3">Keperluan</th>
                <th class="px-4 py-3">Petugas</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
            @forelse($consumptions as $c)
                <tr>
                    <td class="px-4 py-3">
                        <div class="font-mono font-bold">{{ $c->consumption_no }}</div>
                        <div class="text-[11px] text-slate-400">{{ $c->consumption_date?->format('d M Y H:i') }}</div>
                    </td>
                    @if(! $isUnitLocked)
                        <td class="px-4 py-3 font-semibold">{{ $c->hospitalUnit?->unit_name }}</td>
                    @endif
                    <td class="px-4 py-3">
                        <div class="font-semibold text-slate-900">{{ $c->item?->name }}</div>
                        <div class="text-[11px] text-slate-400">Batch: {{ $c->batch?->batch_number ?? '-' }}</div>
                    </td>
                    <td class="px-4 py-3 text-right font-bold text-rose-700">-{{ $c->quantity }} {{ $c->item?->baseUnit?->name }}</td>
                    <td class="px-4 py-3">{{ $c->activity_purpose }}</td>
                    <td class="px-4 py-3">{{ $c->recorder?->name }}</td>
                </tr>
            @empty
                <tr><td colspan="{{ $isUnitLocked ? 5 : 6 }}" class="px-4 py-8 text-center text-slate-400">Belum ada pencatatan konsumsi aktual unit.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection
