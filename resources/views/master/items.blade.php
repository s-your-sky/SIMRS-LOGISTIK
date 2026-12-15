@extends('layouts.app')

@section('title', 'Master Barang')
@section('header', 'Master Data Barang Persediaan RS')
@section('subheader', 'Identitas barang, konversi satuan, aturan pelacakan Batch/Expiry/Serial, dan penyimpanan khusus (Bab 5.2)')

@section('content')
@php
    $canManage = auth()->user()?->roleEnum()->canManageMasters() ?? false;
    $canViewPrices = auth()->user()?->roleEnum()->canViewPrices() ?? false;
@endphp

@if($canManage)
<details class="bg-white rounded-2xl border border-slate-200 p-5">
    <summary class="text-sm font-bold text-main-dark cursor-pointer">+ Tambah Master Barang Baru</summary>
    <form method="POST" action="{{ route('master.items.store') }}" class="mt-4 grid grid-cols-1 md:grid-cols-4 gap-3 text-xs">
        @csrf
        <div>
            <label class="font-semibold block mb-1">Kode Barang *</label>
            <input type="text" name="item_code" required placeholder="BMHP-009" class="w-full rounded-lg border border-slate-300 px-3 py-1.5">
        </div>
        <div class="md:col-span-2">
            <label class="font-semibold block mb-1">Nama Barang *</label>
            <input type="text" name="name" required placeholder="Sarung Tangan Steril Ukuran M" class="w-full rounded-lg border border-slate-300 px-3 py-1.5">
        </div>
        <div>
            <label class="font-semibold block mb-1">Kategori *</label>
            <select name="category_id" required class="w-full rounded-lg border border-slate-300 px-3 py-1.5 bg-white">
                @foreach($categories as $cat)
                    <option value="{{ $cat->id }}">{{ $cat->name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="font-semibold block mb-1">Satuan Dasar *</label>
            <select name="base_unit_id" required class="w-full rounded-lg border border-slate-300 px-3 py-1.5 bg-white">
                @foreach($units as $u)
                    <option value="{{ $u->id }}">{{ $u->name }} ({{ $u->code }})</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="font-semibold block mb-1">Satuan Pembelian</label>
            <select name="purchase_unit_id" class="w-full rounded-lg border border-slate-300 px-3 py-1.5 bg-white">
                <option value="">Sama dengan satuan dasar</option>
                @foreach($units as $u)
                    <option value="{{ $u->id }}">{{ $u->name }} ({{ $u->code }})</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="font-semibold block mb-1">Faktor Konversi (1 Beli = X Dasar)</label>
            <input type="number" step="0.01" name="conversion_factor" value="1" class="w-full rounded-lg border border-slate-300 px-3 py-1.5">
        </div>
        <div>
            <label class="font-semibold block mb-1">Harga Standar (Rp)</label>
            <input type="number" step="1" name="standard_cost" value="0" class="w-full rounded-lg border border-slate-300 px-3 py-1.5">
        </div>
        <div>
            <label class="font-semibold block mb-1">Gudang Default</label>
            <select name="default_warehouse_id" class="w-full rounded-lg border border-slate-300 px-3 py-1.5 bg-white">
                <option value="">-- Pilih --</option>
                @foreach($warehouses as $wh)
                    <option value="{{ $wh->id }}">{{ $wh->name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="font-semibold block mb-1">Preferred Supplier</label>
            <select name="preferred_supplier_id" class="w-full rounded-lg border border-slate-300 px-3 py-1.5 bg-white">
                <option value="">-- Pilih --</option>
                @foreach($suppliers as $sp)
                    <option value="{{ $sp->id }}">{{ $sp->name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="font-semibold block mb-1">Penyimpanan Khusus</label>
            <input type="text" name="storage_requirement" placeholder="Suhu ruang 18-25°C, kering" class="w-full rounded-lg border border-slate-300 px-3 py-1.5">
        </div>
        <div>
            <label class="font-semibold block mb-1">Barcode / QR</label>
            <input type="text" name="barcode" placeholder="8990012345" class="w-full rounded-lg border border-slate-300 px-3 py-1.5">
        </div>
        <div class="md:col-span-2">
            <label class="font-semibold block mb-1">Spesifikasi</label>
            <input type="text" name="specification" placeholder="Bahan latex powder-free, 1 box isi 100 pcs" class="w-full rounded-lg border border-slate-300 px-3 py-1.5">
        </div>
        <div class="md:col-span-2 flex flex-wrap items-center gap-4 pt-5">
            <label class="inline-flex items-center gap-1.5"><input type="checkbox" name="has_batch" value="1" checked> Wajib Batch/Lot</label>
            <label class="inline-flex items-center gap-1.5"><input type="checkbox" name="has_expiry" value="1" checked> Wajib Expiry Date</label>
            <label class="inline-flex items-center gap-1.5"><input type="checkbox" name="has_serial" value="1"> Serial Number</label>
            <label class="inline-flex items-center gap-1.5"><input type="checkbox" name="is_critical" value="1"> Barang Kritis</label>
            <input type="hidden" name="status" value="active">
        </div>
        <div class="md:col-span-4 flex justify-end">
            <button type="submit" class="px-4 py-2 rounded-xl bg-main text-slate-900 font-semibold hover:bg-main-hover cursor-pointer">Simpan Master Barang</button>
        </div>
    </form>
</details>
@endif

<div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
    <div class="px-5 py-4 border-b border-slate-200 flex flex-wrap items-center justify-between gap-3">
        <h2 class="text-sm font-bold text-slate-900">Daftar Master Barang ({{ $items->count() }})</h2>
        <form method="GET" action="{{ route('master.items') }}" class="flex items-center gap-2 text-xs">
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari kode / nama / barcode..." class="rounded-lg border border-slate-300 px-3 py-1.5">
            <select name="category_id" class="rounded-lg border border-slate-300 px-3 py-1.5 bg-white">
                <option value="">Semua Kategori</option>
                @foreach($categories as $cat)
                    <option value="{{ $cat->id }}" @selected(request('category_id') == $cat->id)>{{ $cat->name }}</option>
                @endforeach
            </select>
            <button type="submit" class="px-3 py-1.5 rounded-lg bg-slate-900 text-white font-semibold cursor-pointer">Cari</button>
        </form>
    </div>

    <div class="overflow-x-auto">
        <table class="w-full text-xs text-left">
            <thead class="bg-slate-50 text-slate-600 uppercase text-[11px] border-b border-slate-200">
                <tr>
                    <th class="px-4 py-3">Kode</th>
                    <th class="px-4 py-3">Nama &amp; Spesifikasi</th>
                    <th class="px-4 py-3">Kategori</th>
                    <th class="px-4 py-3">Satuan &amp; Konversi</th>
                    <th class="px-4 py-3">Pelacakan</th>
                    @if($canViewPrices)<th class="px-4 py-3 text-right">Harga Standar</th>@endif
                    <th class="px-4 py-3 text-center">Status</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach($items as $item)
                    <tr class="hover:bg-slate-50">
                        <td class="px-4 py-3 font-mono font-bold text-slate-800">{{ $item->item_code }}</td>
                        <td class="px-4 py-3">
                            <div class="font-bold text-slate-900 flex items-center gap-1.5">
                                {{ $item->name }}
                                @if($item->is_critical)<span class="px-1.5 py-0.5 text-[10px] rounded bg-rose-100 text-rose-700 font-bold">KRITIS</span>@endif
                            </div>
                            <div class="text-[11px] text-slate-500">{{ $item->specification ?: '-' }} @if($item->storage_requirement) • {{ $item->storage_requirement }} @endif</div>
                        </td>
                        <td class="px-4 py-3">{{ $item->category?->name }}</td>
                        <td class="px-4 py-3">
                            <div>{{ $item->baseUnit?->name }}</div>
                            @if($item->purchaseUnit && $item->conversion_factor > 1)
                                <div class="text-[11px] text-slate-400">1 {{ $item->purchaseUnit->name }} = {{ (float) $item->conversion_factor }} {{ $item->baseUnit?->name }}</div>
                            @endif
                        </td>
                        <td class="px-4 py-3 space-x-1">
                            @if($item->has_batch)<span class="px-2 py-0.5 rounded bg-indigo-50 text-indigo-700 font-medium">Batch</span>@endif
                            @if($item->has_expiry)<span class="px-2 py-0.5 rounded bg-amber-50 text-amber-700 font-medium">Expiry</span>@endif
                            @if(!$item->has_batch && !$item->has_expiry)<span class="text-slate-400">Non-Batch</span>@endif
                        </td>
                        @if($canViewPrices)
                            <td class="px-4 py-3 text-right font-medium">Rp {{ number_format($item->standard_cost, 0, ',', '.') }}</td>
                        @endif
                        <td class="px-4 py-3 text-center">
                            @if($canManage)
                                <form method="POST" action="{{ route('master.items.toggle', $item) }}">
                                    @csrf
                                    <button type="submit" class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold cursor-pointer {{ $item->status === 'active' ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-600' }}">
                                        {{ $item->status === 'active' ? 'Aktif' : 'Nonaktif' }}
                                    </button>
                                </form>
                            @else
                                <span class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold {{ $item->status === 'active' ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-600' }}">
                                    {{ $item->status === 'active' ? 'Aktif' : 'Nonaktif' }}
                                </span>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endsection
