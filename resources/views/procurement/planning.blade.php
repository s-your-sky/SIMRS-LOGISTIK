@extends('layouts.app')

@section('title', 'Perencanaan Kebutuhan Pengadaan')
@section('header', 'Smart Procurement Planning — Rekomendasi Pengadaan Berbasis ROP')
@section('subheader', 'Jumlah Rekomendasi = Target Stok − (Stok Tersedia + Stok Dalam Pesanan PO − Permintaan Belum Terpenuhi) (Bab 5.6.A & Bab 5.10.B)')

@section('content')
@php
    $canProcure = auth()->user()?->roleEnum()->canManageProcurement() ?? false;
    $canViewPrices = auth()->user()?->roleEnum()->canViewPrices() ?? false;
@endphp

<div class="bg-white rounded-2xl border border-slate-200 p-4 flex flex-wrap items-center justify-between gap-3">
    <div class="flex gap-2 text-xs">
        @foreach($warehouses as $wh)
            <a href="{{ route('procurement.planning', ['warehouse_id' => $wh->id]) }}"
               class="px-3.5 py-1.5 rounded-xl font-semibold border {{ $selectedWarehouse?->id === $wh->id ? 'bg-teal-600 border-teal-600 text-white' : 'bg-white border-slate-300 text-slate-700' }}">
                {{ $wh->name }}
            </a>
        @endforeach
    </div>
    <div class="text-xs text-slate-500">Centang barang yang direkomendasikan untuk membuat <strong>Purchase Requisition (PR)</strong> satu klik.</div>
</div>

<form method="POST" action="{{ route('procurement.planning.generate-pr') }}" class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
    @csrf
    <input type="hidden" name="warehouse_id" value="{{ $selectedWarehouse?->id }}">

    <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between">
        <h2 class="text-sm font-bold text-slate-900">Daftar Evaluasi &amp; Rekomendasi Pengadaan — {{ $selectedWarehouse?->name }}</h2>
        @if($canProcure)
            <button type="submit" class="px-4 py-2 rounded-xl bg-teal-600 hover:bg-teal-700 text-white text-xs font-semibold cursor-pointer">
                ⚡ Buat PR dari Item Terpilih
            </button>
        @endif
    </div>

    <div class="overflow-x-auto">
        <table class="w-full text-xs text-left">
            <thead class="bg-slate-50 text-slate-600 uppercase text-[11px] border-b border-slate-200">
                <tr>
                    @if($canProcure)<th class="px-4 py-3 w-8">Pilih</th>@endif
                    <th class="px-4 py-3">Barang &amp; Supplier</th>
                    <th class="px-4 py-3 text-right">Tersedia</th>
                    <th class="px-4 py-3 text-right">On-Order PO</th>
                    <th class="px-4 py-3 text-right">Demand Unit</th>
                    <th class="px-4 py-3 text-right">Inv. Position</th>
                    <th class="px-4 py-3 text-right">ROP / Target</th>
                    <th class="px-4 py-3 text-right">Days Supply</th>
                    <th class="px-4 py-3 text-right">Usulan PR</th>
                    @if($canViewPrices)<th class="px-4 py-3 text-right">Estimasi Nilai</th>@endif
                    <th class="px-4 py-3">Opsi Redistribusi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach($recommendations as $rec)
                    <tr class="hover:bg-slate-50 {{ $rec['recommended_order_qty'] > 0 ? 'bg-amber-50/30' : '' }}">
                        @if($canProcure)
                            <td class="px-4 py-3">
                                <input type="checkbox" name="selected_items[]" value="{{ $rec['item_id'] }}" @checked($rec['recommended_order_qty'] > 0 && $rec['stock_status'] !== 'normal')>
                            </td>
                        @endif
                        <td class="px-4 py-3">
                            <div class="font-bold text-slate-900">{{ $rec['item_name'] }}</div>
                            <div class="text-[11px] text-slate-400">{{ $rec['item_code'] }} • Lead time {{ $rec['lead_time_days'] }} hr • {{ $rec['preferred_supplier'] }}</div>
                        </td>
                        <td class="px-4 py-3 text-right font-semibold">{{ $rec['available_qty'] }} {{ $rec['unit_name'] }}</td>
                        <td class="px-4 py-3 text-right text-indigo-700">{{ $rec['on_order_qty'] }}</td>
                        <td class="px-4 py-3 text-right text-rose-600">{{ $rec['unfulfilled_demand_qty'] }}</td>
                        <td class="px-4 py-3 text-right font-bold">{{ $rec['inventory_position'] }}</td>
                        <td class="px-4 py-3 text-right text-slate-600">{{ $rec['rop'] }} / {{ $rec['target_stock'] }}</td>
                        <td class="px-4 py-3 text-right">{{ $rec['days_of_supply'] !== null ? $rec['days_of_supply'].' hr' : 'N/A' }}</td>
                        <td class="px-4 py-3 text-right font-bold text-teal-700">
                            {{ $rec['recommended_order_qty'] > 0 ? '+'.$rec['recommended_order_qty'].' '.$rec['unit_name'] : '-' }}
                        </td>
                        @if($canViewPrices)
                            <td class="px-4 py-3 text-right font-medium">
                                {{ $rec['recommended_order_qty'] > 0 ? 'Rp '.number_format($rec['recommended_order_qty'] * $rec['standard_cost'], 0, ',', '.') : '-' }}
                            </td>
                        @endif
                        <td class="px-4 py-3">
                            @if($rec['redistribution'])
                                <span class="text-[11px] text-indigo-700 font-semibold">Surplus {{ $rec['redistribution']['surplus_qty'] }} di {{ $rec['redistribution']['warehouse_name'] }}</span>
                            @else
                                <span class="text-slate-400">-</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</form>
@endsection
