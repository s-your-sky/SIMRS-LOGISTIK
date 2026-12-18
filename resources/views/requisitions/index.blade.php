@extends('layouts.app')

@section('title', 'Permintaan Barang Unit')
@section('header', 'Permintaan Barang dari Unit Pelayanan & Alur Persetujuan')
@section('subheader', 'Mendukung permintaan reguler/mendesak/replenishment, persetujuan berjenjang, alokasi stok, dan pemenuhan parsial (Bab 5.5)')

@section('content')
@php
    /** @var \App\Models\User|null $user */
    $user = auth()->user();
    $canOperateUnit = $user?->roleEnum()->canOperateUnit() ?? false;
    $canApprove = $user?->roleEnum()->canApproveRequisition() ?? false;
    $isUnitLocked = ($user?->hospital_unit_id !== null) && ! ($user?->can_access_all_locations ?? false);
    $canSeeWarehouse = ($user?->can_access_all_locations ?? false) || ($user?->roleEnum()->canManageWarehouse() ?? false);
@endphp

@if($canOperateUnit)
<div class="bg-white rounded-2xl border border-slate-200 p-5">
    <h2 class="text-sm font-bold text-slate-900 mb-3">+ Ajukan Permintaan Barang Unit</h2>
    <form method="POST" action="{{ route('requisitions.store') }}" class="grid grid-cols-1 md:grid-cols-6 gap-3 text-xs items-end">
        @csrf
        <div>
            <label class="font-semibold block mb-1">Unit Pemohon *</label>
            @if($isUnitLocked)
                <input type="hidden" name="requesting_unit_id" value="{{ $user->hospital_unit_id }}">
                <div class="w-full rounded-lg border border-slate-200 bg-slate-100 px-3 py-1.5 font-bold text-slate-700 truncate">
                    {{ $user->hospitalUnit?->unit_name ?? 'Unit Terkunci' }}
                </div>
            @else
                <select name="requesting_unit_id" required class="w-full rounded-lg border border-slate-300 px-3 py-1.5 bg-white">
                    @foreach($units as $u)
                        <option value="{{ $u->id }}" @selected($user?->hospital_unit_id === $u->id)>{{ $u->unit_name }}</option>
                    @endforeach
                </select>
            @endif
        </div>
        @if($canSeeWarehouse)
            <div>
                <label class="font-semibold block mb-1">Gudang Tujuan *</label>
                <select name="warehouse_id" required class="w-full rounded-lg border border-slate-300 px-3 py-1.5 bg-white">
                    @foreach($warehouses as $wh)
                        <option value="{{ $wh->id }}">{{ $wh->name }}</option>
                    @endforeach
                </select>
            </div>
        @endif
        <div class="md:col-span-2">
            <label class="font-semibold block mb-1">Barang *</label>
            <select name="item_id" required class="w-full rounded-lg border border-slate-300 px-3 py-1.5 bg-white">
                @foreach($items as $item)
                    <option value="{{ $item->id }}">{{ $item->item_code }} — {{ $item->name }} ({{ $item->baseUnit?->name }})</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="font-semibold block mb-1">Jumlah Diminta *</label>
            <input type="number" step="1" min="1" name="requested_qty" value="10" required class="w-full rounded-lg border border-slate-300 px-3 py-1.5">
        </div>
        <div>
            <label class="font-semibold block mb-1">Urgensi *</label>
            <select name="urgency" class="w-full rounded-lg border border-slate-300 px-3 py-1.5 bg-white">
                <option value="normal">Normal</option>
                <option value="high">Tinggi / Segera</option>
                <option value="emergency">Mendesak / Darurat</option>
            </select>
        </div>
        <div class="md:col-span-4">
            <label class="font-semibold block mb-1">Alasan / Keterangan (Wajib untuk permintaan mendesak)</label>
            <input type="text" name="reason" placeholder="Kebutuhan pelayanan pasien / pengisian stok ruang tindakan" class="w-full rounded-lg border border-slate-300 px-3 py-1.5">
        </div>
        <div class="md:col-span-2 flex gap-2 justify-end">
            <button type="submit" name="submit_mode" value="draft" class="px-3.5 py-2 rounded-xl border border-slate-300 font-semibold text-slate-700 cursor-pointer">Simpan Draft</button>
            <button type="submit" name="submit_mode" value="submit" class="px-4 py-2 rounded-xl bg-main hover:bg-main-hover text-slate-900 font-semibold cursor-pointer">Kirim Persetujuan</button>
        </div>
    </form>
