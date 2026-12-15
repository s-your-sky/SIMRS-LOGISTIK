@extends('layouts.app')

@section('title', 'Mutasi Antar-Gudang')
@section('header', 'Mutasi Stok Antar-Gudang (Inter-Warehouse Transfer)')
@section('subheader', 'Stok berpindah melalui status In-Transit dan baru tersedia di gudang tujuan setelah penerimaan dikonfirmasi (Bab 6.2)')

@section('content')
@php $canManage = auth()->user()?->roleEnum()->canManageWarehouse() ?? false; @endphp

@if($canManage)
<div class="bg-white rounded-2xl border border-slate-200 p-5">
    <h2 class="text-sm font-bold text-slate-900 mb-3">+ Buat &amp; Kirim Mutasi Antar-Gudang</h2>
    <form method="POST" action="{{ route('warehouse.transfers.store') }}" class="grid grid-cols-1 md:grid-cols-6 gap-3 text-xs items-end">
        @csrf
        <div>
            <label class="font-semibold block mb-1">Gudang Asal *</label>
            <select name="source_warehouse_id" required class="w-full rounded-lg border border-slate-300 px-3 py-1.5 bg-white">
                @foreach($warehouses as $wh)
                    <option value="{{ $wh->id }}">{{ $wh->name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="font-semibold block mb-1">Gudang Tujuan *</label>
            <select name="destination_warehouse_id" required class="w-full rounded-lg border border-slate-300 px-3 py-1.5 bg-white">
                @foreach($warehouses->reverse() as $wh)
                    <option value="{{ $wh->id }}">{{ $wh->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="md:col-span-2">
            <label class="font-semibold block mb-1">Barang (Batch dipilih otomatis via FEFO) *</label>
            <select name="item_id" required class="w-full rounded-lg border border-slate-300 px-3 py-1.5 bg-white">
                @foreach($items as $item)
                    <option value="{{ $item->id }}">{{ $item->item_code }} — {{ $item->name }} ({{ $item->baseUnit?->name }})</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="font-semibold block mb-1">Jumlah *</label>
            <input type="number" step="0.01" name="quantity" min="1" value="5" required class="w-full rounded-lg border border-slate-300 px-3 py-1.5">
        </div>
        <div>
            <label class="font-semibold block mb-1">Alasan Mutasi *</label>
            <input type="text" name="reason" required placeholder="Redistribusi stok satelit" class="w-full rounded-lg border border-slate-300 px-3 py-1.5">
        </div>
        <div class="md:col-span-6 flex justify-end">
            <button type="submit" class="px-4 py-2 rounded-xl bg-main hover:bg-main-hover text-slate-900 font-semibold cursor-pointer">Kirim Mutasi Gudang</button>
        </div>
    </form>
</div>
@endif

<div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
    <table class="w-full text-xs text-left">
        <thead class="bg-slate-50 text-slate-600 uppercase text-[11px] border-b border-slate-200">
            <tr>
                <th class="px-4 py-3">No. Mutasi</th>
                <th class="px-4 py-3">Gudang Asal → Tujuan</th>
                <th class="px-4 py-3">Rincian Barang &amp; Batch</th>
                <th class="px-4 py-3">Alasan</th>
                <th class="px-4 py-3 text-center">Status</th>
                <th class="px-4 py-3 text-right">Konfirmasi</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
            @forelse($transfers as $trf)
                <tr class="hover:bg-slate-50">
                    <td class="px-4 py-3 font-mono font-bold">{{ $trf->transfer_no }}</td>
                    <td class="px-4 py-3 font-semibold">{{ $trf->sourceWarehouse?->name }} → {{ $trf->destinationWarehouse?->name }}</td>
                    <td class="px-4 py-3">
                        @foreach($trf->lines as $l)
                            <div>{{ $l->item?->name }}: <strong>{{ $l->quantity }} {{ $l->item?->baseUnit?->name }}</strong> @if($l->batch) (Batch {{ $l->batch->batch_number }}) @endif</div>
                        @endforeach
                    </td>
                    <td class="px-4 py-3 text-slate-600">{{ $trf->reason }}</td>
                    <td class="px-4 py-3 text-center">
                        <span class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold {{ $trf->status === 'received' ? 'bg-emerald-100 text-emerald-800' : 'bg-sky-100 text-sky-800' }}">
                            {{ strtoupper($trf->status) }}
                        </span>
                    </td>
                    <td class="px-4 py-3 text-right">
                        @if($trf->status === 'in_transit' && $canManage)
                            <form method="POST" action="{{ route('warehouse.transfers.receive', $trf) }}">
                                @csrf
                                <button type="submit" class="px-3 py-1 rounded-lg bg-emerald-600 text-white font-semibold cursor-pointer">Konfirmasi Terima</button>
                            </form>
                        @else
                            <span class="text-slate-400">{{ $trf->received_at?->format('d M H:i') ?: '-' }}</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="6" class="px-4 py-8 text-center text-slate-400">Belum ada transaksi mutasi antar-gudang.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection
