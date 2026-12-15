@extends('layouts.app')

@section('title', 'Kategori & Satuan')
@section('header', 'Master Kategori Barang & Satuan Ukur (UoM)')
@section('subheader', 'Klasifikasi ATK, BMHP, Linen, Sanitasi, Gizi/Dapur, serta satuan dasar dan pembelian')

@section('content')
@php $canManage = auth()->user()?->roleEnum()->canManageMasters() ?? false; @endphp

<div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
    <!-- Kategori Barang -->
    <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-200">
            <h2 class="text-sm font-bold text-slate-900">Kategori Persediaan Logistik</h2>
        </div>
        @if($canManage)
        <form method="POST" action="{{ route('master.categories.store') }}" class="p-4 bg-slate-50 border-b border-slate-200 grid grid-cols-3 gap-2 text-xs">
            @csrf
            <input type="text" name="code" required placeholder="Kode (BMHP)" class="rounded-lg border border-slate-300 px-2.5 py-1.5 bg-white">
            <input type="text" name="name" required placeholder="Nama Kategori" class="rounded-lg border border-slate-300 px-2.5 py-1.5 bg-white">
            <button type="submit" class="rounded-lg bg-main hover:bg-main-hover text-slate-900 font-semibold px-3 py-1.5 cursor-pointer">+ Tambah</button>
        </form>
        @endif
        <table class="w-full text-xs text-left">
            <thead class="bg-slate-50 text-slate-600 uppercase text-[11px] border-b border-slate-200">
                <tr>
                    <th class="px-4 py-2.5">Kode</th>
                    <th class="px-4 py-2.5">Nama Kategori</th>
                    <th class="px-4 py-2.5 text-right">Jumlah Item</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach($categories as $cat)
                    <tr>
                        <td class="px-4 py-2.5 font-mono font-bold">{{ $cat->code }}</td>
                        <td class="px-4 py-2.5">
                            <div class="font-semibold text-slate-900">{{ $cat->name }}</div>
                            <div class="text-[11px] text-slate-400">{{ $cat->description }}</div>
                        </td>
                        <td class="px-4 py-2.5 text-right font-semibold">{{ $cat->items_count }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <!-- Satuan Ukur -->
    <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-200">
            <h2 class="text-sm font-bold text-slate-900">Satuan Ukur (Units of Measure)</h2>
        </div>
        @if($canManage)
        <form method="POST" action="{{ route('master.units.store') }}" class="p-4 bg-slate-50 border-b border-slate-200 grid grid-cols-3 gap-2 text-xs">
            @csrf
            <input type="text" name="code" required placeholder="Kode (BOX)" class="rounded-lg border border-slate-300 px-2.5 py-1.5 bg-white">
            <input type="text" name="name" required placeholder="Nama Satuan" class="rounded-lg border border-slate-300 px-2.5 py-1.5 bg-white">
            <button type="submit" class="rounded-lg bg-main hover:bg-main-hover text-slate-900 font-semibold px-3 py-1.5 cursor-pointer">+ Tambah</button>
        </form>
        @endif
        <table class="w-full text-xs text-left">
            <thead class="bg-slate-50 text-slate-600 uppercase text-[11px] border-b border-slate-200">
                <tr>
                    <th class="px-4 py-2.5">Kode</th>
                    <th class="px-4 py-2.5">Satuan</th>
                    <th class="px-4 py-2.5">Keterangan</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach($units as $u)
                    <tr>
                        <td class="px-4 py-2.5 font-mono font-bold">{{ $u->code }}</td>
                        <td class="px-4 py-2.5 font-semibold text-slate-900">{{ $u->name }}</td>
                        <td class="px-4 py-2.5 text-slate-500">{{ $u->description ?: '-' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endsection
