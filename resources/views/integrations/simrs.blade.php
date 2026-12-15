@extends('layouts.app')

@section('title', 'Sinkronisasi SIMRS')
@section('header', 'Sinkronisasi Modul SIMRS')
@section('subheader', 'Integrasi Lintas Divisi & Matriks Hak Akses')

@section('content')
<!-- Module Sync Status -->
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
    @foreach($units as $unit)
        <div class="bg-white rounded-3xl border border-slate-200/70 p-5 flex items-center justify-between">
            <div>
                <div class="text-[10px] font-bold uppercase text-slate-400">{{ $unit->unit_code }} • {{ $unit->unit_type }}</div>
                <div class="text-sm font-bold text-slate-900 mt-0.5">{{ $unit->unit_name }}</div>
                <div class="text-xs text-slate-500 mt-1">PIC: {{ $unit->pic_name ?? '-' }}</div>
            </div>
            <span class="px-3 py-1 rounded-full bg-emerald-50 text-emerald-700 text-[11px] font-bold">Terhubung</span>
        </div>
    @endforeach
</div>

<!-- API Endpoints -->
<div class="bg-white rounded-3xl border border-slate-200/70 p-5">
    <h2 class="text-sm font-bold text-slate-900 mb-3">Endpoint API Sinkronisasi SIMRS</h2>
    <div class="grid grid-cols-1 md:grid-cols-2 gap-3 text-xs">
        <div class="p-4 rounded-2xl bg-[#f4f6f9] flex items-center justify-between gap-3">
            <div>
                <div class="font-bold text-slate-900">Sync Stok Gudang &amp; Divisi</div>
                <code class="text-[11px] text-slate-500">GET /api/v1/sync/stocks?unit_code=UNT-FRM</code>
            </div>
            <a href="{{ route('api.sync.stocks') }}" target="_blank" class="px-3.5 py-1.5 rounded-full bg-slate-900 text-white font-semibold">Test JSON</a>
        </div>
        <div class="p-4 rounded-2xl bg-[#f4f6f9] flex items-center justify-between gap-3">
            <div>
                <div class="font-bold text-slate-900">Sync Ledger Transaksi (Terkunci)</div>
                <code class="text-[11px] text-slate-500">GET /api/v1/sync/transactions</code>
            </div>
            <a href="{{ route('api.sync.transactions') }}" target="_blank" class="px-3.5 py-1.5 rounded-full bg-main hover:bg-main-hover text-slate-900 font-semibold transition">Test JSON</a>
        </div>
    </div>
</div>

<!-- Role Boundary Matrix -->
<div class="bg-white rounded-3xl border border-slate-200/70 overflow-hidden">
    <div class="px-5 py-4 border-b border-slate-100">
        <h2 class="text-sm font-bold text-slate-900">Batasan Hak Akses Antar Peran (RBAC)</h2>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full text-xs text-left">
            <thead class="bg-[#f4f6f9] text-slate-500 uppercase text-[10px]">
                <tr>
                    <th class="px-5 py-3">Peran</th>
                    <th class="px-4 py-3 text-center">ACC Master/PR</th>
                    <th class="px-4 py-3 text-center">ACC Permintaan</th>
                    <th class="px-4 py-3 text-center">Lihat Harga</th>
                    <th class="px-4 py-3 text-center">Picking &amp; Stok</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach($roles as $r)
                    <tr>
                        <td class="px-5 py-3 font-bold text-slate-900">{{ $r->label() }}</td>
                        <td class="px-4 py-3 text-center">{!! $r->canApproveProcurement() ? '<span class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-700 font-bold text-[10px]">Ya</span>' : '<span class="text-slate-300">-</span>' !!}</td>
                        <td class="px-4 py-3 text-center">{!! $r->canApproveRequisition() ? '<span class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-700 font-bold text-[10px]">Ya</span>' : '<span class="text-slate-300">-</span>' !!}</td>
                        <td class="px-4 py-3 text-center">{!! $r->canViewPrices() ? '<span class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-700 font-bold text-[10px]">Ya</span>' : '<span class="text-slate-300">Tersembunyi</span>' !!}</td>
                        <td class="px-4 py-3 text-center">{!! $r->canManageWarehouse() ? '<span class="px-2 py-0.5 rounded-full bg-sky-100 text-sky-700 font-bold text-[10px]">Gudang</span>' : '<span class="text-slate-400">Unit / View</span>' !!}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endsection
