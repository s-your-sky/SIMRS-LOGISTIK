@extends('layouts.app')

@section('title', 'Penerimaan Barang (GR)')
@section('header', 'Penerimaan & Pemeriksaan Fisik Barang Masuk (Goods Receipt)')
@section('subheader', 'Validasi kesesuaian PO, pencatatan wajib Batch/Expiry Date, pemisahan barang rusak/karantina, dan penerimaan parsial (Bab 5.7, LG-002 & LG-003)')

@section('content')
@php $canWarehouse = auth()->user()?->roleEnum()->canManageWarehouse() ?? false; @endphp

@if($canWarehouse)
<div class="bg-white rounded-2xl border border-slate-200 p-5">
    <h2 class="text-sm font-bold text-slate-900 mb-3">+ Catat &amp; Verifikasi Penerimaan Barang Masuk</h2>
    <form method="POST" action="{{ route('receipts.store') }}" class="grid grid-cols-1 md:grid-cols-6 gap-3 text-xs items-end">
        @csrf
        <div class="md:col-span-2">
            <label class="font-semibold block mb-1">Referensi PO (Kosongkan jika Non-PO)</label>
            <select name="purchase_order_id" class="w-full rounded-lg border border-slate-300 px-3 py-1.5 bg-white">
                <option value="">-- Penerimaan Non-PO / Hibah --</option>
                @foreach($openPos as $po)
                    <option value="{{ $po->id }}">{{ $po->po_no }} — {{ $po->supplier?->name }} ({{ $po->status }})</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="font-semibold block mb-1">Supplier</label>
            <select name="supplier_id" class="w-full rounded-lg border border-slate-300 px-3 py-1.5 bg-white">
                @foreach($suppliers as $sp)
                    <option value="{{ $sp->id }}">{{ $sp->name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="font-semibold block mb-1">Gudang Penerima *</label>
            <select name="warehouse_id" required class="w-full rounded-lg border border-slate-300 px-3 py-1.5 bg-white">
                @foreach($warehouses as $wh)
                    <option value="{{ $wh->id }}">{{ $wh->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="md:col-span-2">
            <label class="font-semibold block mb-1">Barang Diterima *</label>
            <select name="item_id" required class="w-full rounded-lg border border-slate-300 px-3 py-1.5 bg-white">
                @foreach($items as $item)
                    <option value="{{ $item->id }}">
                        {{ $item->item_code }} — {{ $item->name }} ({{ $item->baseUnit?->name }})
                        @if($item->has_batch) [Wajib Batch] @endif
                    </option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="font-semibold block mb-1">Jml Diterima *</label>
            <input type="number" step="0.01" min="0.01" name="received_qty" value="25" required class="w-full rounded-lg border border-slate-300 px-3 py-1.5">
        </div>
        <div>
            <label class="font-semibold block mb-1">Jml Ditolak</label>
            <input type="number" step="0.01" min="0" name="rejected_qty" value="0" class="w-full rounded-lg border border-slate-300 px-3 py-1.5">
        </div>
        <div>
            <label class="font-semibold block mb-1">Jml Karantina</label>
            <input type="number" step="0.01" min="0" name="quarantine_qty" value="0" class="w-full rounded-lg border border-slate-300 px-3 py-1.5">
        </div>
        <div>
            <label class="font-semibold block mb-1">Nomor Batch / Lot</label>
            <input type="text" name="batch_number" placeholder="LOT-2027-A1" class="w-full rounded-lg border border-slate-300 px-3 py-1.5">
        </div>
        <div>
            <label class="font-semibold block mb-1">Tanggal Kedaluwarsa</label>
            <input type="date" name="expiry_date" value="{{ now()->addMonths(12)->format('Y-m-d') }}" class="w-full rounded-lg border border-slate-300 px-3 py-1.5">
        </div>
        <div>
            <label class="font-semibold block mb-1">No. Surat Jalan</label>
            <input type="text" name="delivery_note_no" placeholder="SJ-90812" class="w-full rounded-lg border border-slate-300 px-3 py-1.5">
        </div>
        <div>
            <label class="font-semibold block mb-1">Kondisi Fisik</label>
            <select name="item_condition" class="w-full rounded-lg border border-slate-300 px-3 py-1.5 bg-white">
                <option value="good">Baik &amp; Sesuai</option>
                <option value="damaged">Sebagian Kemasan Rusak</option>
                <option value="mismatch">Spesifikasi Berbeda</option>
            </select>
        </div>
        <div class="md:col-span-3">
            <label class="font-semibold block mb-1">Catatan Pemeriksaan</label>
            <input type="text" name="inspection_notes" placeholder="Segel utuh, suhu pengiriman sesuai standar" class="w-full rounded-lg border border-slate-300 px-3 py-1.5">
        </div>
        <div class="md:col-span-2 flex items-center justify-end gap-3">
            <label class="inline-flex items-center gap-1.5 font-semibold"><input type="checkbox" name="verify_now" value="1" checked> Langsung Verifikasi</label>
            <button type="submit" class="px-4 py-2 rounded-xl bg-main hover:bg-main-hover text-slate-900 font-semibold cursor-pointer">Simpan Penerimaan</button>
        </div>
    </form>
</div>
@endif

<div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
    <div class="px-5 py-4 border-b border-slate-200">
        <h2 class="text-sm font-bold text-slate-900">Riwayat Dokumen Penerimaan Barang (Goods Receipts)</h2>
    </div>
    <table class="w-full text-xs text-left">
        <thead class="bg-slate-50 text-slate-600 uppercase text-[11px] border-b border-slate-200">
            <tr>
                <th class="px-4 py-3">No. Penerimaan</th>
                <th class="px-4 py-3">PO &amp; Supplier</th>
                <th class="px-4 py-3">Gudang</th>
                <th class="px-4 py-3">Barang, Batch &amp; Expiry</th>
                <th class="px-4 py-3 text-right">Diterima / Layak / Karantina</th>
                <th class="px-4 py-3 text-center">Status</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
            @forelse($receipts as $gr)
                <tr class="hover:bg-slate-50">
                    <td class="px-4 py-3">
                        <div class="font-mono font-bold">{{ $gr->receipt_no }}</div>
                        <div class="text-[11px] text-slate-400">{{ $gr->receipt_date?->format('d M Y H:i') }} • SJ: {{ $gr->delivery_note_no ?: '-' }}</div>
                    </td>
                    <td class="px-4 py-3">
                        <div class="font-semibold text-slate-900">{{ $gr->purchaseOrder?->po_no ?? 'NON-PO' }}</div>
                        <div class="text-[11px] text-slate-500">{{ $gr->supplier?->name ?? '-' }}</div>
                    </td>
                    <td class="px-4 py-3">{{ $gr->warehouse?->name }}</td>
                    <td class="px-4 py-3">
                        @foreach($gr->lines as $l)
                            <div>
                                <strong>{{ $l->item?->name }}</strong>
                                @if($l->batch_number) • Batch <span class="font-mono">{{ $l->batch_number }}</span> @endif
                                @if($l->expiry_date) (Exp: {{ $l->expiry_date->format('d M Y') }}) @endif
                            </div>
                        @endforeach
                    </td>
                    <td class="px-4 py-3 text-right">
                        @foreach($gr->lines as $l)
                            <div>{{ $l->received_qty }} / <strong class="text-emerald-700">{{ $l->accepted_qty }}</strong> / <span class="text-rose-600">{{ $l->quarantine_qty }}</span></div>
                        @endforeach
                    </td>
                    <td class="px-4 py-3 text-center">
                        @if($gr->status === 'draft' && $canWarehouse)
                            <form method="POST" action="{{ route('receipts.verify', $gr) }}">
                                @csrf
                                <button type="submit" class="px-3 py-1 rounded-lg bg-amber-500 text-white font-semibold cursor-pointer">Verifikasi Sekarang</button>
                            </form>
                        @else
                            <span class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-100 text-emerald-800">{{ strtoupper($gr->status) }}</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="px-4 py-8 text-center text-slate-400">Belum ada dokumen penerimaan barang.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection
