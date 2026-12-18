@extends('layouts.app')

@section('title', 'Pengaturan & Pengguna')
@section('header', 'Pengaturan, Pengguna & Hak Akses')
@section('subheader', 'Kelola akun pengguna, profil, role RBAC & parameter sistem')

@section('content')
@php
    /** @var \App\Models\User|null $currentUser */
    $currentUser = auth()->user();
    $canManage = $currentUser?->roleEnum()->canManageMasters() ?? false;
    $isAdmin = $currentUser?->roleEnum() === \App\Enums\UserRole::Admin;
@endphp

<!-- Profil Akun Saya -->
<div class="bg-white rounded-3xl border border-slate-200/80 p-5">
    <h2 class="text-sm font-bold text-slate-900 mb-3">Profil Akun Saya</h2>
    <form method="POST" action="{{ route('profile.update') }}" class="grid grid-cols-1 md:grid-cols-4 gap-3 text-xs items-end">
        @csrf
        <div>
            <label class="font-semibold block mb-1">Nama Lengkap *</label>
            <input type="text" name="name" value="{{ $currentUser?->name }}" required class="w-full rounded-full border border-slate-200 bg-[#f4f6f9] px-3.5 py-2">
        </div>
        <div>
            <label class="font-semibold block mb-1">Email *</label>
            <input type="email" name="email" value="{{ $currentUser?->email }}" required class="w-full rounded-full border border-slate-200 bg-[#f4f6f9] px-3.5 py-2">
        </div>
        <div>
            <label class="font-semibold block mb-1">Password Baru (Opsional)</label>
            <input type="password" name="password" placeholder="Kosongkan jika tetap" class="w-full rounded-full border border-slate-200 bg-[#f4f6f9] px-3.5 py-2">
        </div>
        <div>
            <button type="submit" class="w-full px-4 py-2 rounded-full bg-slate-900 text-white font-semibold hover:bg-slate-800 cursor-pointer">
                Simpan Profil Saya
            </button>
        </div>
    </form>
</div>

