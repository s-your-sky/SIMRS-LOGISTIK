@extends('layouts.app')

@section('title', 'Audit Trail')
@section('header', 'Jejak Audit Aktivitas & Transaksi (Audit Trail)')
@section('subheader', 'Mencatat login, perubahan master data, persetujuan, penyesuaian stok, pembalikan transaksi, dan tindak lanjut alert (Bab 12.2)')

@section('content')
<form method="GET" action="{{ route('settings.audit-logs') }}" class="bg-white rounded-2xl border border-slate-200 p-4 flex flex-wrap items-center gap-3 text-xs">
    <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari nomor dokumen atau aktivitas..." class="w-64 rounded-lg border border-slate-300 px-3 py-1.5">
    <select name="action" class="rounded-lg border border-slate-300 px-3 py-1.5 bg-white">
        <option value="">Semua Jenis Aksi</option>
        @foreach($distinctActions as $act)
            <option value="{{ $act }}" @selected($selectedAction === $act)>{{ $act }}</option>
        @endforeach
    </select>
    <button type="submit" class="px-4 py-1.5 rounded-lg bg-slate-900 text-white font-semibold cursor-pointer">Filter Audit Log</button>
</form>

<div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full text-xs text-left">
            <thead class="bg-slate-50 text-slate-600 uppercase text-[11px] border-b border-slate-200">
                <tr>
                    <th class="px-4 py-3">Waktu</th>
                    <th class="px-4 py-3">Pengguna &amp; Peran</th>
                    <th class="px-4 py-3">Aksi</th>
                    <th class="px-4 py-3">No. Dokumen</th>
                    <th class="px-4 py-3">Rincian Aktivitas</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($logs as $log)
                    <tr class="hover:bg-slate-50">
                        <td class="px-4 py-2.5 text-slate-500 whitespace-nowrap">{{ $log->created_at?->format('d M Y H:i:s') }}</td>
                        <td class="px-4 py-2.5">
                            <div class="font-semibold text-slate-900">{{ $log->user?->name ?? 'Sistem Otomatis' }}</div>
                            <div class="text-[11px] text-slate-400">{{ $log->user?->roleEnum()->label() ?? '-' }}</div>
                        </td>
                        <td class="px-4 py-2.5"><span class="px-2 py-0.5 rounded bg-slate-100 font-mono text-[11px]">{{ $log->action }}</span></td>
                        <td class="px-4 py-2.5 font-mono font-bold text-main-dark">{{ $log->document_no ?: '-' }}</td>
                        <td class="px-4 py-2.5 text-slate-700">{{ $log->description }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-8 text-center text-slate-400">Belum ada log aktivitas.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
