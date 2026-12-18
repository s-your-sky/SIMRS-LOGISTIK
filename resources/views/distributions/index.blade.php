@extends('layouts.app')

@section('title', 'Picking FEFO & Distribusi')
@section('header', 'Picking List FEFO, Pengeluaran Gudang & Konfirmasi Penerimaan Unit')
@section('subheader', 'Sistem menyarankan batch dengan tanggal kedaluwarsa terdekat (FEFO), memblokir batch expired, dan menjaga stok In-Transit hingga dikonfirmasi unit (Bab 6.1)')

@section('content')
@php
    /** @var \App\Models\User|null $user */
    $user = auth()->user();
    $canWarehouse = $user?->roleEnum()->canManageWarehouse() ?? false;
    $canOperateUnit = $user?->roleEnum()->canOperateUnit() ?? false;
@endphp

<!-- Bagian 1: Antrean Picking & Pengeluaran dari Permintaan Disetujui -->
<div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
    <div class="px-5 py-4 border-b border-slate-200">
        <h2 class="text-sm font-bold text-slate-900">1. Antrean Picking List &amp; Saran Batch FEFO (Permintaan Disetujui)</h2>
        <p class="text-xs text-slate-500">Mendukung pemenuhan parsial (LG-008). Jika petugas memilih batch selain saran FEFO, alasan wajib diisi.</p>
    </div>

    <div class="divide-y divide-slate-200">
        @forelse($approvedRequisitions as $req)
            <div class="p-5 space-y-3">
                <div class="flex items-center justify-between text-xs">
                    <div>
                        <span class="font-mono font-bold text-slate-900">{{ $req->requisition_no }}</span>
                        <span class="ml-2 font-semibold text-indigo-700">{{ $req->warehouse?->name }} → {{ $req->requestingUnit?->unit_name }}</span>
                    </div>
                    <span class="px-2.5 py-0.5 rounded-full bg-amber-100 text-amber-800 font-semibold text-[11px] uppercase">{{ $req->status }}</span>
                </div>

                @foreach($req->lines as $line)
                    @if($line->remainingQty() > 0)
                        @php
                            $suggestions = $fefoSuggestions[$line->id] ?? [];
                            $topFefo = $suggestions[0] ?? null;
                            $allBatches = $availableBatchesByWarehouseItem["{$req->warehouse_id}:{$line->item_id}"] ?? collect();
                        @endphp
                        <div class="rounded-xl bg-slate-50 border border-slate-200 p-3.5 text-xs space-y-2">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <span class="font-bold text-slate-900">{{ $line->item?->name }}</span>
                                    <span class="text-slate-500 ml-1">(Sisa belum dipenuhi: <strong>{{ $line->remainingQty() }} {{ $line->item?->baseUnit?->name }}</strong> • Dialokasikan: {{ $line->allocated_qty }})</span>
                                </div>
                                @if($topFefo)
                                    <span class="px-2.5 py-0.5 rounded-lg bg-main-soft text-main-dark font-semibold">
                                        Saran FEFO: Batch {{ $topFefo['batch_number'] ?? 'NON-BATCH' }}
                                        @if($topFefo['expiry_date']) (Exp: {{ $topFefo['expiry_date'] }} • {{ $topFefo['days_left'] }} hr) @endif
                                        — Tersedia: {{ $topFefo['available_qty'] }}
                                    </span>
                                @else
                                    <span class="px-2.5 py-0.5 rounded-lg bg-rose-100 text-rose-800 font-semibold">Stok layak gudang tidak mencukupi</span>
                                @endif
                            </div>

                            @if($canWarehouse && $allBatches->isNotEmpty())
                                <form method="POST" action="{{ route('distributions.pick-dispatch', $req) }}" class="grid grid-cols-1 md:grid-cols-5 gap-2 items-end pt-1">
                                    @csrf
                                    <input type="hidden" name="requisition_line_id" value="{{ $line->id }}">
                                    <div class="md:col-span-2">
                                        <label class="text-[11px] font-semibold text-slate-600 block mb-0.5">Pilih Batch (Default FEFO)</label>
                                        <select name="batch_id" class="w-full rounded-lg border border-slate-300 px-2.5 py-1.5 bg-white">
                                            @foreach($allBatches as $bal)
                                                @if($bal->batch_id)
                                                    <option value="{{ $bal->batch_id }}" @selected($topFefo && $topFefo['batch_id'] === $bal->batch_id)>
                                                        Batch {{ $bal->batch?->batch_number }}
                                                        (Exp: {{ $bal->batch?->expiry_date?->format('Y-m-d') ?? '-' }}
                                                        @if($bal->batch?->isExpired()) — EXPIRED [DIBLOKIR] @endif
                                                        • Fisik: {{ $bal->physical_qty }})
                                                    </option>
                                                @endif
                                            @endforeach
                                        </select>
                                    </div>
                                    <div>
                                        <label class="text-[11px] font-semibold text-slate-600 block mb-0.5">Jumlah Kirim</label>
                                        <input type="number" step="1" min="1" name="quantity_sent" value="{{ (int) ($topFefo['suggested_qty'] ?? $line->remainingQty()) }}" required class="w-full rounded-lg border border-slate-300 px-2.5 py-1.5 bg-white">
                                    </div>
                                    <div>
                                        <label class="text-[11px] font-semibold text-slate-600 block mb-0.5">Alasan Override FEFO</label>
                                        <input type="text" name="fefo_override_reason" placeholder="Isi jika beda batch..." class="w-full rounded-lg border border-slate-300 px-2.5 py-1.5 bg-white">
                                    </div>
                                    <button type="submit" class="px-3.5 py-1.5 rounded-lg bg-main text-slate-900 font-semibold hover:bg-main-hover cursor-pointer">
                                        Picking &amp; Kirim Unit
                                    </button>
                                </form>
                            @endif
                        </div>
                    @endif
                @endforeach
            </div>
        @empty
            <div class="p-6 text-center text-xs text-slate-400">Tidak ada permintaan disetujui yang menunggu picking saat ini.</div>
        @endforelse
    </div>