<!-- Tambah Pengguna Baru (Khusus Admin) -->
@if($isAdmin)
<div class="bg-white rounded-3xl border border-slate-200/80 p-5">
    <h2 class="text-sm font-bold text-slate-900 mb-3">+ Tambah Pengguna Baru</h2>
    <form method="POST" action="{{ route('settings.users.store') }}" class="grid grid-cols-1 md:grid-cols-6 gap-3 text-xs items-end">
        @csrf
        <div>
            <label class="font-semibold block mb-1">Nama Lengkap *</label>
            <input type="text" name="name" required placeholder="Nama petugas" class="w-full rounded-full border border-slate-200 bg-[#f4f6f9] px-3.5 py-2">
        </div>
        <div>
            <label class="font-semibold block mb-1">Email *</label>
            <input type="email" name="email" required placeholder="user@simrs.local" class="w-full rounded-full border border-slate-200 bg-[#f4f6f9] px-3.5 py-2">
        </div>
        <div>
            <label class="font-semibold block mb-1">Kata Sandi *</label>
            <input type="password" name="password" required minlength="6" placeholder="Min. 6 karakter" class="w-full rounded-full border border-slate-200 bg-[#f4f6f9] px-3.5 py-2">
        </div>
        <div>
            <label class="font-semibold block mb-1">Peran (Role) *</label>
            <select name="role" required class="w-full rounded-full border border-slate-200 bg-[#f4f6f9] px-3 py-2">
                @foreach($roles as $r)
                    <option value="{{ $r->value }}">{{ $r->label() }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="font-semibold block mb-1">Unit RS (Jika Unit)</label>
            <select name="hospital_unit_id" class="w-full rounded-full border border-slate-200 bg-[#f4f6f9] px-3 py-2">
                <option value="">- Tidak Terikat Unit -</option>
                @foreach($units as $unit)
                    <option value="{{ $unit->id }}">{{ $unit->unit_name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="font-semibold block mb-1">Gudang (Jika Gudang)</label>
            <select name="warehouse_id" class="w-full rounded-full border border-slate-200 bg-[#f4f6f9] px-3 py-2">
                <option value="">- Tidak Terikat Gudang -</option>
                @foreach($warehouses as $wh)
                    <option value="{{ $wh->id }}">{{ $wh->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="md:col-span-4 flex items-center gap-2 pt-1">
            <input type="checkbox" id="new_can_all" name="can_access_all_locations" value="1" class="rounded">
            <label for="new_can_all" class="text-slate-600 font-medium">Izinkan akses lintas seluruh unit &amp; gudang</label>
        </div>
        <div class="md:col-span-2 flex justify-end">
            <button type="submit" class="px-5 py-2 rounded-full bg-[#ff6b3d] hover:bg-[#e85a2c] text-white font-bold cursor-pointer">
                + Tambah Akun
            </button>
        </div>
    </form>
</div>
@endif

<!-- Daftar Pengguna & Edit Profil / Role -->
<div class="bg-white rounded-3xl border border-slate-200/80 overflow-hidden">
    <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between">
        <h2 class="text-sm font-bold text-slate-900">Daftar Pengguna &amp; Penugasan Peran ({{ $users->count() }} Akun)</h2>
        @if(! $isAdmin)
            <span class="px-3 py-1 rounded-full bg-amber-50 text-amber-700 text-[11px] font-semibold">Login sebagai Admin SIMRS untuk menambah/mengedit akun</span>
        @endif
    </div>
    <div class="overflow-x-auto">
        <table class="w-full text-xs text-left">
            <thead class="bg-[#f4f6f9] text-slate-500 uppercase text-[10px]">
                <tr>
                    <th class="px-4 py-3">Pengguna</th>
                    <th class="px-4 py-3">Peran &amp; Lokasi</th>
                    <th class="px-4 py-3">Status</th>
                    @if($isAdmin)<th class="px-4 py-3">Edit Profil, Role &amp; Penugasan</th>@endif
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach($users as $u)
                    <tr class="hover:bg-slate-50/70">
                        <td class="px-4 py-3">
                            <div class="font-bold text-slate-900">{{ $u->name }}</div>
                            <div class="text-[11px] text-slate-400 font-mono">{{ $u->email }}</div>
                        </td>
                        <td class="px-4 py-3">
                            <div class="font-semibold text-slate-800">{{ $u->roleEnum()->label() }}</div>
                            <div class="text-[11px] text-slate-500">
                                @if($u->hospitalUnit) {{ $u->hospitalUnit->unit_name }}
                                @elseif($u->warehouse) {{ $u->warehouse->name }}
                                @else Lintas Lokasi RS @endif
                            </div>
                        </td>
                        <td class="px-4 py-3">
                            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold {{ $u->is_active ? 'bg-emerald-100 text-emerald-700' : 'bg-rose-100 text-rose-700' }}">
                                {{ $u->is_active ? 'Aktif' : 'Nonaktif' }}
                            </span>
                        </td>
                        @if($isAdmin)
                            <td class="px-4 py-3">
                                <form method="POST" action="{{ route('settings.users.update', $u) }}" class="flex flex-wrap items-center gap-1.5">
                                    @csrf
                                    <input type="text" name="name" value="{{ $u->name }}" required class="w-36 rounded-full border border-slate-200 bg-[#f4f6f9] px-2.5 py-1 text-xs">
                                    <input type="email" name="email" value="{{ $u->email }}" required class="w-40 rounded-full border border-slate-200 bg-[#f4f6f9] px-2.5 py-1 text-xs">
                                    <select name="role" class="rounded-full border border-slate-200 bg-[#f4f6f9] px-2.5 py-1 text-xs">
                                        @foreach($roles as $r)
                                            <option value="{{ $r->value }}" @selected($u->roleEnum() === $r)>{{ $r->label() }}</option>
                                        @endforeach
                                    </select>
                                    <select name="hospital_unit_id" class="w-36 rounded-full border border-slate-200 bg-[#f4f6f9] px-2.5 py-1 text-xs">
                                        <option value="">- Unit -</option>
                                        @foreach($units as $unit)
                                            <option value="{{ $unit->id }}" @selected($u->hospital_unit_id === $unit->id)>{{ $unit->unit_code }}</option>
                                        @endforeach
                                    </select>
                                    <select name="warehouse_id" class="w-32 rounded-full border border-slate-200 bg-[#f4f6f9] px-2.5 py-1 text-xs">
                                        <option value="">- Gudang -</option>
                                        @foreach($warehouses as $wh)
                                            <option value="{{ $wh->id }}" @selected($u->warehouse_id === $wh->id)>{{ $wh->code }}</option>
                                        @endforeach
                                    </select>
                                    <input type="password" name="password" placeholder="Reset pass..." class="w-24 rounded-full border border-slate-200 bg-[#f4f6f9] px-2.5 py-1 text-xs">
                                    <label class="inline-flex items-center gap-1 text-[11px] text-slate-600 px-1">
                                        <input type="checkbox" name="can_access_all_locations" value="1" @checked($u->can_access_all_locations)> Lintas
                                    </label>
                                    <label class="inline-flex items-center gap-1 text-[11px] text-slate-600 px-1">
                                        <input type="checkbox" name="is_active" value="1" @checked($u->is_active)> Aktif
                                    </label>
                                    <button type="submit" class="px-3 py-1 rounded-full bg-slate-900 text-white font-semibold hover:bg-slate-800 cursor-pointer">Simpan</button>
                                </form>
                            </td>
                        @endif
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>

<!-- Parameter Konfigurasi Sistem -->
<div class="bg-white rounded-3xl border border-slate-200/80 p-5">
    <h2 class="text-sm font-bold text-slate-900 mb-3">Parameter Workflow &amp; Kebijakan Persediaan</h2>
    <form method="POST" action="{{ route('settings.update') }}" class="grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
        @csrf
        @foreach($settings as $st)
            <div class="rounded-2xl bg-[#f4f6f9] border border-slate-200/70 p-3.5">
                <label class="font-bold text-slate-800 block mb-1">{{ $st->setting_label }}</label>
                <input type="text" name="settings[{{ $st->setting_key }}]" value="{{ $st->setting_value }}" @disabled(!$canManage)
                       class="w-full rounded-full border border-slate-200 px-3.5 py-1.5 bg-white">
                <p class="text-[11px] text-slate-500 mt-1">{{ $st->description }}</p>
            </div>
        @endforeach
        @if($canManage)
            <div class="md:col-span-2 flex justify-end">
                <button type="submit" class="px-5 py-2 rounded-full bg-[#ff6b3d] hover:bg-[#e85a2c] text-white font-bold cursor-pointer">Simpan Konfigurasi</button>
            </div>
        @endif
    </form>
</div>
@endsection
