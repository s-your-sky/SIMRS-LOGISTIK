@extends('layouts.app')

@section('title', 'Dashboard')
@section('header', 'Dashboard Logistik')
@section('subheader', 'Operator View & Alur Logistik RS')

@section('content')
@php
    $user = auth()->user();
    $canViewPrices = $user?->roleEnum()->canViewPrices() ?? false;
    $ropNeedAction = $stockCounts['reorder_alert'] + $stockCounts['critical'] + $stockCounts['out_of_stock'];
    $maxTrend = max(1, collect($movementTrend)->max(fn ($d) => max($d['inbound'], $d['outbound'])));
@endphp

<!-- Greeting & Primary Action Bar (Photo 1 Style) -->
<div class="flex flex-wrap items-center justify-between gap-4">
    <div>
        <div class="text-xs font-medium text-slate-400">Halo, {{ $user?->name ?? 'Operator' }}</div>
        <h2 class="text-2xl font-extrabold text-slate-900 tracking-tight">Ringkasan Logistik RS</h2>
    </div>

    <div class="flex flex-wrap items-center gap-2 text-xs">
        <form method="GET" action="{{ route('dashboard') }}" class="flex items-center gap-1.5 bg-main hover:bg-main-hover border border-main rounded-full px-3 py-1.5 transition">
            <select name="warehouse_id" onchange="this.form.submit()" class="bg-transparent font-semibold text-slate-900 focus:outline-none cursor-pointer">
                <option value="" class="bg-white text-slate-800">Semua Gudang</option>
                @foreach($warehouses as $wh)
                    <option value="{{ $wh->id }}" class="bg-white text-slate-800" @selected($selectedWarehouseId === $wh->id)>{{ $wh->name }}</option>
                @endforeach
            </select>
        </form>

        <a href="{{ route('reports.export-flow-csv', ['flow_filter' => $flowFilter]) }}" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-full bg-white border border-slate-200 text-slate-800 font-semibold hover:bg-slate-50 transition">
            <span>Export CSV</span>
        </a>

        @if($user?->roleEnum()->canManageProcurement())
            <a href="{{ route('procurement.planning') }}" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-full bg-slate-900 text-white font-semibold hover:bg-slate-800 transition">
                <span>+ Buat PR</span>
            </a>
        @else
            <a href="{{ route('requisitions.index') }}" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-full bg-slate-900 text-white font-semibold hover:bg-slate-800 transition">
                <span>+ Permintaan</span>
            </a>
        @endif
    </div>
</div>

