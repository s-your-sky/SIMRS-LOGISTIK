@extends('layouts.app')

@section('title', 'Purchase Requisition (PR)')
@section('header', 'Pengajuan Pembelian — Purchase Requisition (PR)')
@section('subheader', 'Daftar usulan pembelian manual maupun rekomendasi Smart Inventory beserta persetujuan Kepala Logistik (Bab 5.6.B)')

@section('content')
@php
    $canProcure = auth()->user()?->roleEnum()->canManageProcurement() ?? false;
    $canApprove = auth()->user()?->roleEnum()->canApproveProcurement() ?? false;
    $canViewPrices = auth()->user()?->roleEnum()->canViewPrices() ?? false;
@endphp

@if($canProcure)
<details class="bg-white rounded-2xl border border-slate-200 p-5">
    <summary class="text-sm font-bold text-main-dark cursor-pointer">+ Buat Purchase Requisition (PR) Manual</summary>
    <form method="POST" action="{{ route('procurement.prs.store') }}" class="mt-4 grid grid-cols-1 md:grid-cols-6 gap-3 text-xs items-end">
        @csrf
        <div>
            <label class="font-semibold block mb-1">Gudang Tujuan *</label>
            <select name="warehouse_id" required class="w-full rounded-lg border border-slate-300 px-3 py-1.5 bg-white">
                @foreach($warehouses as $wh)
                    <option value="{{ $wh->id }}">{{ $wh->name }}</option>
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
            <label class="font-semibold block mb-1">Jumlah Usulan *</label>
            <input type="number" step="0.01" min="1" name="requested_qty" value="50" required class="w-full rounded-lg border border-slate-300 px-3 py-1.5">
        </div>
        <div>
            <label class="font-semibold block mb-1">Prioritas</label>
            <select name="priority" class="w-full rounded-lg border border-slate-300 px-3 py-1.5 bg-white">
                <option value="normal">Normal</option>
                <option value="high">Tinggi</option>
                <option value="urgent">Darurat</option>
            </select>
        </div>
        <div>
            <label class="font-semibold block mb-1">Alasan Pengadaan *</label>
            <input type="text" name="reason" required placeholder="Pemenuhan ROP bulanan" class="w-full rounded-lg border border-slate-300 px-3 py-1.5">
        </div>
        <div class="md:col-span-6 flex justify-end">
            <button type="submit" class="px-4 py-2 rounded-xl bg-main hover:bg-main-hover text-slate-900 font-semibold cursor-pointer">Simpan &amp; Ajukan PR</button>
        </div>
    </form>
</details>
@endif

<div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
    <div class="divide-y divide-slate-200">
        @forelse($prs as $pr)
            <div class="p-5 text-xs space-y-2.5">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex items-center gap-2">
                        <span class="font-mono text-sm font-bold text-slate-900">{{ $pr->pr_no }}</span>
                        <span class="px-2 py-0.5 rounded bg-slate-100 font-semibold">{{ $pr->warehouse?->name }}</span>
                        @if($pr->is_auto_recommended)
                            <span class="px-2 py-0.5 rounded bg-main-soft text-main-dark font-bold text-[10px]">SMART RECOMMENDATION</span>
                        @endif
                    </div>
                    <div class="flex items-center gap-2">
                        @if($canViewPrices)
                            <span class="font-bold text-slate-800">Est: Rp {{ number_format($pr->total_estimated_amount, 0, ',', '.') }}</span>
                        @endif
                        <span class="px-2.5 py-0.5 rounded-full font-bold uppercase text-[11px] {{ in_array($pr->status, ['approved', 'converted_to_po']) ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">
                            {{ $pr->status }}
                        </span>
                    </div>
                </div>
                <p class="text-slate-600">{{ $pr->reason }}</p>
                <div class="text-slate-700 space-y-1">
                    @foreach($pr->lines as $line)
                        <div>• <strong>{{ $line->item?->name }}</strong>: Diusulkan <strong>{{ $line->requested_qty }} {{ $line->item?->baseUnit?->name }}</strong> (Stok saat PR: {{ $line->current_available_qty }}, Rekomendasi Sistem: {{ $line->recommended_qty }})</div>
                    @endforeach
                </div>
                <div class="flex flex-wrap items-center justify-between pt-1">
                    <span class="text-[11px] text-slate-400">Pengusul: {{ $pr->requester?->name }} • {{ $pr->request_date?->format('d M Y') }}</span>
                    <div class="flex gap-2">
                        @if($pr->status === 'submitted' && $canApprove)
                            <form method="POST" action="{{ route('procurement.prs.approve', $pr) }}" class="flex gap-1.5">
                                @csrf
                                <button type="submit" name="decision" value="approved" class="px-3 py-1.5 rounded-lg bg-emerald-600 text-white font-semibold cursor-pointer">Setujui PR</button>
                                <button type="submit" name="decision" value="rejected" class="px-3 py-1.5 rounded-lg bg-rose-600 text-white font-semibold cursor-pointer">Tolak</button>
                            </form>
                        @endif
                        @if($pr->status === 'approved' && $canProcure)
                            <a href="{{ route('procurement.pos') }}" class="px-3 py-1.5 rounded-lg bg-indigo-600 text-white font-semibold">Terbitkan PO →</a>
                        @endif
                    </div>
                </div>
            </div>
        @empty
            <div class="p-8 text-center text-xs text-slate-400">Belum ada dokumen Purchase Requisition (PR).</div>
        @endforelse
    </div>
</div>
@endsection