</div>

<!-- Bagian 2: Pengiriman In-Transit & Konfirmasi Penerimaan oleh Unit -->
<div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
    <div class="px-5 py-4 border-b border-slate-200">
        <h2 class="text-sm font-bold text-slate-900">2. Daftar Pengiriman / Distribusi &amp; Konfirmasi Penerimaan Unit</h2>
        <p class="text-xs text-slate-500">Stok gudang sudah berkurang saat dikirim, dan stok unit bertambah saat dikonfirmasi diterima oleh unit (LG-009).</p>
    </div>

    <div class="divide-y divide-slate-200">
        @forelse($deliveries as $dlv)
            <div class="p-5 space-y-2.5 text-xs">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <span class="font-mono font-bold text-sm text-slate-900">{{ $dlv->delivery_no }}</span>
                        <span class="text-slate-500 ml-2">Ref: {{ $dlv->requisition?->requisition_no ?? '-' }} • {{ $dlv->warehouse?->name }} → <strong>{{ $dlv->hospitalUnit?->unit_name }}</strong></span>
                    </div>
                    <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold uppercase
                        {{ $dlv->status === 'completed' ? 'bg-emerald-100 text-emerald-800' : ($dlv->status === 'exception' ? 'bg-rose-100 text-rose-800' : 'bg-sky-100 text-sky-800') }}">
                        {{ $dlv->status }}
                    </span>
                </div>

                @if($dlv->status === 'in_transit' && $canOperateUnit && $user?->canAccessUnit((int) $dlv->hospital_unit_id))
                    <form method="POST" action="{{ route('distributions.confirm', $dlv) }}" class="rounded-xl bg-sky-50/70 border border-sky-200 p-3.5 space-y-2">
                        @csrf
                        @foreach($dlv->lines as $dLine)
                            <div class="grid grid-cols-1 md:grid-cols-4 gap-2 items-center">
                                <div class="font-semibold text-slate-900">
                                    {{ $dLine->item?->name }} @if($dLine->batch) <span class="font-mono text-slate-500">(Batch {{ $dLine->batch->batch_number }})</span> @endif
                                </div>
                                <div>Dikirim Gudang: <strong>{{ $dLine->quantity_sent }} {{ $dLine->item?->baseUnit?->name }}</strong></div>
                                <div>
                                    <label class="text-[11px] text-slate-600 mr-1">Diterima Fisik:</label>
                                    <input type="number" step="1" min="0" max="{{ (int) $dLine->quantity_sent }}" name="received_qty[{{ $dLine->id }}]" value="{{ (int) $dLine->quantity_sent }}" class="w-24 rounded-lg border border-slate-300 px-2 py-1 bg-white">
                                </div>
                                <input type="text" name="discrepancy_notes[{{ $dLine->id }}]" placeholder="Catatan jika selisih..." class="rounded-lg border border-slate-300 px-2.5 py-1 bg-white">
                            </div>
                        @endforeach
                        <div class="flex justify-end pt-1">
                            <button type="submit" class="px-4 py-1.5 rounded-lg bg-emerald-600 text-white font-semibold cursor-pointer">✓ Konfirmasi Penerimaan Unit</button>
                        </div>
                    </form>
                @else
                    <div class="text-slate-600">
                        @foreach($dlv->lines as $dLine)
                            <div>
                                • {{ $dLine->item?->name }} @if($dLine->batch) [Batch {{ $dLine->batch->batch_number }}] @endif —
                                Dikirim: <strong>{{ $dLine->quantity_sent }}</strong>,
                                Diterima Unit: <strong>{{ $dLine->quantity_received }}</strong>
                                @if($dLine->discrepancy_qty > 0)
                                    <span class="text-rose-600 font-semibold">(Selisih: {{ $dLine->discrepancy_qty }} — {{ $dLine->discrepancy_notes }})</span>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        @empty
            <div class="p-8 text-center text-xs text-slate-400">Belum ada dokumen pengiriman / distribusi.</div>
        @endforelse
    </div>
</div>
@endsection