<!-- 6 Operator KPI Cards (Photo 2 Grid + Orange Highlight Card) -->
<div class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-6 gap-3.5">
    <a href="{{ route('monitoring.alerts') }}" class="bg-white rounded-3xl border border-slate-200/80 p-4 hover:border-slate-300 transition">
        <div class="flex items-center justify-between">
            <span class="text-[11px] font-semibold text-slate-500">Perlu Order (≤ ROP)</span>
            <span class="w-7 h-7 rounded-xl bg-rose-50 text-rose-600 flex items-center justify-center text-xs font-bold">!</span>
        </div>
        <div class="mt-2 text-2xl font-extrabold text-slate-900">{{ $ropNeedAction }}</div>
        <div class="mt-1 text-[10px] font-semibold text-rose-600">Kritis: {{ $stockCounts['critical'] + $stockCounts['out_of_stock'] }} item</div>
    </a>

    <a href="{{ route('requisitions.index') }}" class="bg-white rounded-3xl border border-slate-200/80 p-4 hover:border-slate-300 transition">
        <div class="flex items-center justify-between">
            <span class="text-[11px] font-semibold text-slate-500">Menunggu ACC</span>
            <span class="w-7 h-7 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center text-xs font-bold">ACC</span>
        </div>
        <div class="mt-2 text-2xl font-extrabold text-slate-900">{{ $pendingApprovalsCount }}</div>
        <div class="mt-1 text-[10px] font-semibold text-slate-400">Open: {{ $unfulfilledRequisitionsCount }} req</div>
    </a>

    <a href="{{ route('distributions.index') }}" class="bg-white rounded-3xl border border-slate-200/80 p-4 hover:border-slate-300 transition">
        <div class="flex items-center justify-between">
            <span class="text-[11px] font-semibold text-slate-500">In-Transit Unit</span>
            <span class="w-7 h-7 rounded-xl bg-sky-50 text-sky-600 flex items-center justify-center text-xs font-bold">→</span>
        </div>
        <div class="mt-2 text-2xl font-extrabold text-slate-900">{{ $inTransitDeliveriesCount }}</div>
        <div class="mt-1 text-[10px] font-semibold text-sky-600">Sedang dikirim</div>
    </a>

    <a href="{{ route('procurement.pos') }}" class="bg-white rounded-3xl border border-slate-200/80 p-4 hover:border-slate-300 transition">
        <div class="flex items-center justify-between">
            <span class="text-[11px] font-semibold text-slate-500">PO Aktif / GR</span>
            <span class="w-7 h-7 rounded-xl bg-violet-50 text-violet-600 flex items-center justify-center text-xs font-bold">PO</span>
        </div>
        <div class="mt-2 text-2xl font-extrabold text-slate-900">{{ $openPoCount }}</div>
        <div class="mt-1 text-[10px] font-semibold text-slate-400">GR Draft: {{ $unverifiedReceiptsCount }}</div>
    </a>

    <a href="{{ route('analytics.index') }}" class="bg-white rounded-3xl border border-slate-200/80 p-4 hover:border-slate-300 transition">
        <div class="flex items-center justify-between">
            <span class="text-[11px] font-semibold text-slate-500">Fill Rate</span>
            <span class="w-7 h-7 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center text-xs font-bold">%</span>
        </div>
        <div class="mt-2 text-2xl font-extrabold text-slate-900">{{ $kpis['fill_rate'] }}%</div>
        <div class="mt-1 text-[10px] font-semibold text-emerald-600">On-Time: {{ $kpis['supplier_on_time_rate'] }}%</div>
    </a>

    <!-- Main Color Highlight Card (Photo 2 Top-Right Style) -->
    <a href="{{ route('monitoring.batches') }}" class="rounded-3xl bg-main text-slate-900 p-4 shadow-sm hover:bg-main-hover transition">
        <div class="flex items-center justify-between">
            <span class="text-[11px] font-semibold text-slate-800">FEFO &amp; Expiry</span>
            <span class="w-7 h-7 rounded-xl bg-white/40 text-slate-900 flex items-center justify-center text-xs font-bold">↗</span>
        </div>
        <div class="mt-2 text-2xl font-extrabold">{{ $nearExpiryCount }} <span class="text-xs font-medium text-slate-800">Near Exp</span></div>
        <div class="mt-1 text-[10px] font-semibold text-slate-800">Blokir/Exp: {{ $expiredOrQuarantineCount }} batch</div>
    </a>
</div>