</div>
@endif

<!-- Daftar & Persetujuan Permintaan -->
<div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
    <div class="px-5 py-4 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2">
        <h2 class="text-sm font-bold text-slate-900">Antrean &amp; Riwayat Permintaan Unit</h2>
        <div class="flex flex-wrap gap-1.5 text-xs">
            @foreach(['' => 'Semua', 'waiting_approval' => 'Menunggu Approval', 'approved' => 'Disetujui', 'partially_fulfilled' => 'Parsial', 'completed' => 'Selesai'] as $key => $lbl)
                <a href="{{ route('requisitions.index', $key ? ['status' => $key] : []) }}"
                   class="px-3 py-1 rounded-lg border {{ $selectedStatus === $key ? 'bg-slate-900 text-white' : 'bg-white text-slate-700' }}">{{ $lbl }}</a>
            @endforeach
        </div>
    </div>

    <div class="divide-y divide-slate-200">
        @forelse($requisitions as $req)
            <div class="p-5 space-y-3 hover:bg-slate-50/60">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="font-mono text-sm font-bold text-slate-900">{{ $req->requisition_no }}</span>
                        <span class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-indigo-50 text-indigo-800">
                            {{ $req->requestingUnit?->unit_name }}@if($canSeeWarehouse) → {{ $req->warehouse?->name }}@endif
                        </span>
                        @if($req->urgency !== 'normal')
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase bg-rose-100 text-rose-700">{{ $req->urgency }}</span>
                        @endif
                        @if($req->is_auto_generated)
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-main-soft text-main-dark">AUTO-REPLENISH</span>
                        @endif
                    </div>
                    <div class="flex items-center gap-2 text-xs">
                        <span class="px-2.5 py-1 rounded-full font-bold uppercase text-[11px]
                            {{ in_array($req->status, ['completed', 'fulfilled']) ? 'bg-emerald-100 text-emerald-800' : (in_array($req->status, ['rejected', 'cancelled']) ? 'bg-rose-100 text-rose-800' : 'bg-amber-100 text-amber-800') }}">
                            {{ $req->status }}
                        </span>
                        <span class="text-slate-400">{{ $req->request_date?->format('d M Y H:i') }}</span>
                    </div>
                </div>

                @if($req->reason)
                    <p class="text-xs text-slate-600"><strong>Keterangan:</strong> {{ $req->reason }}</p>
                @endif

                <!-- Rincian Barang Diminta + Ketersediaan Gudang / Alternatif Skenario D -->
                <div class="overflow-x-auto">
                    <table class="w-full text-xs border border-slate-200 rounded-xl overflow-hidden">
                        <thead class="bg-slate-100 text-slate-600">
                            <tr>
                                <th class="px-3 py-2 text-left">Barang</th>
                                <th class="px-3 py-2 text-right">Diminta</th>
                                <th class="px-3 py-2 text-right">Disetujui</th>
                                <th class="px-3 py-2 text-right">Dialokasikan</th>
                                <th class="px-3 py-2 text-right">Dikirim</th>
                                <th class="px-3 py-2 text-right">Diterima Unit</th>
                                <th class="px-3 py-2 text-left">Ketersediaan Gudang &amp; Saran</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 bg-white">
                            @foreach($req->lines as $line)
                                @php
                                    $availInfo = $availabilityMap["{$req->warehouse_id}:{$line->item_id}"] ?? ['available_qty' => 0, 'surplus' => null];
                                    $needRemaining = $line->remainingQty();
                                @endphp
                                <tr>
                                    <td class="px-3 py-2 font-semibold text-slate-900">{{ $line->item?->name }} ({{ $line->item?->baseUnit?->name }})</td>
                                    <td class="px-3 py-2 text-right">{{ $line->requested_qty }}</td>
                                    <td class="px-3 py-2 text-right font-semibold">{{ $line->approved_qty ?? '-' }}</td>
                                    <td class="px-3 py-2 text-right text-amber-700">{{ $line->allocated_qty }}</td>
                                    <td class="px-3 py-2 text-right text-indigo-700 font-semibold">{{ $line->fulfilled_qty }}</td>
                                    <td class="px-3 py-2 text-right text-emerald-700 font-bold">{{ $line->received_qty }}</td>
                                    <td class="px-3 py-2">
                                        <span>Stok bebas gudang: <strong>{{ $availInfo['available_qty'] }}</strong></span>
                                        @if($needRemaining > ($availInfo['available_qty'] + $line->allocated_qty))
                                            @if($availInfo['surplus'])
                                                <span class="ml-1 text-indigo-700 font-semibold">• Saran Redistribusi: {{ $availInfo['surplus']['warehouse_name'] }} (surplus {{ $availInfo['surplus']['surplus_qty'] }})</span>
                                            @else
                                                <a href="{{ route('procurement.planning') }}" class="ml-1 text-rose-600 font-semibold underline">• Stok kurang: Usulkan PR Pengadaan →</a>
                                            @endif
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <!-- Action Controls -->
                <div class="flex flex-wrap items-center justify-between gap-3 pt-1 text-xs">
                    <div class="text-[11px] text-slate-500">
                        Pemohon: <strong>{{ $req->requester?->name ?? 'Sistem' }}</strong>
                        @if($req->approver) • Disetujui/Ditinjau oleh: <strong>{{ $req->approver->name }}</strong> ({{ $req->approved_at?->format('d M H:i') }}) @endif
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        @if(in_array($req->status, ['draft', 'revision_requested']) && $canOperateUnit)
                            <form method="POST" action="{{ route('requisitions.submit', $req) }}">
                                @csrf
                                <button type="submit" class="px-3 py-1.5 rounded-lg bg-indigo-600 text-white font-semibold cursor-pointer">Kirim Persetujuan</button>
                            </form>
                        @endif

                        @if(in_array($req->status, ['submitted', 'waiting_approval']) && $canApprove)
                            <form method="POST" action="{{ route('requisitions.decide', $req) }}" class="flex flex-wrap items-center gap-1.5">
                                @csrf
                                @foreach($req->lines as $l)
                                    <input type="number" step="1" min="0" name="approved_qty[{{ $l->id }}]" value="{{ (int) $l->requested_qty }}" title="Jml Disetujui {{ $l->item?->name }}" class="w-20 rounded-lg border border-slate-300 px-2 py-1 text-right">
                                @endforeach
                                <input type="text" name="notes" placeholder="Catatan persetujuan..." class="rounded-lg border border-slate-300 px-2.5 py-1">
                                <button type="submit" name="decision" value="approved" class="px-3 py-1.5 rounded-lg bg-emerald-600 text-white font-semibold cursor-pointer">Setujui</button>
                                <button type="submit" name="decision" value="revision_requested" class="px-2.5 py-1.5 rounded-lg bg-amber-500 text-white font-semibold cursor-pointer">Revisi</button>
                                <button type="submit" name="decision" value="rejected" class="px-2.5 py-1.5 rounded-lg bg-rose-600 text-white font-semibold cursor-pointer">Tolak</button>
                            </form>
                        @endif

                        @if(in_array($req->status, ['approved', 'partially_fulfilled']))
                            <a href="{{ route('distributions.index') }}" class="px-3 py-1.5 rounded-lg bg-main hover:bg-main-hover text-slate-900 font-semibold">Proses Picking &amp; Kirim →</a>
                        @endif

                        @if(!in_array($req->status, ['completed', 'cancelled', 'rejected']) && ($canApprove || $canOperateUnit))
                            <form method="POST" action="{{ route('requisitions.cancel', $req) }}">
                                @csrf
                                <button type="submit" class="px-2.5 py-1.5 rounded-lg border border-rose-200 text-rose-700 hover:bg-rose-50 font-medium cursor-pointer">Batalkan</button>
                            </form>
                        @endif
                    </div>
                </div>
            </div>
        @empty
            <div class="p-8 text-center text-xs text-slate-400">Belum ada dokumen permintaan barang unit.</div>
        @endforelse
    </div>
</div>
@endsection
