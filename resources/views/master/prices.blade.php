@extends('layouts.app')

@section('title', 'Master Harga Beli')
@section('header', 'Master Harga Pembelian')
@section('subheader', 'Kontrol Harga Supplier & Deteksi Anomali')

@section('content')
@php
    $canEditPrice = in_array(auth()->user()?->role?->value ?? auth()->user()?->role, ['admin', 'kepala_logistik', 'petugas_pengadaan'], true);
@endphp

<div class="bg-white rounded-3xl border border-slate-200/70 p-4 flex flex-wrap items-center justify-between gap-3">
    <form method="GET" action="{{ route('master.prices') }}" class="flex flex-wrap items-center gap-2 text-xs">
        <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari kode / barang..."
               class="rounded-full border border-slate-200 bg-[#f4f6f9] px-4 py-1.5 focus:outline-none">
        <select name="category_id" class="rounded-full border border-slate-200 bg-[#f4f6f9] px-3.5 py-1.5">
            <option value="">Semua Kategori</option>
            @foreach($categories as $cat)
                <option value="{{ $cat->id }}" @selected(request('category_id') == $cat->id)>{{ $cat->name }}</option>
            @endforeach
        </select>
        <button type="submit" class="px-4 py-1.5 rounded-full bg-slate-900 text-white font-semibold cursor-pointer">Filter</button>
    </form>

    <div class="flex items-center gap-2 text-xs">
        <span class="px-3 py-1.5 rounded-full bg-amber-50 text-amber-700 font-semibold">Kenaikan ≥ 15% memicu Alert Anomali</span>
    </div>
</div>

<div class="bg-white rounded-3xl border border-slate-200/70 overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full text-xs text-left">
            <thead class="bg-[#f4f6f9] text-slate-500 uppercase text-[10px]">
                <tr>
                    <th class="px-5 py-3">Barang</th>
                    <th class="px-4 py-3">Kategori</th>
                    <th class="px-4 py-3">Supplier Utama</th>
                    <th class="px-4 py-3 text-right">Harga Beli Saat Ini</th>
                    @if($canEditPrice)
                        <th class="px-5 py-3">Update Harga &amp; Supplier</th>
                    @endif
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($items as $item)
                    <tr class="hover:bg-slate-50/70">
                        <td class="px-5 py-3">
                            <div class="font-bold text-slate-900">{{ $item->name }}</div>
                            <div class="text-[10px] text-slate-400">{{ $item->item_code }} • {{ $item->baseUnit?->name ?? 'Unit' }}</div>
                        </td>
                        <td class="px-4 py-3 text-slate-600">{{ $item->category?->name ?? '-' }}</td>
                        <td class="px-4 py-3 text-slate-600">{{ $item->preferredSupplier?->name ?? '-' }}</td>
                        <td class="px-4 py-3 text-right font-bold text-slate-900">
                            Rp {{ number_format($item->standard_cost, 0, ',', '.') }}
                        </td>
                        @if($canEditPrice)
                            <td class="px-5 py-3">
                                <form method="POST" action="{{ route('master.prices.update', $item) }}" class="flex flex-wrap items-center gap-1.5">
                                    @csrf
                                    <input type="number" name="standard_cost" step="1" min="0" value="{{ (int) $item->standard_cost }}" required
                                           class="w-28 rounded-full border border-slate-200 bg-[#f4f6f9] px-3 py-1 text-xs font-semibold">
                                    <select name="supplier_id" class="w-40 rounded-full border border-slate-200 bg-[#f4f6f9] px-2.5 py-1 text-xs">
                                        @foreach($suppliers as $sup)
                                            <option value="{{ $sup->id }}" @selected($item->preferred_supplier_id === $sup->id)>{{ $sup->name }}</option>
                                        @endforeach
                                    </select>
                                    <input type="text" name="reason" placeholder="Catatan..." class="w-28 rounded-full border border-slate-200 bg-[#f4f6f9] px-3 py-1 text-xs">
                                    <button type="submit" class="px-3.5 py-1 rounded-full bg-[#ff6b3d] text-white font-semibold hover:bg-[#e85a2c] cursor-pointer">
                                        Simpan
                                    </button>
                                </form>
                            </td>
                        @endif
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="px-5 py-8 text-center text-slate-400">Tidak ada data barang.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
