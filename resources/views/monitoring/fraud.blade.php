@extends('layouts.app')

@section('title', 'Anti-Fraud & Selisih')
@section('header', 'Anti-Fraud & Integritas Stok')
@section('subheader', 'Ledger Terkunci • Pelacakan Penarikan & Selisih')

@section('content')
<!-- Security Status Cards -->
<div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
    <div class="rounded-3xl bg-slate-900 text-white p-5">
        <div class="text-xs font-semibold text-slate-400">Status Ledger</div>
        <div class="mt-2 text-lg font-extrabold text-emerald-400">TERKUNCI (Immutable)</div>
        <div class="mt-2 text-[11px] text-slate-400">Koreksi wajib via Reversal + ACC</div>
    </div>
    <div class="rounded-3xl bg-rose-50/80 border border-rose-100 p-5">
        <div class="text-xs font-semibold text-rose-700">Selisih Opname</div>
        <div class="mt-2 text-2xl font-extrabold text-slate-900">{{ $opnameVariances->count() }}</div>
    </div>
    <div class="rounded-3xl bg-amber-50/80 border border-amber-100 p-5">
        <div class="text-xs font-semibold text-amber-700">Transaksi Pembalik</div>
        <div class="mt-2 text-2xl font-extrabold text-slate-900">{{ $reversals->count() }}</div>
    </div>
    <div class="rounded-3xl bg-sky-50/80 border border-sky-100 p-5">
        <div class="text-xs font-semibold text-sky-700">Penarikan Stok Tercatat</div>
        <div class="mt-2 text-2xl font-extrabold text-slate-900">{{ $withdrawals->count() }}</div>
    </div>
</div>

<!-- Penarikan Stok per User -->
<div class="bg-white rounded-3xl border border-slate-200/70 overflow-hidden">
    <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between">
        <h2 class="text-sm font-bold text-slate-900">Jejak Penarikan &amp; Pengeluaran Stok per User</h2>
        <span class="px-2.5 py-0.5 rounded-full bg-emerald-50 text-emerald-700 text-[10px] font-bold">Auto-Logged</span>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full text-xs text-left">
            <thead class="bg-[#f4f6f9] text-slate-500 uppercase text-[10px]">
                <tr>
                    <th class="px-5 py-3">Waktu</th>
                    <th class="px-4 py-3">No. Transaksi</th>
                    <th class="px-4 py-3">Tipe</th>
                    <th class="px-4 py-3">Diambil / Diproses Oleh</th>
                    <th class="px-5 py-3">Barang &amp; Qty</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($withdrawals as $tx)
                    <tr class="hover:bg-slate-50/70">
                        <td class="px-5 py-3 text-slate-500">{{ $tx->transaction_date?->format('Y-m-d H:i') }}</td>
                        <td class="px-4 py-3 font-bold text-slate-900">{{ $tx->transaction_no }}</td>
                        <td class="px-4 py-3"><span class="px-2.5 py-0.5 rounded-full bg-slate-100 text-[10px] font-bold">{{ $tx->transaction_type }}</span></td>
                        <td class="px-4 py-3">
                            <span class="font-bold text-slate-900">{{ $tx->creator?->name ?? 'System' }}</span>
                            <span class="text-[10px] text-slate-400">({{ $tx->creator?->roleEnum()?->label() ?? '-' }})</span>
                        </td>
                        <td class="px-5 py-3">
                            @foreach($tx->lines as $l)
                                @php $qty = $l->qty_out > 0 ? $l->qty_out : $l->qty_in; @endphp
                                <span class="inline-block mr-2 px-2 py-0.5 rounded-full bg-main-soft text-main-dark font-semibold text-[11px]">
                                    {{ $l->item?->name }}: {{ $qty }} {{ $l->item?->baseUnit?->name ?? '' }}
                                </span>
                            @endforeach
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-5 py-6 text-center text-slate-400">Belum ada penarikan stok.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="grid grid-cols-1 xl:grid-cols-2 gap-5">
    <!-- Selisih Opname -->
    <div class="bg-white rounded-3xl border border-slate-200/70 overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-100">
            <h2 class="text-sm font-bold text-slate-900">Selisih Stok Opname</h2>
        </div>
        <table class="w-full text-xs text-left">
            <thead class="bg-[#f4f6f9] text-slate-500 uppercase text-[10px]">
                <tr>
                    <th class="px-4 py-3">Barang</th>
                    <th class="px-3 py-3 text-right">Sistem</th>
                    <th class="px-3 py-3 text-right">Fisik</th>
                    <th class="px-3 py-3 text-right">Selisih</th>
                    <th class="px-4 py-3">Petugas</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($opnameVariances as $ov)
                    <tr>
                        <td class="px-4 py-3 font-bold text-slate-900">{{ $ov->item?->name }}</td>
                        <td class="px-3 py-3 text-right">{{ $ov->system_qty }}</td>
                        <td class="px-3 py-3 text-right">{{ $ov->physical_qty }}</td>
                        <td class="px-3 py-3 text-right font-bold {{ $ov->difference_qty < 0 ? 'text-rose-600' : 'text-amber-600' }}">
                            {{ $ov->difference_qty > 0 ? '+'.$ov->difference_qty : $ov->difference_qty }}
                        </td>
                        <td class="px-4 py-3 text-slate-600">{{ $ov->stockOpname?->counter?->name ?? '-' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-6 text-center text-slate-400">Tidak ada selisih opname.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <!-- Audit Perubahan Sensitif -->
    <div class="bg-white rounded-3xl border border-slate-200/70 overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-100">
            <h2 class="text-sm font-bold text-slate-900">Perubahan Harga, Adjustment &amp; Role</h2>
        </div>
        <table class="w-full text-xs text-left">
            <thead class="bg-[#f4f6f9] text-slate-500 uppercase text-[10px]">
                <tr>
                    <th class="px-4 py-3">Waktu</th>
                    <th class="px-4 py-3">User</th>
                    <th class="px-4 py-3">Aksi &amp; Detail</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($sensitiveAudits as $log)
                    <tr>
                        <td class="px-4 py-3 text-slate-400 whitespace-nowrap">{{ $log->created_at?->format('m-d H:i') }}</td>
                        <td class="px-4 py-3 font-bold text-slate-900">{{ $log->user?->name ?? 'System' }}</td>
                        <td class="px-4 py-3 text-slate-600">{{ $log->description }}</td>
                    </tr>
                @empty
                    <tr><td colspan="3" class="px-4 py-6 text-center text-slate-400">Belum ada perubahan sensitif.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
