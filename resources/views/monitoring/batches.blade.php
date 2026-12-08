@extends('layouts.app')

@section('title', 'Batch, Lot & Expiry Monitoring')
@section('header', 'Monitoring Batch / Lot, Masa Kedaluwarsa & Prioritas FEFO')
@section('subheader', 'Klasifikasi 5 tingkat masa berlaku (>90 hari, 60–90 hari, 30–59 hari, 1–29 hari, dan Expired) serta pemblokiran distribusi otomatis (Bab 5.11)')

@section('content')
@php $canWarehouse = auth()->user()?->roleEnum()->canManageWarehouse() ?? false; @endphp

<!-- 5 Tier Cards (Bab 5.11.B) -->
<div class="grid grid-cols-2 md:grid-cols-5 gap-3 text-xs">
    <a href="{{ route('monitoring.batches', ['tier' => 'expired']) }}" class="p-4 rounded-2xl border {{ $selectedTier === 'expired' ? 'ring-2 ring-rose-600' : '' }} bg-rose-50 border-rose-200">
        <div class="font-bold text-rose-800">Expired (&lt; 0 Hari)</div>
        <div class="text-2xl font-bold text-rose-900 mt-1">{{ $tierCounts['expired'] }}</div>
        <div class="text-[11px] text-rose-700 mt-0.5">Blokir &amp; Karantina</div>
    </a>
    <a href="{{ route('monitoring.batches', ['tier' => 'imminent']) }}" class="p-4 rounded-2xl border {{ $selectedTier === 'imminent' ? 'ring-2 ring-orange-600' : '' }} bg-orange-50 border-orange-200">
        <div class="font-bold text-orange-800">Segera Exp (1–29 Hr)</div>
        <div class="text-2xl font-bold text-orange-900 mt-1">{{ $tierCounts['imminent'] }}</div>
        <div class="text-[11px] text-orange-700 mt-0.5">Tindak lanjut prioritas</div>
    </a>
    <a href="{{ route('monitoring.batches', ['tier' => 'near_expiry']) }}" class="p-4 rounded-2xl border {{ $selectedTier === 'near_expiry' ? 'ring-2 ring-amber-600' : '' }} bg-amber-50 border-amber-200">
        <div class="font-bold text-amber-800">Mendekati (30–59 Hr)</div>
        <div class="text-2xl font-bold text-amber-900 mt-1">{{ $tierCounts['near_expiry'] }}</div>
        <div class="text-[11px] text-amber-700 mt-0.5">Prioritaskan FEFO</div>
    </a>
    <a href="{{ route('monitoring.batches', ['tier' => 'attention']) }}" class="p-4 rounded-2xl border {{ $selectedTier === 'attention' ? 'ring-2 ring-sky-600' : '' }} bg-sky-50 border-sky-200">
        <div class="font-bold text-sky-800">Perhatian (60–90 Hr)</div>
        <div class="text-2xl font-bold text-sky-900 mt-1">{{ $tierCounts['attention'] }}</div>
        <div class="text-[11px] text-sky-700 mt-0.5">Evaluasi distribusi</div>
    </a>
    <a href="{{ route('monitoring.batches') }}" class="p-4 rounded-2xl border {{ $selectedTier === '' ? 'ring-2 ring-emerald-600' : '' }} bg-emerald-50 border-emerald-200">
        <div class="font-bold text-emerald-800">Normal (&gt; 90 Hr / Semua)</div>
        <div class="text-2xl font-bold text-emerald-900 mt-1">{{ $tierCounts['normal'] }}</div>
        <div class="text-[11px] text-emerald-700 mt-0.5">Monitoring rutin</div>
    </a>
</div>

<div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
    <div class="px-5 py-4 border-b border-slate-200">
        <h2 class="text-sm font-bold text-slate-900">Daftar Pelacakan Batch / Lot Diurutkan Berdasarkan FEFO (Kedaluwarsa Terdekat)</h2>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full text-xs text-left">
            <thead class="bg-slate-50 text-slate-600 uppercase text-[11px] border-b border-slate-200">
                <tr>
                    <th class="px-4 py-3">Urutan FEFO &amp; Batch</th>
                    <th class="px-4 py-3">Barang</th>
                    <th class="px-4 py-3">Tgl Kedaluwarsa</th>
                    <th class="px-4 py-3 text-right">Sisa Hari</th>
                    <th class="px-4 py-3 text-right">Saldo Tersisa</th>
                    <th class="px-4 py-3">Lokasi Penyimpanan</th>
                    <th class="px-4 py-3 text-center">Status Batch</th>
                    @if($canWarehouse)<th class="px-4 py-3 text-right">Tindakan</th>@endif
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($rows as $idx => $row)
                    @php
                        /** @var \App\Models\ItemBatch $b */
                        $b = $row['batch'];
                        $tierBadge = match($row['tier']) {
                            'expired' => ['EXPIRED — DIBLOKIR', 'bg-rose-100 text-rose-800'],
                            'imminent' => ['SEGERA EXPIRED', 'bg-orange-100 text-orange-800'],
                            'near_expiry' => ['MENDEKATI EXPIRED', 'bg-amber-100 text-amber-800'],
                            'attention' => ['PERHATIAN', 'bg-sky-100 text-sky-800'],
                            default => ['NORMAL', 'bg-emerald-100 text-emerald-800'],
                        };
                    @endphp
                    <tr class="hover:bg-slate-50">
                        <td class="px-4 py-3">
                            <span class="text-slate-400 mr-1">#{{ $idx + 1 }}</span>
                            <span class="font-mono font-bold text-slate-900">{{ $b->batch_number }}</span>
                        </td>
                        <td class="px-4 py-3">
                            <div class="font-bold text-slate-900">{{ $b->item?->name }}</div>
                            <div class="text-[11px] text-slate-400">{{ $b->supplier?->name ?? '-' }}</div>
                        </td>
                        <td class="px-4 py-3 font-medium">{{ $b->expiry_date?->format('d M Y') ?? '-' }}</td>
                        <td class="px-4 py-3 text-right font-bold {{ ($row['days_left'] ?? 999) < 0 ? 'text-rose-700' : (($row['days_left'] ?? 999) <= 29 ? 'text-orange-700' : 'text-slate-800') }}">
                            {{ $row['days_left'] !== null ? $row['days_left'].' hari' : '-' }}
                        </td>
                        <td class="px-4 py-3 text-right font-bold">{{ $row['remaining_qty'] }} {{ $b->item?->baseUnit?->name }}</td>
                        <td class="px-4 py-3 text-slate-600">{{ implode(' • ', $row['locations']) ?: 'Habis terpakai' }}</td>
                        <td class="px-4 py-3 text-center">
                            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold {{ $tierBadge[1] }}">{{ $tierBadge[0] }}</span>
                        </td>
                        @if($canWarehouse)
                            <td class="px-4 py-3 text-right">
                                @if($row['remaining_qty'] > $row['quarantine_qty'] && ($row['tier'] === 'expired' || $b->status !== 'quarantine'))
                                    <form method="POST" action="{{ route('monitoring.batches.quarantine', $b) }}">
                                        @csrf
                                        <button type="submit" class="px-2.5 py-1 rounded-lg bg-rose-600 text-white text-[11px] font-semibold cursor-pointer">Karantina</button>
                                    </form>
                                @else
                                    <span class="text-slate-400 text-[11px]">Terkarantina</span>
                                @endif
                            </td>
                        @endif
                    </tr>
                @empty
                    <tr><td colspan="8" class="px-4 py-8 text-center text-slate-400">Tidak ada batch sesuai filter.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