<!-- Middle Row: Vertical Bar Chart + Asset/Alerts + Live Tracking Timeline (Photo 1 Style) -->
<div class="grid grid-cols-1 xl:grid-cols-12 gap-5">
    <!-- Vertical Bar Chart: Statistik Alur Logistik -->
    <div class="xl:col-span-5 bg-white rounded-3xl border border-slate-200/80 p-5 flex flex-col justify-between">
        <div class="flex flex-wrap items-center justify-between gap-2 mb-4">
            <div>
                <h3 class="text-sm font-bold text-slate-900">Statistik Alur Logistik</h3>
                <div class="text-[11px] text-slate-400">Monitoring In vs Out ({{ $period === '90d' ? '3 Bulan' : ($period === '30d' ? '10 Hari' : '7 Hari') }})</div>
            </div>
            <div class="flex items-center gap-1.5 text-[10px]">
                @foreach(['7d' => '7H', '30d' => '10H', '90d' => '3 Bln'] as $pKey => $pLbl)
                    <a href="{{ route('dashboard', array_merge(request()->query(), ['period' => $pKey])) }}"
                       class="px-2.5 py-1 rounded-full font-bold transition {{ $period === $pKey ? 'bg-slate-900 text-white' : 'bg-[#f4f6f9] text-slate-600 hover:bg-slate-200' }}">{{ $pLbl }}</a>
                @endforeach
            </div>
        </div>

        <div class="h-48 flex items-end justify-between gap-2 pt-4 border-b border-slate-100 pb-2">
            @foreach($movementTrend as $day)
                @php
                    $inH = max(6, round(($day['inbound'] / $maxTrend) * 100));
                    $outH = max(6, round(($day['outbound'] / $maxTrend) * 100));
                @endphp
                <div class="flex-1 flex flex-col items-center gap-1.5 h-full justify-end">
                    <div class="w-full flex items-end justify-center gap-1 h-full">
                        <div title="Masuk: {{ $day['inbound'] }}" class="w-3 rounded-t-full bg-slate-900 transition-all" style="height: {{ $inH }}%"></div>
                        <div title="Keluar: {{ $day['outbound'] }}" class="w-3 rounded-t-full bg-main transition-all" style="height: {{ $outH }}%"></div>
                    </div>
                    <span class="text-[10px] font-medium text-slate-400">{{ $day['label'] }}</span>
                </div>
            @endforeach
        </div>
    </div>

    <!-- Center: Nilai Aset & Dana Keluar + Alert Prioritas -->
    <div class="xl:col-span-3 flex flex-col gap-4">
        <div class="bg-white rounded-3xl border border-slate-200/80 p-5 text-center">
            <div class="text-xs font-semibold text-slate-500">
                {{ $canViewPrices ? 'Dana Keluar (3 Bulan)' : 'Akurasi Stok Opname' }}
            </div>
            <div class="mt-1.5 text-2xl font-extrabold text-slate-900">
                @if($canViewPrices)
                    Rp {{ number_format($totalDanaKeluar, 0, ',', '.') }}
                @else
                    {{ $kpis['inventory_accuracy'] }}%
                @endif
            </div>
            @if($canViewPrices)
                <div class="mt-2 flex items-center justify-center gap-2 text-[10px] font-semibold text-slate-500">
                    <span>PO: Rp {{ number_format($danaKeluarPo, 0, ',', '.') }}</span>
                    <span>•</span>
                    <span>Distribusi: Rp {{ number_format($danaKeluarStok, 0, ',', '.') }}</span>
                </div>
                <div class="mt-2 inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full bg-violet-50 text-violet-700 text-[10px] font-bold">
                    Aset: Rp {{ number_format($totalInventoryValue, 0, ',', '.') }}
                </div>
            @else
                <div class="mt-2 inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full bg-emerald-50 text-emerald-700 text-[11px] font-bold">
                    Akurasi {{ $kpis['inventory_accuracy'] }}% • {{ $totalActiveItems }} Item
                </div>
            @endif
        </div>

        <div class="bg-white rounded-3xl border border-slate-200/80 p-4 flex-1 flex flex-col justify-between">
            <div class="flex items-center justify-between mb-2">
                <span class="text-xs font-bold text-slate-900">Alert Prioritas</span>
                <a href="{{ route('monitoring.alerts') }}" class="text-[11px] font-semibold text-main-dark hover:underline">Semua →</a>
            </div>
            <div class="space-y-2">
                @forelse($activeAlerts->take(3) as $alert)
                    @php
                        $pColor = match($alert->priority) {
                            'critical' => 'bg-rose-100 text-rose-700',
                            'warning' => 'bg-amber-100 text-amber-700',
                            default => 'bg-sky-100 text-sky-700',
                        };
                    @endphp
                    <div class="p-2.5 rounded-2xl bg-[#f4f6f9] flex items-center justify-between gap-2">
                        <div class="min-w-0">
                            <span class="px-1.5 py-0.5 rounded-full text-[9px] font-bold uppercase {{ $pColor }}">{{ $alert->priority }}</span>
                            <div class="text-[11px] font-bold text-slate-900 truncate mt-0.5">{{ $alert->title }}</div>
                        </div>
                        <a href="{{ route('monitoring.alerts') }}" class="text-[10px] font-bold text-main-dark whitespace-nowrap">Cek →</a>
                    </div>
                @empty
                    <div class="text-xs text-slate-400 text-center py-4">Tidak ada alert aktif.</div>
                @endforelse
            </div>
        </div>
    </div>

    <!-- Right: Live Tracking Distribusi Unit (Photo 1 Tracking Delivery Style) -->
    <div class="xl:col-span-4 bg-white rounded-3xl border border-slate-200/80 p-5 flex flex-col justify-between">
        <div class="flex items-center justify-between mb-3">
            <div>
                <h3 class="text-sm font-bold text-slate-900">Tracking Distribusi</h3>
                <div class="text-[11px] text-slate-400">Alur pengiriman ke divisi</div>
            </div>
            <a href="{{ route('distributions.index') }}" class="px-3 py-1 rounded-full bg-main text-[11px] font-semibold text-slate-900 hover:bg-main-hover transition">Detail</a>
        </div>

        @if($latestDelivery)
            <div class="p-3.5 rounded-2xl bg-[#f4f6f9] flex items-center justify-between mb-4">
                <div>
                    <div class="text-[10px] font-semibold text-slate-400">No. Pengiriman</div>
                    <div class="text-xs font-extrabold text-slate-900">{{ $latestDelivery->delivery_no }}</div>
                </div>
                <span class="px-2.5 py-1 rounded-full text-[10px] font-bold uppercase {{ $latestDelivery->status === 'received' ? 'bg-emerald-100 text-emerald-700' : 'bg-sky-100 text-sky-700' }}">
                    {{ str_replace('_', ' ', $latestDelivery->status) }}
                </span>
            </div>

            <div class="space-y-3 text-xs border-l-2 border-slate-200 ml-2 pl-4">
                <div class="relative">
                    <span class="w-2.5 h-2.5 rounded-full bg-slate-900 absolute -left-[21px] top-1"></span>
                    <div class="font-bold text-slate-900">Permintaan • {{ $latestDelivery->requisition?->requestingUnit?->unit_name ?? 'Unit' }}</div>
                    <div class="text-[11px] text-slate-400">Pemohon: {{ $latestDelivery->requisition?->requester?->name ?? '-' }}</div>
                </div>
                <div class="relative">
                    <span class="w-2.5 h-2.5 rounded-full bg-main absolute -left-[21px] top-1"></span>
                    <div class="font-bold text-slate-900">ACC &amp; Picking FEFO</div>
                    <div class="text-[11px] text-slate-400">Petugas: {{ $latestDelivery->dispatcher?->name ?? 'Gudang' }}</div>
                </div>
                <div class="relative">
                    <span class="w-2.5 h-2.5 rounded-full {{ $latestDelivery->status === 'received' ? 'bg-emerald-500' : 'bg-slate-300' }} absolute -left-[21px] top-1"></span>
                    <div class="font-bold text-slate-900">Diterima Divisi</div>
                    <div class="text-[11px] text-slate-400">{{ $latestDelivery->receiver?->name ?? 'Menunggu konfirmasi unit' }}</div>
                </div>
            </div>
        @else
            <div class="py-10 text-center text-xs text-slate-400">Belum ada data pengiriman.</div>
        @endif
    </div>
