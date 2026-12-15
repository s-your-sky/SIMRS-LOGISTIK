@extends('layouts.app')

@section('title', 'Parameter Persediaan')
@section('header', 'Parameter Persediaan: Min/Max, Safety Stock, Lead Time & ROP')
@section('subheader', 'Konfigurasi per barang dan lokasi (Gudang maupun Unit Pelayanan) dengan rumus ROP = (Penggunaan Harian × Lead Time) + Safety Stock')

@section('content')
@php $canManage = auth()->user()?->roleEnum()->canManageMasters() ?? false; @endphp

@if($canManage)
<div class="bg-white rounded-2xl border border-slate-200 p-5">
    <h2 class="text-sm font-bold text-slate-900 mb-3">Atur / Perbarui Parameter Barang per Lokasi</h2>
    <form method="POST" action="{{ route('master.parameters.store') }}" class="grid grid-cols-1 md:grid-cols-5 gap-3 text-xs">
        @csrf
        <div class="md:col-span-2">
            <label class="font-semibold block mb-1">Barang *</label>
            <select name="item_id" required class="w-full rounded-lg border border-slate-300 px-3 py-1.5 bg-white">
                @foreach($items as $item)
                    <option value="{{ $item->id }}">{{ $item->item_code }} — {{ $item->name }} ({{ $item->baseUnit?->name }})</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="font-semibold block mb-1">Tipe Lokasi *</label>
            <select name="location_type" id="param_loc_type" onchange="toggleParamLocations(this.value)" class="w-full rounded-lg border border-slate-300 px-3 py-1.5 bg-white">
                <option value="warehouse">Gudang</option>
                <option value="unit">Unit Pelayanan</option>
            </select>
        </div>
        <div class="md:col-span-2">
            <label class="font-semibold block mb-1">Pilih Gudang / Unit *</label>
            <select name="location_id" id="param_loc_id" class="w-full rounded-lg border border-slate-300 px-3 py-1.5 bg-white">
                @foreach($warehouses as $wh)
                    <option value="{{ $wh->id }}" data-type="warehouse">[Gudang] {{ $wh->name }}</option>
                @endforeach
                @foreach($units as $u)
                    <option value="{{ $u->id }}" data-type="unit">[Unit] {{ $u->unit_name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="font-semibold block mb-1">Min Stock *</label>
            <input type="number" step="0.01" name="min_stock" value="10" required class="w-full rounded-lg border border-slate-300 px-3 py-1.5">
        </div>
        <div>
            <label class="font-semibold block mb-1">Max / Target Stock *</label>
            <input type="number" step="0.01" name="max_stock" value="100" required class="w-full rounded-lg border border-slate-300 px-3 py-1.5">
        </div>
        <div>
            <label class="font-semibold block mb-1">Safety Stock *</label>
            <input type="number" step="0.01" name="safety_stock" value="10" required class="w-full rounded-lg border border-slate-300 px-3 py-1.5">
        </div>
        <div>
            <label class="font-semibold block mb-1">Lead Time (Hari) *</label>
            <input type="number" name="lead_time_days" value="4" required class="w-full rounded-lg border border-slate-300 px-3 py-1.5">
        </div>
        <div>
            <label class="font-semibold block mb-1">Rata-Rata Pakai / Hari *</label>
            <input type="number" step="0.01" name="daily_usage_rate" value="5" required class="w-full rounded-lg border border-slate-300 px-3 py-1.5">
        </div>
        <div>
            <label class="font-semibold block mb-1">Sumber Hitung Pakai</label>
            <select name="usage_source" class="w-full rounded-lg border border-slate-300 px-3 py-1.5 bg-white">
                <option value="manual">Parameter Manual</option>
                <option value="distribution">Distribusi Gudang</option>
                <option value="consumption">Konsumsi Aktual Unit</option>
            </select>
        </div>
        <div>
            <label class="font-semibold block mb-1">Override ROP (Opsional)</label>
            <input type="number" step="0.01" name="reorder_point" placeholder="Otomatis dihitung" class="w-full rounded-lg border border-slate-300 px-3 py-1.5">
        </div>
        <div class="md:col-span-3 flex items-end justify-end">
            <button type="submit" class="px-4 py-2 rounded-xl bg-main hover:bg-main-hover text-slate-900 font-semibold cursor-pointer">Simpan &amp; Hitung ROP</button>
        </div>
    </form>
</div>
@endif

<div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
    <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between">
        <h2 class="text-sm font-bold text-slate-900">Tabel Parameter Persediaan Aktif</h2>
        <div class="flex gap-2 text-xs">
            <a href="{{ route('master.parameters') }}" class="px-3 py-1 rounded-lg border {{ $selectedLocationType === '' ? 'bg-slate-900 text-white' : 'bg-white text-slate-700' }}">Semua</a>
            <a href="{{ route('master.parameters', ['location_type' => 'warehouse']) }}" class="px-3 py-1 rounded-lg border {{ $selectedLocationType === 'warehouse' ? 'bg-slate-900 text-white' : 'bg-white text-slate-700' }}">Gudang</a>
            <a href="{{ route('master.parameters', ['location_type' => 'unit']) }}" class="px-3 py-1 rounded-lg border {{ $selectedLocationType === 'unit' ? 'bg-slate-900 text-white' : 'bg-white text-slate-700' }}">Unit RS</a>
        </div>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full text-xs text-left">
            <thead class="bg-slate-50 text-slate-600 uppercase text-[11px] border-b border-slate-200">
                <tr>
                    <th class="px-4 py-3">Lokasi</th>
                    <th class="px-4 py-3">Barang</th>
                    <th class="px-4 py-3 text-right">Pakai/Hari</th>
                    <th class="px-4 py-3 text-right">Lead Time</th>
                    <th class="px-4 py-3 text-right">Safety Stock</th>
                    <th class="px-4 py-3 text-right">Min Stock</th>
                    <th class="px-4 py-3 text-right">ROP</th>
                    <th class="px-4 py-3 text-right">Max / Target</th>
                    <th class="px-4 py-3">Sumber</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach($parameters as $p)
                    @php
                        $locName = $p->location_type === 'warehouse'
                            ? ($warehouses[$p->location_id]->name ?? 'Gudang #'.$p->location_id)
                            : ($units[$p->location_id]->unit_name ?? 'Unit #'.$p->location_id);
                    @endphp
                    <tr class="hover:bg-slate-50">
                        <td class="px-4 py-3">
                            <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase {{ $p->location_type === 'warehouse' ? 'bg-indigo-50 text-indigo-700' : 'bg-main-soft text-main-dark' }}">{{ $p->location_type }}</span>
                            <span class="font-semibold text-slate-900 ml-1">{{ $locName }}</span>
                        </td>
                        <td class="px-4 py-3 font-medium text-slate-900">{{ $p->item?->name }} <span class="text-slate-400">({{ $p->item?->baseUnit?->name }})</span></td>
                        <td class="px-4 py-3 text-right">{{ $p->daily_usage_rate }}</td>
                        <td class="px-4 py-3 text-right">{{ $p->lead_time_days }} hr</td>
                        <td class="px-4 py-3 text-right">{{ $p->safety_stock }}</td>
                        <td class="px-4 py-3 text-right">{{ $p->min_stock }}</td>
                        <td class="px-4 py-3 text-right font-bold text-amber-700">{{ $p->reorder_point }}</td>
                        <td class="px-4 py-3 text-right font-semibold text-main-dark">{{ $p->target_stock ?: $p->max_stock }}</td>
                        <td class="px-4 py-3 text-slate-500">{{ $p->usage_source }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>

<script>
function toggleParamLocations(type) {
    const select = document.getElementById('param_loc_id');
    let firstVisible = null;
    Array.from(select.options).forEach(opt => {
        const match = opt.dataset.type === type;
        opt.hidden = !match;
        if (match && !firstVisible) firstVisible = opt.value;
    });
    if (firstVisible) select.value = firstVisible;
}
document.addEventListener('DOMContentLoaded', () => {
    const el = document.getElementById('param_loc_type');
    if (el) toggleParamLocations(el.value);
});
</script>
@endsection
