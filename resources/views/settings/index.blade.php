@extends('layouts.app')

@section('title', 'Pengaturan & Hak Akses RBAC')
@section('header', 'Pengaturan Sistem, Workflow SLA, Notifikasi & Hak Akses (RBAC)')
@section('subheader', 'Konfigurasi parameter pengingat kedaluwarsa, SLA persetujuan, dan pengelolaan 8 peran pengguna rumah sakit (Bab 3 & Bab 4)')

@section('content')
@php
    /** @var \App\Models\User|null $currentUser */
    $currentUser = auth()->user();
    $canManage = $currentUser?->roleEnum()->canManageMasters() ?? false;
    $isAdmin = $currentUser?->roleEnum() === \App\Enums\UserRole::Admin;
@endphp

<!-- Parameter Konfigurasi Sistem -->
<div class="bg-white rounded-2xl border border-slate-200 p-5">
    <h2 class="text-sm font-bold text-slate-900 mb-3">Parameter Workflow, Ambang Pengingat &amp; Kebijakan Persediaan</h2>
    <form method="POST" action="{{ route('settings.update') }}" class="grid grid-cols-1 md:grid-cols-3 gap-4 text-xs">
        @csrf
        @foreach($settings as $st)
            <div class="rounded-xl bg-slate-50 border border-slate-200 p-3.5">
                <label class="font-bold text-slate-800 block mb-1">{{ $st->setting_label }}</label>
                <input type="text" name="settings[{{ $st->setting_key }}]" value="{{ $st->setting_value }}" @disabled(!$canManage)
                       class="w-full rounded-lg border border-slate-300 px-3 py-1.5 bg-white">
                <p class="text-[11px] text-slate-500 mt-1">{{ $st->description }}</p>
            </div>
        @endforeach
        @if($canManage)
            <div class="md:col-span-3 flex justify-end">
                <button type="submit" class="px-4 py-2 rounded-xl bg-main hover:bg-main-hover text-slate-900 font-semibold cursor-pointer">Simpan Konfigurasi Sistem</button>
            </div>
        @endif
    </form>
</div>

<!-- Pengelolaan Akun & 8 Peran Pengguna (Bab 3) -->
<div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
    <div class="px-5 py-4 border-b border-slate-200">
        <h2 class="text-sm font-bold text-slate-900">Daftar Pengguna &amp; Penugasan Peran / Lokasi (Role-Based Access Control)</h2>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full text-xs text-left">
            <thead class="bg-slate-50 text-slate-600 uppercase text-[11px] border-b border-slate-200">
                <tr>
                    <th class="px-4 py-3">Nama &amp; Email</th>
                    <th class="px-4 py-3">Peran Saat Ini</th>
                    <th class="px-4 py-3">Gudang / Unit Tanggung Jawab</th>
                    <th class="px-4 py-3">Akses Harga</th>
                    @if($isAdmin)<th class="px-4 py-3">Ubah Role &amp; Penugasan</th>@endif
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach($users as $u)
                    <tr>
                        <td class="px-4 py-3">
                            <div class="font-bold text-slate-900">{{ $u->name }}</div>
                            <div class="text-[11px] text-slate-400 font-mono">{{ $u->email }}</div>
                        </td>
                        <td class="px-4 py-3 font-semibold text-main-dark">{{ $u->roleEnum()->label() }}</td>
                        <td class="px-4 py-3">
                            @if($u->hospitalUnit) Unit: <strong>{{ $u->hospitalUnit->unit_name }}</strong>
                            @elseif($u->warehouse) Gudang: <strong>{{ $u->warehouse->name }}</strong>
                            @else Lintas Lokasi RS @endif
                        </td>
                        <td class="px-4 py-3">
                            <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $u->roleEnum()->canViewPrices() ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-500' }}">
                                {{ $u->roleEnum()->canViewPrices() ? 'Diizinkan' : 'Dibatasi' }}
                            </span>
                        </td>
                        @if($isAdmin)
                            <td class="px-4 py-3">
                                <form method="POST" action="{{ route('settings.users.role', $u) }}" class="flex flex-wrap items-center gap-1.5">
                                    @csrf
                                    <select name="role" class="rounded border border-slate-300 px-2 py-1 bg-white">
                                        @foreach($roles as $r)
                                            <option value="{{ $r->value }}" @selected($u->roleEnum() === $r)>{{ $r->label() }}</option>
                                        @endforeach
                                    </select>
                                    <button type="submit" class="px-2.5 py-1 rounded bg-slate-900 text-white font-semibold cursor-pointer">Update</button>
                                </form>
                            </td>
                        @endif
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endsection
