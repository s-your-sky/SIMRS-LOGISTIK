@extends('layouts.app')

@section('title', 'Laporan Stok')
@section('header', 'Laporan Stok & Operasional')
@section('subheader', 'Gudang & Divisi (Farmasi, Rawat Inap, IGD, Gizi, CSSD)')

@section('content')
<div class="no-print bg-white rounded-2xl border border-slate-200 p-4 space-y-3">
    <form method="GET" action="{{ route('reports.index') }}" class="grid grid-cols-1 md:grid-cols-6 gap-3 text-xs items-end">
        <div class="md:col-span-2">
            <label class="font-semibold block mb-1">Jenis Laporan Operasional</label>
            <select name="type" class="w-full rounded-lg border border-slate-300 px-3 py-1.5 bg-white font-medium">
                <option value="stock" @selected($reportType === 'stock')>1. Laporan Posisi Stok Gudang &amp; Unit</option>
                <option value="inbound" @selected($reportType === 'inbound')>2. Laporan Penerimaan Barang Masuk</option>
                <option value="outbound" @selected($reportType === 'outbound')>3. Laporan Distribusi / Barang Keluar</option>
                <option value="requisitions" @selected($reportType === 'requisitions')>4. Laporan Permintaan &amp; Pemenuhan Unit</option>
                <option value="procurement" @selected($reportType === 'procurement')>5. Laporan Pengadaan (Purchase Order)</option>
                <option value="consumption" @selected($reportType === 'consumption')>6. Laporan Penggunaan / Konsumsi Unit</option>
                <option value="expiry" @selected($reportType === 'expiry')>7. Laporan Batch Mendekati &amp; Expired</option>
                <option value="opname" @selected($reportType === 'opname')>8. Laporan Selisih Stok Opname</option>
                <option value="transfers" @selected($reportType === 'transfers')>9. Laporan Mutasi Antar-Gudang</option>
            </select>
        </div>
        <div>
            <label class="font-semibold block mb-1">Dari Tanggal</label>
            <input type="date" name="date_from" value="{{ $dateFrom }}" class="w-full rounded-lg border border-slate-300 px-3 py-1.5">
        </div>
        <div>
            <label class="font-semibold block mb-1">Sampai Tanggal</label>
            <input type="date" name="date_to" value="{{ $dateTo }}" class="w-full rounded-lg border border-slate-300 px-3 py-1.5">
        </div>
        <div>
            <label class="font-semibold block mb-1">Gudang</label>
            <select name="warehouse_id" class="w-full rounded-lg border border-slate-300 px-3 py-1.5 bg-white">
                <option value="">Semua Lokasi</option>
                @foreach($warehouses as $wh)
                    <option value="{{ $wh->id }}" @selected($selectedWarehouseId === $wh->id)>{{ $wh->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="flex gap-2">
            <button type="submit" class="flex-1 px-3 py-1.5 rounded-lg bg-slate-900 text-white font-semibold cursor-pointer">Tampilkan</button>
        </div>
    </form>

    <div class="flex flex-wrap items-center justify-between pt-2 border-t border-slate-100 text-xs">
        <span class="text-slate-500">Menampilkan <strong>{{ count($rows) }}</strong> baris data pada <strong>{{ $reportTitle }}</strong>.</span>
        <div class="flex gap-2">
            @if(auth()->user()?->roleEnum()->canViewPrices())
                <a href="{{ route('reports.financial') }}" class="px-3.5 py-1.5 rounded-full bg-violet-600 text-white font-semibold hover:bg-violet-700">
                    Laporan Keuangan
                </a>
            @endif
            <a href="{{ route('reports.export-csv', request()->query()) }}" class="px-3.5 py-1.5 rounded-full bg-emerald-600 text-white font-semibold hover:bg-emerald-700">
                Unduh CSV
            </a>
            <button type="button" onclick="window.print()" class="px-3.5 py-1.5 rounded-full bg-[#ff6b3d] text-white font-semibold hover:bg-[#e85a2c] cursor-pointer">
                Cetak PDF
            </button>
        </div>
    </div>
</div>

<div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
    <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between">
        <div>
            <h2 class="text-sm font-bold text-slate-900">{{ $reportTitle }}</h2>
            <p class="text-xs text-slate-500">Periode: {{ $dateFrom }} s/d {{ $dateTo }} • Dicetak oleh: {{ auth()->user()?->name }}</p>
        </div>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full text-xs text-left">
            <thead class="bg-slate-50 text-slate-600 uppercase text-[11px] border-b border-slate-200">
                <tr>
                    @foreach($headers as $h)
                        <th class="px-4 py-3">{{ $h }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($rows as $r)
                    <tr class="hover:bg-slate-50">
                        @foreach($r as $cell)
                            <td class="px-4 py-2.5">{{ $cell }}</td>
                        @endforeach
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ count($headers) }}" class="px-4 py-8 text-center text-slate-400">Tidak ada data pada periode/filter yang dipilih.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
