@extends('layouts.app')

@section('title', 'Purchase Order (PO)')
@section('header', 'Purchase Order (PO) & Monitoring Pengiriman Supplier')
@section('subheader', 'Pemantauan pesanan aktif, deteksi keterlambatan otomatis (Delayed PO Alert), dan sisa pengiriman parsial (Bab 5.6.C & 5.6.D)')

@section('content')
@php
    $canProcure = auth()->user()?->roleEnum()->canManageProcurement() ?? false;
    $canViewPrices = auth()->user()?->roleEnum()->canViewPrices() ?? false;
@endphp

@if($canProcure)
<div class="bg-white rounded-2xl border border-slate-200 p-5">
    <h2 class="text-sm font-bold text-slate-900 mb-3">+ Terbitkan Purchase Order (PO) ke Supplier</h2>
    <form method="POST" action="{{ route('procurement.pos.store') }}" class="grid grid-cols-1 md:grid-cols-6 gap-3 text-xs items-end">
        @csrf
        <div>
            <label class="font-semibold block mb-1">Dari PR Disetujui (Opsional)</label>
            <select name="purchase_requisition_id" class="w-full rounded-lg border border-slate-300 px-3 py-1.5 bg-white">
                <option value="">-- PO Langsung --</option>
                @foreach($approvedPrs as $apr)
                    <option value="{{ $apr->id }}">{{ $apr->pr_no }} ({{ $apr->lines->count() }} item)</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="font-semibold block mb-1">Supplier *</label>
            <select name="supplier_id" required class="w-full rounded-lg border border-slate-300 px-3 py-1.5 bg-white">
                @foreach($suppliers as $sp)
                    <option value="{{ $sp->id }}">{{ $sp->name }} (LT {{ $sp->lead_time_days }} hr)</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="font-semibold block mb-1">Gudang Tujuan *</label>
            <select name="warehouse_id" required class="w-full rounded-lg border border-slate-300 px-3 py-1.5 bg-white">
                @foreach($warehouses as $wh)
                    <option value="{{ $wh->id }}">{{ $wh->name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="font-semibold block mb-1">Estimasi Tiba *</label>
            <input type="date" name="expected_date" value="{{ now()->addDays(4)->format('Y-m-d') }}" required class="w-full rounded-lg border border-slate-300 px-3 py-1.5">
        </div>
        <div>
            <label class="font-semibold block mb-1">Barang (Jika tanpa PR)</label>
            <select name="item_id" class="w-full rounded-lg border border-slate-300 px-3 py-1.5 bg-white">
                @foreach($items as $item)
                    <option value="{{ $item->id }}">{{ $item->name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="font-semibold block mb-1">Jumlah (Jika tanpa PR)</label>
            <input type="number" step="1" min="1" name="ordered_qty" value="50" class="w-full rounded-lg border border-slate-300 px-3 py-1.5">
        </div>
        <div class="md:col-span-6 flex justify-end">
            <button type="submit" class="px-4 py-2 rounded-xl bg-main hover:bg-main-hover text-slate-900 font-semibold cursor-pointer">Terbitkan Purchase Order</button>
        </div>
    </form>
</div>
@endif

<div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
    <div class="divide-y divide-slate-200">
        @forelse($pos as $po)
            @php $delayed = $po->isDelayed(); @endphp
            <div class="p-5 text-xs space-y-2.5 {{ $delayed ? 'bg-rose-50/40' : '' }}">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="font-mono text-sm font-bold text-slate-900">{{ $po->po_no }}</span>
                        <span class="font-semibold text-slate-800">{{ $po->supplier?->name }}</span>
                        <span class="text-slate-500">→ {{ $po->warehouse?->name }}</span>
                        @if($delayed)
                            <span class="px-2 py-0.5 rounded-full bg-rose-600 text-white text-[10px] font-bold">TERLAMBAT (LEWAT ETA)</span>
                        @endif
                    </div>
                    <div class="flex items-center gap-2">
                        @if($canViewPrices)
                            <span class="font-bold text-slate-900">Total: Rp {{ number_format($po->total_amount, 0, ',', '.') }}</span>
                        @endif
                        <span class="px-2.5 py-0.5 rounded-full font-bold uppercase text-[11px] {{ $po->status === 'fully_received' ? 'bg-emerald-100 text-emerald-800' : ($delayed ? 'bg-rose-100 text-rose-800' : 'bg-indigo-100 text-indigo-800') }}">
                            {{ $po->status }}
                        </span>
                    </div>
                </div>

                <div class="text-slate-500">
                    Tgl Pesan: {{ $po->order_date?->format('d M Y') }} • Estimasi Kedatangan: <strong>{{ $po->expected_date?->format('d M Y') }}</strong>
                    @if($po->purchaseRequisition) • Ref PR: {{ $po->purchaseRequisition->pr_no }} @endif
                </div>

                <div class="space-y-1 text-slate-800">
                    @foreach($po->lines as $line)
                        <div>
                            • <strong>{{ $line->item?->name }}</strong> — Dipesan: <strong>{{ $line->ordered_qty }}</strong>,
                            Diterima: <strong class="text-emerald-700">{{ $line->received_qty }}</strong>,
                            Sisa: <strong class="text-amber-700">{{ $line->remainingQty() }} {{ $line->item?->baseUnit?->name }}</strong>
                        </div>
                    @endforeach
                </div>

                <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
                    <div class="text-slate-500">Catatan Tindak Lanjut: <em>{{ $po->followup_notes ?: 'Belum ada catatan' }}</em></div>
                    <div class="flex flex-wrap items-center gap-2">
                        @if($canProcure && $po->status !== 'fully_received')
                            <form method="POST" action="{{ route('procurement.pos.followup', $po) }}" class="flex gap-1">
                                @csrf
                                <input type="text" name="followup_notes" required placeholder="Catat komunikasi supplier..." class="rounded-lg border border-slate-300 px-2.5 py-1 bg-white">
                                <button type="submit" class="px-2.5 py-1 rounded-lg bg-slate-800 text-white font-semibold cursor-pointer">Simpan</button>
                            </form>
                        @endif
                        @if($po->status !== 'fully_received')
                            <a href="{{ route('receipts.index') }}" class="px-3 py-1 rounded-lg bg-main hover:bg-main-hover text-slate-900 font-semibold">Catat Penerimaan →</a>
                        @endif
                    </div>
                </div>
            </div>
        @empty
            <div class="p-8 text-center text-xs text-slate-400">Belum ada dokumen Purchase Order (PO).</div>
        @endforelse
    </div>
</div>
@endsection
