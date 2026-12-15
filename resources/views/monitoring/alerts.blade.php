@extends('layouts.app')

@section('title', 'Decision Support Alerts')
@section('header', 'Sistem Notifikasi & Decision Support Alerts')
@section('subheader', 'Setiap alert menyertakan konteks parameter aktual, estimasi risiko, rekomendasi tindakan, dan alur tindak lanjut New → Acknowledged → In Progress → Resolved (Bab 8)')

@section('content')
<div class="bg-white rounded-2xl border border-slate-200 p-4 flex flex-wrap items-center justify-between gap-3">
    <form method="GET" action="{{ route('monitoring.alerts') }}" class="flex flex-wrap items-center gap-2 text-xs">
        <select name="status" class="rounded-lg border border-slate-300 px-3 py-1.5 bg-white">
            <option value="active" @selected($selectedStatus === 'active')>Alert Aktif (Belum Selesai)</option>
            <option value="new" @selected($selectedStatus === 'new')>New</option>
            <option value="acknowledged" @selected($selectedStatus === 'acknowledged')>Acknowledged</option>
            <option value="in_progress" @selected($selectedStatus === 'in_progress')>In Progress</option>
            <option value="resolved" @selected($selectedStatus === 'resolved')>Resolved (Selesai)</option>
            <option value="all" @selected($selectedStatus === 'all')>Semua Riwayat</option>
        </select>
        <select name="alert_type" class="rounded-lg border border-slate-300 px-3 py-1.5 bg-white">
            <option value="">Semua Jenis Alert</option>
            @foreach(['low_stock' => 'Low Stock / ROP', 'critical_stock' => 'Critical Stock', 'out_of_stock' => 'Out of Stock', 'unit_stock_alert' => 'Unit Stock Alert', 'expiry_warning' => 'Expiry Warning', 'expired_item' => 'Expired Item', 'delayed_po' => 'Delayed PO', 'pending_request' => 'Pending Request SLA', 'stock_discrepancy' => 'Stock Opname Discrepancy', 'unconfirmed_delivery' => 'Unconfirmed Delivery'] as $k => $v)
                <option value="{{ $k }}" @selected($selectedType === $k)>{{ $v }}</option>
            @endforeach
        </select>
        <select name="priority" class="rounded-lg border border-slate-300 px-3 py-1.5 bg-white">
            <option value="">Semua Prioritas</option>
            <option value="critical" @selected($selectedPriority === 'critical')>Kritis</option>
            <option value="warning" @selected($selectedPriority === 'warning')>Peringatan</option>
            <option value="attention" @selected($selectedPriority === 'attention')>Perhatian</option>
        </select>
        <button type="submit" class="px-3.5 py-1.5 rounded-lg bg-slate-900 text-white font-semibold cursor-pointer">Filter</button>
    </form>

    <form method="POST" action="{{ route('monitoring.alerts.sync') }}">
        @csrf
        <button type="submit" class="px-3.5 py-1.5 rounded-lg bg-main text-slate-900 text-xs font-semibold hover:bg-main-hover cursor-pointer">
            ↻ Evaluasi &amp; Sinkronisasi Alert Sekarang
        </button>
    </form>
</div>

<div class="space-y-3">
    @forelse($alerts as $alert)
        @php
            $pBadge = match($alert->priority) {
                'critical' => 'bg-rose-100 text-rose-800 border-rose-200',
                'warning' => 'bg-amber-100 text-amber-800 border-amber-200',
                'attention' => 'bg-sky-100 text-sky-800 border-sky-200',
                default => 'bg-slate-100 text-slate-700 border-slate-200',
            };
        @endphp
        <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold uppercase border {{ $pBadge }}">{{ $alert->priority }}</span>
                    <span class="px-2 py-0.5 rounded bg-slate-100 text-[11px] font-mono text-slate-600">{{ $alert->alert_type }}</span>
                    <h3 class="text-sm font-bold text-slate-900">{{ $alert->title }}</h3>
                </div>
                <div class="flex items-center gap-2 text-xs">
                    <span class="px-2.5 py-0.5 rounded-full font-semibold uppercase text-[11px] {{ $alert->status === 'resolved' ? 'bg-emerald-100 text-emerald-800' : 'bg-indigo-50 text-indigo-800' }}">
                        {{ $alert->status }}
                    </span>
                    <span class="text-slate-400">{{ $alert->triggered_at?->format('d M Y H:i') }}</span>
                </div>
            </div>

            <p class="text-xs text-slate-700 leading-relaxed">{{ $alert->message }}</p>

            @if($alert->recommendation)
                <div class="rounded-xl bg-main-soft border border-main-border px-4 py-2.5 text-xs text-main-dark">
                    <strong>Rekomendasi Sistem:</strong> {{ $alert->recommendation }}
                </div>
            @endif

            <div class="flex flex-wrap items-center justify-between gap-3 pt-1 text-xs">
                <div class="flex flex-wrap gap-2">
                    @if(in_array($alert->alert_type, ['low_stock', 'critical_stock', 'out_of_stock']))
                        <a href="{{ route('procurement.planning') }}" class="px-3 py-1.5 rounded-lg bg-slate-900 text-white font-semibold">Buka Perencanaan PR →</a>
                    @elseif($alert->alert_type === 'unit_stock_alert')
                        <a href="{{ route('unit-stocks.index', ['unit_id' => $alert->location_id]) }}" class="px-3 py-1.5 rounded-lg bg-indigo-600 text-white font-semibold">Buka Replenishment Unit →</a>
                    @elseif(in_array($alert->alert_type, ['expiry_warning', 'expired_item']))
                        <a href="{{ route('monitoring.batches') }}" class="px-3 py-1.5 rounded-lg bg-amber-600 text-white font-semibold">Kelola Batch &amp; FEFO →</a>
                    @elseif($alert->alert_type === 'delayed_po')
                        <a href="{{ route('procurement.pos') }}" class="px-3 py-1.5 rounded-lg bg-slate-900 text-white font-semibold">Tindak Lanjut PO →</a>
                    @elseif($alert->alert_type === 'stock_discrepancy')
                        <a href="{{ route('warehouse.opnames') }}" class="px-3 py-1.5 rounded-lg bg-slate-900 text-white font-semibold">Verifikasi Opname →</a>
                    @endif
                </div>

                @if($alert->status !== 'resolved')
                    <form method="POST" action="{{ route('monitoring.alerts.status', $alert) }}" class="flex flex-wrap items-center gap-1.5">
                        @csrf
                        <input type="text" name="notes" placeholder="Catatan tindak lanjut..." class="rounded-lg border border-slate-300 px-2.5 py-1">
                        @if($alert->status === 'new')
                            <button type="submit" name="status" value="acknowledged" class="px-2.5 py-1 rounded-lg bg-slate-200 text-slate-800 font-semibold cursor-pointer">Acknowledge</button>
                        @endif
                        <button type="submit" name="status" value="in_progress" class="px-2.5 py-1 rounded-lg bg-indigo-100 text-indigo-800 font-semibold cursor-pointer">In Progress</button>
                        <button type="submit" name="status" value="resolved" class="px-3 py-1 rounded-lg bg-emerald-600 text-white font-semibold cursor-pointer">Tandai Selesai</button>
                    </form>
                @endif
            </div>
        </div>
    @empty
        <div class="bg-white rounded-2xl border border-slate-200 p-10 text-center text-xs text-slate-400">
            Tidak ada alert yang sesuai dengan filter saat ini.
        </div>
    @endforelse
</div>
@endsection
