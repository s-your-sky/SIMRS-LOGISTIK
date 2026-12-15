@extends('layouts.app')

@section('title', 'Retur Unit & Supplier')
@section('header', 'Pengembalian Barang (Retur dari Unit & Retur kepada Supplier)')
@section('subheader', 'Barang retur dari unit tidak otomatis masuk stok tersedia sebelum diperiksa dan diputuskan disposisinya oleh petugas gudang (Bab 6.3 & 6.4)')

@section('content')
@php $canWarehouse = auth()->user()?->roleEnum()->canManageWarehouse() ?? false; @endphp

<div class="bg-white rounded-2xl border border-slate-200 p-5">
    <h2 class="text-sm font-bold text-slate-900 mb-3">+ Catat Pengajuan Retur Barang</h2>
    <form method="POST" action="{{ route('returns.store') }}" class="grid grid-cols-1 md:grid-cols-6 gap-3 text-xs items-end">
        @csrf
        <div>
            <label class="font-semibold block mb-1">Jenis Retur *</label>
            <select name="return_type" class="w-full rounded-lg border border-slate-300 px-3 py-1.5 bg-white">
                <option value="unit_to_warehouse">Retur Unit → Gudang</option>
                <option value="warehouse_to_supplier">Retur Gudang → Supplier</option>
            </select>
        </div>
        <div>
            <label class="font-semibold block mb-1">Unit Pengembali (Jika Unit)</label>
            <select name="hospital_unit_id" class="w-full rounded-lg border border-slate-300 px-3 py-1.5 bg-white">
                <option value="">-- Pilih Unit --</option>
                @foreach($units as $u)
                    <option value="{{ $u->id }}">{{ $u->unit_name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="font-semibold block mb-1">Gudang *</label>
            <select name="warehouse_id" required class="w-full rounded-lg border border-slate-300 px-3 py-1.5 bg-white">
                @foreach($warehouses as $wh)
                    <option value="{{ $wh->id }}">{{ $wh->name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="font-semibold block mb-1">Supplier (Jika Retur Supplier)</label>
            <select name="supplier_id" class="w-full rounded-lg border border-slate-300 px-3 py-1.5 bg-white">
                <option value="">-- Pilih Supplier --</option>
                @foreach($suppliers as $sp)
                    <option value="{{ $sp->id }}">{{ $sp->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="md:col-span-2">
            <label class="font-semibold block mb-1">Barang *</label>
            <select name="item_id" required class="w-full rounded-lg border border-slate-300 px-3 py-1.5 bg-white">
                @foreach($items as $item)
                    <option value="{{ $item->id }}">{{ $item->item_code }} — {{ $item->name }} ({{ $item->baseUnit?->name }})</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="font-semibold block mb-1">Jumlah *</label>
            <input type="number" step="0.01" min="0.01" name="quantity" value="2" required class="w-full rounded-lg border border-slate-300 px-3 py-1.5">
        </div>
        <div>
            <label class="font-semibold block mb-1">Kondisi Fisik *</label>
            <select name="item_condition" class="w-full rounded-lg border border-slate-300 px-3 py-1.5 bg-white">
                <option value="good">Baik / Kelebihan Permintaan</option>
                <option value="damaged">Kemasan Rusak</option>
                <option value="expired">Kedaluwarsa</option>
                <option value="wrong_spec">Tidak Sesuai Spesifikasi</option>
            </select>
        </div>
        <div class="md:col-span-3">
            <label class="font-semibold block mb-1">Alasan Retur *</label>
            <input type="text" name="reason" required placeholder="Kelebihan stok tindakan / kemasan cacat" class="w-full rounded-lg border border-slate-300 px-3 py-1.5">
        </div>
        <button type="submit" class="px-4 py-2 rounded-xl bg-main hover:bg-main-hover text-slate-900 font-semibold cursor-pointer">Ajukan Retur</button>
    </form>
</div>

<div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
    <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between">
        <h2 class="text-sm font-bold text-slate-900">Daftar Pemeriksaan &amp; Riwayat Retur</h2>
        <div class="flex gap-2 text-xs">
            <a href="{{ route('returns.index') }}" class="px-3 py-1 rounded-lg border {{ $selectedType === '' ? 'bg-slate-900 text-white' : 'bg-white' }}">Semua</a>
            <a href="{{ route('returns.index', ['type' => 'unit_to_warehouse']) }}" class="px-3 py-1 rounded-lg border {{ $selectedType === 'unit_to_warehouse' ? 'bg-slate-900 text-white' : 'bg-white' }}">Retur Unit</a>
            <a href="{{ route('returns.index', ['type' => 'warehouse_to_supplier']) }}" class="px-3 py-1 rounded-lg border {{ $selectedType === 'warehouse_to_supplier' ? 'bg-slate-900 text-white' : 'bg-white' }}">Retur Supplier</a>
        </div>
    </div>

    <div class="divide-y divide-slate-200">
        @forelse($returns as $ret)
            <div class="p-4 text-xs space-y-2">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <span class="font-mono font-bold text-slate-900">{{ $ret->return_no }}</span>
                        <span class="ml-2 font-semibold text-indigo-700">
                            @if($ret->return_type === 'unit_to_warehouse')
                                Unit {{ $ret->hospitalUnit?->unit_name }} → {{ $ret->warehouse?->name }}
                            @else
                                {{ $ret->warehouse?->name }} → Supplier {{ $ret->supplier?->name }}
                            @endif
                        </span>
                    </div>
                    <span class="px-2.5 py-0.5 rounded-full font-semibold uppercase text-[11px] {{ $ret->status === 'completed' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">
                        {{ $ret->status }}
                    </span>
                </div>
                <p class="text-slate-600">Alasan: {{ $ret->reason }}</p>

                @if($ret->status !== 'completed' && $canWarehouse)
                    <form method="POST" action="{{ route('returns.complete', $ret) }}" class="flex flex-wrap items-center gap-2 pt-1">
                        @csrf
                        @foreach($ret->lines as $rLine)
                            <span class="font-semibold">{{ $rLine->item?->name }} ({{ $rLine->quantity }} {{ $rLine->item?->baseUnit?->name }} • Kondisi: {{ $rLine->item_condition }})</span>
                            <select name="disposition[{{ $rLine->id }}]" class="rounded-lg border border-slate-300 px-2.5 py-1 bg-white">
                                @if($ret->return_type === 'unit_to_warehouse')
                                    <option value="restock">Kembali ke Stok Tersedia</option>
                                    <option value="quarantine" selected>Masuk Stok Karantina</option>
                                    <option value="dispose">Tidak Layak / Musnahkan</option>
                                @else
                                    <option value="return_supplier" selected>Kirim Retur ke Supplier</option>
                                @endif
                            </select>
                        @endforeach
                        <input type="text" name="inspection_notes" placeholder="Catatan pemeriksa gudang..." class="rounded-lg border border-slate-300 px-2.5 py-1">
                        <button type="submit" class="px-3.5 py-1 rounded-lg bg-main hover:bg-main-hover text-slate-900 font-semibold cursor-pointer">Selesaikan Pemeriksaan</button>
                    </form>
                @else
                    @foreach($ret->lines as $rLine)
                        <div class="text-slate-700">• {{ $rLine->item?->name }}: <strong>{{ $rLine->quantity }}</strong> — Keputusan: <strong>{{ strtoupper($rLine->disposition) }}</strong></div>
                    @endforeach
                @endif
            </div>
        @empty
            <div class="p-8 text-center text-xs text-slate-400">Belum ada dokumen retur tercatat.</div>
        @endforelse
    </div>
</div>
@endsection