</div>

<!-- Bottom Table: Aktivitas Alur Logistik + Filter Pills + Export CSV (Photo 1 & 2 Style) -->
<div class="bg-white rounded-3xl border border-slate-200/80 overflow-hidden">
    <div class="px-5 py-4 border-b border-slate-100 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h3 class="text-sm font-bold text-slate-900">Aktivitas Alur Logistik</h3>
            <div class="text-[11px] text-slate-400">Jejak pergerakan stok &amp; petugas (Ledger Terkunci)</div>
        </div>

        <div class="flex flex-wrap items-center gap-1.5 text-xs">
            @foreach(['all' => 'Semua', 'outbound' => 'Distribusi / Keluar', 'inbound' => 'Masuk', 'consumption' => 'Pemakaian', 'reversal' => 'Reversal'] as $key => $label)
                <a href="{{ route('dashboard', array_merge(request()->query(), ['flow_filter' => $key])) }}"
                   class="px-3.5 py-1.5 rounded-full font-semibold transition {{ $flowFilter === $key ? 'bg-slate-900 text-white' : 'bg-[#f4f6f9] text-slate-600 hover:bg-slate-200/70' }}">
                    {{ $label }}
                </a>
            @endforeach
            <a href="{{ route('reports.export-flow-csv', ['flow_filter' => $flowFilter]) }}" class="px-3.5 py-1.5 rounded-full bg-emerald-600 text-white font-semibold hover:bg-emerald-700 ml-1">
                Export CSV
            </a>
        </div>
    </div>

    <div class="overflow-x-auto">
        <table class="w-full text-xs text-left">
            <thead class="bg-[#f4f6f9] text-slate-500 uppercase text-[10px]">
                <tr>
                    <th class="px-5 py-3">No. Transaksi</th>
                    <th class="px-4 py-3">Alur</th>
                    <th class="px-4 py-3">Barang &amp; Batch</th>
                    <th class="px-4 py-3">Lokasi / Divisi</th>
                    <th class="px-4 py-3 text-right">Qty</th>
                    <th class="px-4 py-3">Petugas (User)</th>
                    <th class="px-5 py-3 text-right">Waktu</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($flowActivities as $line)
                    @php
                        $tx = $line->transaction;
                        $locName = $line->location_type === 'warehouse'
                            ? ($warehouseNames[$line->location_id] ?? 'Gudang #'.$line->location_id)
                            : ($unitNames[$line->location_id] ?? 'Unit #'.$line->location_id);
                        $isOut = $line->qty_out > 0;
                        $qtyVal = $isOut ? $line->qty_out : $line->qty_in;
                    @endphp
                    <tr class="hover:bg-slate-50/70">
                        <td class="px-5 py-3 font-mono font-bold text-slate-900">{{ $tx?->transaction_no }}</td>
                        <td class="px-4 py-3">
                            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold {{ $isOut ? 'bg-main-soft text-main-dark' : 'bg-emerald-50 text-emerald-700' }}">
                                {{ $tx?->transaction_type }}
                            </span>
                        </td>
                        <td class="px-4 py-3">
                            <div class="font-bold text-slate-900">{{ $line->item?->name }}</div>
                            <div class="text-[10px] text-slate-400">Batch: {{ $line->batch?->batch_number ?? '-' }}</div>
                        </td>
                        <td class="px-4 py-3 text-slate-600">{{ $locName }}</td>
                        <td class="px-4 py-3 text-right font-bold {{ $isOut ? 'text-main-dark' : 'text-emerald-700' }}">
                            {{ $isOut ? '-' : '+' }}{{ $qtyVal }} {{ $line->item?->baseUnit?->name ?? '' }}
                        </td>
                        <td class="px-4 py-3 font-semibold text-slate-800">{{ $tx?->creator?->name ?? 'System' }}</td>
                        <td class="px-5 py-3 text-right text-slate-400">{{ $tx?->transaction_date?->format('d M H:i') ?? $tx?->created_at?->format('d M H:i') }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="px-5 py-8 text-center text-slate-400">Belum ada aktivitas alur logistik.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<!-- Role-Based Workspace: Team Conversations (Chat) + Task + Activities + Notification -->
@php
    $isAdminRole = $user?->roleEnum() === \App\Enums\UserRole::Admin;
@endphp

<!-- Team Conversations (Chat) -->
<div id="team-chat" class="bg-white rounded-3xl border border-slate-200/80 overflow-hidden">
    <div class="px-5 py-4 border-b border-slate-100 flex flex-wrap items-center justify-between gap-2">
        <div class="flex items-center gap-2.5">
            <span class="w-8 h-8 rounded-full bg-indigo-50 text-indigo-600 flex items-center justify-center text-xs font-bold">💬</span>
            <div>
                <h3 class="text-sm font-bold text-slate-900">Team Conversations</h3>
                <div class="text-[11px] text-slate-400">
                    {{ $isAdminRole ? 'Admin: Semua Channel Role' : 'Channel: '.$user?->roleEnum()->label().' & Broadcast' }}
                </div>
            </div>
        </div>
        <span class="px-3 py-1 rounded-full bg-[#f4f6f9] text-[11px] font-semibold text-slate-600">
            {{ $workspace['chat_messages']->count() }} Pesan
        </span>
    </div>

    <div class="flex flex-col lg:flex-row lg:h-[400px]">
        <!-- Left Avatar / Role Sidebar (Bounded Height & Scrollable) -->
        <div class="lg:w-60 xl:w-64 flex-shrink-0 border-b lg:border-b-0 lg:border-r border-slate-100 p-3 flex lg:flex-col gap-2 overflow-x-auto lg:overflow-x-hidden lg:overflow-y-auto lg:h-full bg-[#fafbfc]">
            <a href="{{ route('dashboard', array_merge(request()->query(), ['chat_channel' => 'all'])) }}#team-chat"
               class="flex items-center gap-2 p-2 rounded-2xl flex-shrink-0 transition {{ $chatChannel === 'all' ? 'bg-slate-900 text-white' : 'hover:bg-slate-100 text-slate-700' }}">
                <span class="w-8 h-8 rounded-full bg-main text-slate-900 flex items-center justify-center text-[10px] font-bold flex-shrink-0">ALL</span>
                <span class="text-[11px] font-semibold truncate">Semua</span>
            </a>
            @foreach($workspace['chat_contacts'] as $contact)
                @php
                    $cRoleVal = $contact->roleEnum()->value;
                    $activeChan = $chatChannel === $cRoleVal;
                @endphp
                <a href="{{ route('dashboard', array_merge(request()->query(), ['chat_channel' => $cRoleVal])) }}#team-chat"
                   title="{{ $contact->name }} ({{ $contact->roleEnum()->label() }})"
                   class="flex items-center gap-2 p-2 rounded-2xl flex-shrink-0 transition {{ $activeChan ? 'bg-slate-900 text-white' : 'hover:bg-slate-100 text-slate-700' }}">
                    <span class="w-8 h-8 rounded-full bg-indigo-100 text-indigo-700 flex items-center justify-center text-[10px] font-bold flex-shrink-0">
                        {{ strtoupper(substr($contact->name, 0, 2)) }}
                    </span>
                    <div class="min-w-0 hidden lg:block">
                        <div class="text-[11px] font-bold truncate">{{ $contact->roleEnum()->label() }}</div>
                        <div class="text-[10px] opacity-70 truncate">{{ $contact->name }}</div>
                    </div>
                </a>
            @endforeach
        </div>

        <!-- Right Chat Panel (Matched 1:1 Height with Left Role Sidebar) -->
        <div class="flex-1 min-w-0 flex flex-col h-[360px] lg:h-full min-h-0">
            <div id="team-chat-messages" class="flex-1 min-h-0 p-5 space-y-3 overflow-y-auto bg-[#f8fafc]">
                @forelse($workspace['chat_messages'] as $msg)
                    @php
                        $isMine = $msg->sender_id === $user?->id;
                    @endphp
                    <div class="flex items-end gap-2.5 {{ $isMine ? 'justify-end' : 'justify-start' }}">
                        @if(! $isMine)
                            <div class="w-8 h-8 rounded-full bg-slate-900 text-white flex items-center justify-center text-[10px] font-bold flex-shrink-0">
                                {{ strtoupper(substr($msg->sender?->name ?? 'US', 0, 2)) }}
                            </div>
                        @endif
                        <div class="max-w-md rounded-2xl px-4 py-2.5 text-xs shadow-2xs {{ $isMine ? 'bg-slate-900 text-white' : 'bg-white border border-slate-200/80 text-slate-800' }}">
                            <div class="flex items-center gap-2 mb-1 text-[10px] {{ $isMine ? 'text-slate-300' : 'text-slate-400' }}">
                                <span class="font-bold">{{ $msg->sender?->name ?? 'User' }}</span>
                                <span>• {{ $msg->target_role === 'all' ? 'Semua' : $msg->target_role }}</span>
                            </div>
                            <div>{{ $msg->message }}</div>
                            <div class="text-[9px] mt-1 text-right {{ $isMine ? 'text-slate-400' : 'text-slate-400' }}">{{ $msg->created_at?->diffForHumans() }}</div>
                        </div>
                    </div>
                @empty
                    <div class="h-full flex items-center justify-center text-center text-xs text-slate-400 py-8">Belum ada pesan untuk peran ini.</div>
                @endforelse
            </div>

            <form method="POST" action="{{ route('workspace.chat.store') }}" class="flex-shrink-0 p-3.5 border-t border-slate-100 bg-white flex flex-wrap items-center gap-2 text-xs">
                @csrf
                <select name="target_role" class="rounded-full border border-slate-200 bg-[#f4f6f9] px-3 py-2 font-semibold text-slate-700 focus:outline-none">
                    <option value="all">Ke: Semua Tim</option>
                    @foreach(\App\Enums\UserRole::cases() as $rOpt)
                        <option value="{{ $rOpt->value }}" @selected($chatChannel === $rOpt->value)>Ke: {{ $rOpt->label() }}</option>
                    @endforeach
                </select>
                <input type="text" name="message" required placeholder="Type your message..."
                       class="flex-1 min-w-[200px] rounded-full border border-slate-200 bg-[#f4f6f9] px-4 py-2 focus:bg-white focus:border-main focus:outline-none">
                <button type="submit" class="px-5 py-2 rounded-full bg-main text-slate-900 font-semibold hover:bg-main-hover transition cursor-pointer">
                    Kirim
                </button>
            </form>
        </div>
    </div>
</div>

<!-- Bottom 3-Column Role-Based Row: Task | Activities | Notification (Photo Layout) -->
<div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
    <!-- 1. Task (Role-Based) -->
    <div class="bg-white rounded-3xl border border-slate-200/80 overflow-hidden flex flex-col">
        <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between">
            <h3 class="text-sm font-bold text-slate-900">Task ({{ $isAdminRole ? 'Semua Role' : $user?->roleEnum()->label() }})</h3>
            <span class="text-[11px] font-semibold text-main-dark">{{ $workspace['tasks']->where('is_completed', false)->count() }} Aktif</span>
        </div>

        <div class="divide-y divide-slate-100 flex-1">
            @forelse($workspace['tasks'] as $task)
                @php
                    $tBadge = match($task->priority) {
                        'high' => 'bg-orange-100 text-orange-700',
                        'medium' => 'bg-amber-100 text-amber-700',
                        default => 'bg-emerald-100 text-emerald-700',
                    };
                @endphp
                <form method="POST" action="{{ route('workspace.tasks.toggle', $task) }}" class="px-5 py-3 flex items-start gap-3 hover:bg-slate-50/70">
                    @csrf
                    <button type="submit" class="mt-0.5 w-4 h-4 rounded border flex items-center justify-center flex-shrink-0 cursor-pointer {{ $task->is_completed ? 'bg-indigo-600 border-indigo-600 text-white' : 'border-slate-300 bg-white' }}">
                        @if($task->is_completed)
                            <span class="text-[10px] font-bold">✓</span>
                        @endif
                    </button>
                    <div class="min-w-0 flex-1">
                        <div class="text-xs font-semibold {{ $task->is_completed ? 'line-through text-slate-400' : 'text-slate-900' }}">{{ $task->title }}</div>
                        <div class="flex items-center gap-2 mt-1 text-[10px] text-slate-400">
                            <span>{{ $task->due_date?->format('d M Y') ?? 'Hari ini' }}</span>
                            @if($isAdminRole)
                                <span>• {{ $task->target_role }}</span>
                            @endif
                        </div>
                    </div>
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase {{ $tBadge }}">{{ $task->priority }}</span>
                </form>
            @empty
                <div class="p-6 text-center text-xs text-slate-400">Tidak ada task untuk peran ini.</div>
            @endforelse
        </div>

        <form method="POST" action="{{ route('workspace.tasks.store') }}" class="p-3 border-t border-slate-100 bg-[#fafbfc] flex items-center gap-1.5 text-xs">
            @csrf
            <input type="text" name="title" required placeholder="+ Tambah task..." class="flex-1 rounded-full border border-slate-200 bg-white px-3 py-1.5 text-xs focus:outline-none">
            <select name="priority" class="rounded-full border border-slate-200 bg-white px-2.5 py-1.5 text-[11px] font-semibold">
                <option value="high">High</option>
                <option value="medium" selected>Med</option>
                <option value="low">Low</option>
            </select>
            <button type="submit" class="px-3 py-1.5 rounded-full bg-slate-900 text-white font-semibold cursor-pointer">+</button>
        </form>
    </div>

    <!-- 2. Activities (Role-Based) -->
    <div class="bg-white rounded-3xl border border-slate-200/80 overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between">
            <h3 class="text-sm font-bold text-slate-900">Activities</h3>
            <a href="{{ route('settings.audit-logs') }}" class="text-[11px] font-semibold text-indigo-600 hover:underline">View All</a>
        </div>
        <div class="divide-y divide-slate-100">
            @forelse($workspace['activities'] as $act)
                <div class="px-5 py-3 flex items-start gap-3">
                    <div class="w-8 h-8 rounded-full bg-sky-100 text-sky-700 flex items-center justify-center text-[10px] font-bold flex-shrink-0">
                        {{ $act['initials'] }}
                    </div>
                    <div class="min-w-0 flex-1 text-xs">
                        <div>
                            <span class="font-bold text-indigo-600">{{ $act['user_name'] }}</span>
                            <span class="text-slate-600"> — {{ $act['description'] }}</span>
                        </div>
                        <div class="text-[10px] text-slate-400 mt-1">{{ $act['time'] }}</div>
                    </div>
                </div>
            @empty
                <div class="p-6 text-center text-xs text-slate-400">Belum ada aktivitas untuk peran ini.</div>
            @endforelse
        </div>
    </div>

    <!-- 3. Notification (Role-Based) -->
    <div class="bg-white rounded-3xl border border-slate-200/80 overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between">
            <h3 class="text-sm font-bold text-slate-900">Notification</h3>
            <a href="{{ route('monitoring.alerts') }}" class="text-[11px] font-semibold text-indigo-600 hover:underline">View All</a>
        </div>
        <div class="divide-y divide-slate-100">
            @forelse($workspace['notifications'] as $notif)
                <a href="{{ $notif['url'] }}" class="px-5 py-3 flex items-start gap-3 hover:bg-slate-50/70 transition">
                    <div class="w-8 h-8 rounded-full {{ $notif['color'] }} text-white flex items-center justify-center text-[9px] font-extrabold flex-shrink-0">
                        {{ $notif['icon'] }}
                    </div>
                    <div class="min-w-0 flex-1 text-xs">
                        <div class="font-medium text-slate-800">{{ $notif['text'] }}</div>
                        <div class="text-[10px] text-slate-400 mt-1">{{ $notif['time'] }}</div>
                    </div>
                </a>
            @empty
                <div class="p-6 text-center text-xs text-slate-400">Tidak ada notifikasi untuk peran ini.</div>
            @endforelse
        </div>
    </div>
</div>
@endsection
