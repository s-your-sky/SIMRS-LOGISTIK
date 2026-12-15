@extends('layouts.app')

@section('title', 'Unit / Instalasi RS')
@section('header', 'Master Unit Pelayanan & Instalasi Rumah Sakit')
@section('subheader', 'Daftar unit pemohon dan pemilik stok unit beserta kebijakan pencatatan konsumsi dan replenishment')

@section('content')
@php $canManage = auth()->user()?->roleEnum()->canManageMasters() ?? false; @endphp

@if($canManage)
<form method="POST" action="{{ route('master.hospital-units.store') }}" class="bg-white rounded-2xl border border-slate-200 p-4 grid grid-cols-1 md:grid-cols-5 gap-3 text-xs items-end">
    @csrf
    <div>
        <label class="font-semibold block mb-1">Kode Unit *</label>
        <input type="text" name="unit_code" required placeholder="UNT-ICU" class="w-full rounded-lg border border-slate-300 px-3 py-1.5">
    </div>
    <div>
        <label class="font-semibold block mb-1">Nama Unit / Instalasi *</label>
        <input type="text" name="unit_name" required placeholder="Instalasi Care Unit (ICU)" class="w-full rounded-lg border border-slate-300 px-3 py-1.5">
    </div>
    <div>
        <label class="font-semibold block mb-1">Tipe Unit</label>
        <select name="unit_type" class="w-full rounded-lg border border-slate-300 px-3 py-1.5 bg-white">
            <option value="igd">IGD / Darurat</option>
            <option value="rawat_inap">Rawat Inap</option>
            <option value="icu">ICU / Kamar Operasi</option>
            <option value="rawat_jalan">Poliklinik / Rawat Jalan</option>
            <option value="penunjang">Penunjang / Laboratorium / Dapur</option>
            <option value="administrasi">Administrasi</option>
        </select>
    </div>
    <div>
        <label class="font-semibold block mb-1">Kepala Unit / PIC</label>
        <input type="text" name="pic_name" placeholder="Ns. Rina, S.Kep" class="w-full rounded-lg border border-slate-300 px-3 py-1.5">
    </div>
    <button type="submit" class="px-4 py-1.5 rounded-lg bg-main hover:bg-main-hover text-slate-900 font-semibold cursor-pointer">+ Tambah Unit</button>
</form>
@endif

<div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
    <table class="w-full text-xs text-left">
        <thead class="bg-slate-50 text-slate-600 uppercase text-[11px] border-b border-slate-200">
            <tr>
                <th class="px-4 py-3">Kode Unit</th>
                <th class="px-4 py-3">Nama Unit / Instalasi</th>
                <th class="px-4 py-3">Tipe</th>
                <th class="px-4 py-3">Kepala Unit / PIC</th>
                <th class="px-4 py-3 text-center">Pencatatan Konsumsi</th>
                <th class="px-4 py-3 text-center">Auto Replenishment</th>
                <th class="px-4 py-3 text-right">Aksi</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
            @foreach($units as $u)
                <tr class="hover:bg-slate-50">
                    <td class="px-4 py-3 font-mono font-bold">{{ $u->unit_code }}</td>
                    <td class="px-4 py-3 font-bold text-slate-900">{{ $u->unit_name }}</td>
                    <td class="px-4 py-3 uppercase text-slate-600">{{ $u->unit_type }}</td>
                    <td class="px-4 py-3">{{ $u->pic_name ?: '-' }}</td>
                    <td class="px-4 py-3 text-center">
                        <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $u->track_consumption ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-600' }}">
                            {{ $u->track_consumption ? 'Aktif' : 'Nonaktif' }}
                        </span>
                    </td>
                    <td class="px-4 py-3 text-center">
                        <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $u->auto_replenish_enabled ? 'bg-main-soft text-main-dark' : 'bg-slate-100 text-slate-600' }}">
                            {{ $u->auto_replenish_enabled ? 'Aktif' : 'Manual' }}
                        </span>
                    </td>
                    <td class="px-4 py-3 text-right">
                        <a href="{{ route('unit-stocks.index', ['unit_id' => $u->id]) }}" class="text-main-dark font-semibold hover:underline">Stok Unit →</a>
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
@endsection
