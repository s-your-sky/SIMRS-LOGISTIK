@extends('layouts.app')

@section('title', 'Master Supplier')
@section('header', 'Master Pemasok (Supplier) Rumah Sakit')
@section('subheader', 'Identitas perusahaan, izin edar, lead time pengiriman standar, dan catatan kinerja pemasok (Bab 5.3)')

@section('content')
@php $canManage = auth()->user()?->roleEnum()->canManageProcurement() ?? false; @endphp

@if($canManage)
<details class="bg-white rounded-2xl border border-slate-200 p-5">
    <summary class="text-sm font-bold text-main-dark cursor-pointer">+ Tambah Supplier Baru</summary>
    <form method="POST" action="{{ route('master.suppliers.store') }}" class="mt-4 grid grid-cols-1 md:grid-cols-4 gap-3 text-xs">
        @csrf
        <div>
            <label class="font-semibold block mb-1">Kode Supplier *</label>
            <input type="text" name="code" required placeholder="SUP-005" class="w-full rounded-lg border border-slate-300 px-3 py-1.5">
        </div>
        <div class="md:col-span-2">
            <label class="font-semibold block mb-1">Nama Perusahaan *</label>
            <input type="text" name="name" required placeholder="PT Medika Alkesindo Utama" class="w-full rounded-lg border border-slate-300 px-3 py-1.5">
        </div>
        <div>
            <label class="font-semibold block mb-1">Lead Time Standar (Hari) *</label>
            <input type="number" name="lead_time_days" value="4" min="1" required class="w-full rounded-lg border border-slate-300 px-3 py-1.5">
        </div>
        <div>
            <label class="font-semibold block mb-1">Kontak Person</label>
            <input type="text" name="contact_person" class="w-full rounded-lg border border-slate-300 px-3 py-1.5">
        </div>
        <div>
            <label class="font-semibold block mb-1">Telepon</label>
            <input type="text" name="phone" class="w-full rounded-lg border border-slate-300 px-3 py-1.5">
        </div>
        <div>
            <label class="font-semibold block mb-1">Email</label>
            <input type="email" name="email" class="w-full rounded-lg border border-slate-300 px-3 py-1.5">
        </div>
        <div>
            <label class="font-semibold block mb-1">No. Izin / PAK / NPWP</label>
            <input type="text" name="license_number" class="w-full rounded-lg border border-slate-300 px-3 py-1.5">
        </div>
        <div class="md:col-span-2">
            <label class="font-semibold block mb-1">Alamat</label>
            <input type="text" name="address" class="w-full rounded-lg border border-slate-300 px-3 py-1.5">
        </div>
        <div class="md:col-span-2">
            <label class="font-semibold block mb-1">Kategori Barang Disediakan</label>
            <input type="text" name="supplied_categories" placeholder="BMHP, Linen Medis" class="w-full rounded-lg border border-slate-300 px-3 py-1.5">
        </div>
        <div class="md:col-span-4 flex justify-end">
            <button type="submit" class="px-4 py-2 rounded-xl bg-main hover:bg-main-hover text-slate-900 font-semibold cursor-pointer">Simpan Supplier</button>
        </div>
    </form>
</details>
@endif

<div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
    <table class="w-full text-xs text-left">
        <thead class="bg-slate-50 text-slate-600 uppercase text-[11px] border-b border-slate-200">
            <tr>
                <th class="px-4 py-3">Kode</th>
                <th class="px-4 py-3">Nama Perusahaan &amp; Perizinan</th>
                <th class="px-4 py-3">Kontak</th>
                <th class="px-4 py-3">Kategori Pasokan</th>
                <th class="px-4 py-3 text-center">Lead Time</th>
                <th class="px-4 py-3 text-right">Total PO</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
            @foreach($suppliers as $sp)
                <tr class="hover:bg-slate-50">
                    <td class="px-4 py-3 font-mono font-bold">{{ $sp->code }}</td>
                    <td class="px-4 py-3">
                        <div class="font-bold text-slate-900">{{ $sp->name }}</div>
                        <div class="text-[11px] text-slate-400">{{ $sp->license_number ?: 'Izin terdaftar' }} • {{ $sp->address }}</div>
                    </td>
                    <td class="px-4 py-3">
                        <div>{{ $sp->contact_person ?: '-' }}</div>
                        <div class="text-[11px] text-slate-400">{{ $sp->phone }}</div>
                    </td>
                    <td class="px-4 py-3">{{ $sp->supplied_categories ?: 'Umum' }}</td>
                    <td class="px-4 py-3 text-center font-semibold text-main-dark">{{ $sp->lead_time_days }} hari</td>
                    <td class="px-4 py-3 text-right font-semibold">{{ $sp->purchase_orders_count }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
@endsection
