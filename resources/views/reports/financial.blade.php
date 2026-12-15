@extends('layouts.app')

@section('title', 'Laporan Keuangan')
@section('header', 'Laporan Keuangan Logistik')
@section('subheader', 'Nilai Aset, Belanja PO & Pemakaian Divisi')

@section('content')
<div class="no-print bg-white rounded-3xl border border-slate-200/70 p-4 flex flex-wrap items-center justify-between gap-3">
    <form method="GET" action="{{ route('reports.financial') }}" class="flex flex-wrap items-center gap-2 text-xs">
        <input type="date" name="from" value="{{ $from }}" class="rounded-full border border-slate-200 bg-[#f4f6f9] px-3.5 py-1.5">
        <span class="text-slate-400">s/d</span>
        <input type="date" name="to" value="{{ $to }}" class="rounded-full border border-slate-200 bg-[#f4f6f9] px-3.5 py-1.5">
        <button type="submit" class="px-4 py-1.5 rounded-full bg-slate-900 text-white font-semibold cursor-pointer">Terapkan</button>
    </form>

    <div class="flex items-center gap-2 text-xs">
        <a href="{{ route('reports.export-financial-csv', ['from' => $from, 'to' => $to]) }}" class="px-4 py-1.5 rounded-full bg-emerald-600 text-white font-semibold hover:bg-emerald-700">
            Unduh Excel / CSV
        </a>
        <button type="button" onclick="window.print()" class="px-4 py-1.5 rounded-full bg-main text-slate-900 font-semibold hover:bg-main-hover cursor-pointer">
            Cetak PDF
        </button>
    </div>
</div>

<!-- Financial KPIs -->
<div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
    <div class="rounded-3xl bg-violet-50/80 border border-violet-100 p-5">
        <div class="text-xs font-semibold text-violet-700">Total Aset Persediaan</div>
        <div class="mt-2 text-xl font-extrabold text-slate-900">Rp {{ number_format($totalAssetValue, 0, ',', '.') }}</div>
    </div>
    <div class="rounded-3xl bg-sky-50/80 border border-sky-100 p-5">
        <div class="text-xs font-semibold text-sky-700">Aset di Gudang</div>
        <div class="mt-2 text-xl font-extrabold text-slate-900">Rp {{ number_format($warehouseAssetValue, 0, ',', '.') }}</div>
    </div>
    <div class="rounded-3xl bg-emerald-50/80 border border-emerald-100 p-5">
        <div class="text-xs font-semibold text-emerald-700">Aset di Unit / Divisi</div>
        <div class="mt-2 text-xl font-extrabold text-slate-900">Rp {{ number_format($unitAssetValue, 0, ',', '.') }}</div>
    </div>
    <div class="rounded-3xl bg-orange-50/80 border border-orange-100 p-5">
        <div class="text-xs font-semibold text-orange-700">Belanja PO Periode</div>
        <div class="mt-2 text-xl font-extrabold text-slate-900">Rp {{ number_format($poSpend, 0, ',', '.') }}</div>
    </div>
</div>

<div class="grid grid-cols-1 xl:grid-cols-2 gap-5">
    <!-- Divisi / Unit Valuation -->
    <div class="bg-white rounded-3xl border border-slate-200/70 overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-100">
            <h2 class="text-sm font-bold text-slate-900">Nilai Stok &amp; Konsumsi per Divisi</h2>
        </div>
        <table class="w-full text-xs text-left">
            <thead class="bg-[#f4f6f9] text-slate-500 uppercase text-[10px]">
                <tr>
                    <th class="px-5 py-3">Divisi / Unit</th>
                    <th class="px-4 py-3 text-right">Nilai Stok</th>
                    <th class="px-5 py-3 text-right">Pemakaian Periode</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach($divisionFinancials as $div)
                    <tr class="hover:bg-slate-50/70">
                        <td class="px-5 py-3">
                            <div class="font-bold text-slate-900">{{ $div['unit_name'] }}</div>
                            <div class="text-[10px] text-slate-400">{{ $div['unit_code'] }} • {{ $div['unit_type'] }}</div>
                        </td>
                        <td class="px-4 py-3 text-right font-semibold">Rp {{ number_format($div['stock_value'], 0, ',', '.') }}</td>
                        <td class="px-5 py-3 text-right font-bold text-main-dark">Rp {{ number_format($div['consumption_value'], 0, ',', '.') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <!-- Category Valuation -->
    <div class="bg-white rounded-3xl border border-slate-200/70 overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-100">
            <h2 class="text-sm font-bold text-slate-900">Nilai Aset per Kategori</h2>
        </div>
        <table class="w-full text-xs text-left">
            <thead class="bg-[#f4f6f9] text-slate-500 uppercase text-[10px]">
                <tr>
                    <th class="px-5 py-3">Kategori</th>
                    <th class="px-4 py-3 text-right">Total Qty</th>
                    <th class="px-5 py-3 text-right">Nilai Aset</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach($categoryValuation as $cat)
                    <tr class="hover:bg-slate-50/70">
                        <td class="px-5 py-3 font-bold text-slate-900">{{ $cat['name'] }}</td>
                        <td class="px-4 py-3 text-right">{{ $cat['qty'] }}</td>
                        <td class="px-5 py-3 text-right font-bold text-slate-900">Rp {{ number_format($cat['value'], 0, ',', '.') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>

<!-- PO Spend List -->
<div class="bg-white rounded-3xl border border-slate-200/70 overflow-hidden">
    <div class="px-5 py-4 border-b border-slate-100">
        <h2 class="text-sm font-bold text-slate-900">Rincian Belanja Purchase Order (PO)</h2>
    </div>
    <table class="w-full text-xs text-left">
        <thead class="bg-[#f4f6f9] text-slate-500 uppercase text-[10px]">
            <tr>
                <th class="px-5 py-3">Tgl PO</th>
                <th class="px-4 py-3">No. PO</th>
                <th class="px-4 py-3">Supplier</th>
                <th class="px-4 py-3">Status</th>
                <th class="px-5 py-3 text-right">Total</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
            @forelse($pos as $po)
                <tr class="hover:bg-slate-50/70">
                    <td class="px-5 py-3">{{ $po->order_date?->format('Y-m-d') }}</td>
                    <td class="px-4 py-3 font-bold text-slate-900">{{ $po->po_no }}</td>
                    <td class="px-4 py-3">{{ $po->supplier?->name }}</td>
                    <td class="px-4 py-3"><span class="px-2.5 py-0.5 rounded-full bg-slate-100 text-[10px] font-bold uppercase">{{ $po->status }}</span></td>
                    <td class="px-5 py-3 text-right font-bold text-slate-900">Rp {{ number_format($po->total_amount, 0, ',', '.') }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="5" class="px-5 py-8 text-center text-slate-400">Belum ada PO pada periode ini.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection
