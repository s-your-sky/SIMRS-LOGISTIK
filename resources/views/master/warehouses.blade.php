@extends('layouts.app')

@section('title', 'Gudang & Lokasi')
@section('header', 'Master Gudang Penyimpanan & Lokasi Rak/Bin')
@section('subheader', 'Mendukung multi-gudang (Gudang Utama, Gudang Satelit, Zona Karantina) dan pemetaan rak penyimpanan (Bab 5.4)')

@section('content')
@php $canManage = auth()->user()?->roleEnum()->canManageMasters() ?? false; @endphp

@if($canManage)
<div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
    <form method="POST" action="{{ route('master.warehouses.store') }}" class="bg-white rounded-2xl border border-slate-200 p-4 space-y-3 text-xs">
        @csrf
        <div class="font-bold text-sm text-slate-900">+ Tambah Gudang Baru</div>
        <div class="grid grid-cols-2 gap-2">
            <input type="text" name="code" required placeholder="Kode (GDG-SAT2)" class="rounded-lg border border-slate-300 px-3 py-1.5">
            <input type="text" name="name" required placeholder="Nama Gudang" class="rounded-lg border border-slate-300 px-3 py-1.5">
            <select name="warehouse_type" class="rounded-lg border border-slate-300 px-3 py-1.5 bg-white">
                <option value="main">Gudang Utama</option>
                <option value="satellite">Gudang Satelit</option>
                <option value="quarantine">Gudang/Area Karantina</option>
                <option value="kitchen">Gudang Gizi/Dapur</option>
                <option value="linen">Gudang Linen/CSSD</option>
            </select>
            <input type="text" name="pic_name" placeholder="Penanggung Jawab" class="rounded-lg border border-slate-300 px-3 py-1.5">
        </div>
        <div class="flex gap-2">
            <input type="text" name="location" placeholder="Gedung / Lantai" class="flex-1 rounded-lg border border-slate-300 px-3 py-1.5">
            <button type="submit" class="px-4 py-1.5 rounded-lg bg-main hover:bg-main-hover text-slate-900 font-semibold cursor-pointer">Simpan Gudang</button>
        </div>
    </form>

    <form method="POST" action="{{ route('master.warehouse-locations.store') }}" class="bg-white rounded-2xl border border-slate-200 p-4 space-y-3 text-xs">
        @csrf
        <div class="font-bold text-sm text-slate-900">+ Tambah Rak / Bin Penyimpanan</div>
        <div class="grid grid-cols-3 gap-2">
            <select name="warehouse_id" required class="rounded-lg border border-slate-300 px-3 py-1.5 bg-white">
                @foreach($warehouses as $wh)
                    <option value="{{ $wh->id }}">{{ $wh->name }}</option>
                @endforeach
            </select>
            <input type="text" name="location_code" required placeholder="Kode Rak (RAK-A01)" class="rounded-lg border border-slate-300 px-3 py-1.5">
            <input type="text" name="area_name" placeholder="Area (Zona Steril)" class="rounded-lg border border-slate-300 px-3 py-1.5">
        </div>
        <div class="flex items-center justify-between gap-2">
            <label class="inline-flex items-center gap-1.5"><input type="checkbox" name="is_quarantine_zone" value="1"> Zona Karantina / Barang Expired</label>
            <button type="submit" class="px-4 py-1.5 rounded-lg bg-slate-900 text-white font-semibold cursor-pointer">Tambah Rak</button>
        </div>
    </form>
</div>
@endif

<div class="grid grid-cols-1 md:grid-cols-2 gap-5">
    @foreach($warehouses as $wh)
        <div class="bg-white rounded-2xl border border-slate-200 p-5">
            <div class="flex items-center justify-between">
                <div>
                    <span class="font-mono text-xs font-bold text-main-dark">{{ $wh->code }}</span>
                    <h3 class="text-sm font-bold text-slate-900">{{ $wh->name }}</h3>
                    <p class="text-xs text-slate-500">Tipe: {{ strtoupper($wh->warehouse_type) }} • PIC: {{ $wh->pic_name ?: '-' }} • {{ $wh->location }}</p>
                </div>
                <a href="{{ route('warehouse.stocks', ['warehouse_id' => $wh->id]) }}" class="px-3 py-1.5 rounded-lg bg-slate-100 text-xs font-semibold text-slate-700 hover:bg-main-soft hover:text-main-dark">Lihat Stok →</a>
            </div>
            <div class="mt-3 pt-3 border-t border-slate-100 flex flex-wrap gap-1.5">
                @forelse($wh->locations as $loc)
                    <span class="px-2.5 py-1 rounded-lg text-[11px] font-medium border {{ $loc->is_quarantine_zone ? 'bg-rose-50 border-rose-200 text-rose-700' : 'bg-slate-50 border-slate-200 text-slate-700' }}">
                        {{ $loc->location_code }} ({{ $loc->area_name ?: 'Umum' }})
                    </span>
                @empty
                    <span class="text-xs text-slate-400">Belum ada sub-lokasi rak terdaftar.</span>
                @endforelse
            </div>
        </div>
    @endforeach
</div>
@endsection
