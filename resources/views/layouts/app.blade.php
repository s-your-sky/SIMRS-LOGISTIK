<!DOCTYPE html>
<html lang="id" class="h-full bg-[#f4f6f9]">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'SIMRS Logistik') — Smart Inventory</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        @media print {
            .no-print { display: none !important; }
            main { padding: 0 !important; }
        }
        @media (min-width: 1024px) {
            #app-sidebar.is-collapsed { display: none !important; }
        }
    </style>
</head>
<body class="h-full font-sans text-slate-800 antialiased bg-[#f4f6f9]">
@php
    /** @var \App\Models\User|null $currentUser */
    $currentUser = auth()->user();
    $roleEnum = $currentUser?->roleEnum();
    $activeAlertCount = \App\Models\InventoryAlert::query()->whereIn('status', ['new', 'acknowledged', 'in_progress'])->count();
    $criticalAlertCount = \App\Models\InventoryAlert::query()->whereIn('status', ['new', 'acknowledged', 'in_progress'])->where('priority', 'critical')->count();
    $pendingReqCount = \App\Models\Requisition::query()->whereIn('status', ['submitted', 'waiting_approval'])->count();
    $inTransitCount = \App\Models\Delivery::query()->where('status', 'in_transit')->count();
    $demoSwitchUsers = \App\Models\User::query()->with(['warehouse', 'hospitalUnit'])->where('is_active', true)->orderBy('id')->get();
    $canViewPrices = $roleEnum?->canViewPrices() ?? false;
@endphp

<div class="min-h-screen flex flex-col lg:flex-row">
    <!-- Dark Slate Sidebar -->
    <aside id="app-sidebar" class="no-print hidden lg:flex w-full lg:w-64 bg-[#1d2128] text-slate-300 flex-shrink-0 flex-col">
        <!-- Brand / User Profile Card -->
        <div class="px-4 pt-5 pb-4 border-b border-white/10 flex items-center justify-between gap-2">
            <a href="{{ route('dashboard') }}" class="flex-1 flex items-center gap-3 px-2 py-2 rounded-2xl bg-white/5 border border-white/10 min-w-0">
                <div class="w-9 h-9 rounded-xl bg-[#ff6b3d] flex items-center justify-center text-white font-extrabold text-sm shadow-sm flex-shrink-0">
                    RS
                </div>
                <div class="min-w-0">
                    <div class="text-xs font-bold tracking-wide text-white truncate">SIMRS LOGISTIK</div>
                    <div class="text-[10px] text-slate-400 truncate">{{ $roleEnum?->label() ?? 'Smart Inventory' }}</div>
                </div>
            </a>
            <button type="button" onclick="toggleSidebar()" title="Sembunyikan Menu" class="p-2 rounded-xl bg-white/5 hover:bg-white/10 text-slate-400 hover:text-white transition cursor-pointer flex-shrink-0">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg>
            </button>
        </div>

        <nav class="flex-1 overflow-y-auto px-3 py-4 space-y-4 text-xs">
            <!-- Overview -->
            <div class="space-y-1">
                <div class="px-3 text-[10px] font-semibold uppercase tracking-wider text-slate-500">Utama</div>
                <a href="{{ route('dashboard') }}" class="flex items-center justify-between px-3 py-2.5 rounded-full font-medium transition {{ request()->routeIs('dashboard') ? 'bg-[#ff6b3d] text-white shadow-md shadow-orange-500/20' : 'text-slate-300 hover:bg-white/5 hover:text-white' }}">
                    <span>Dashboard</span>
                    @if($criticalAlertCount > 0)
                        <span class="px-2 py-0.5 text-[10px] rounded-full bg-rose-500 text-white font-bold">{{ $criticalAlertCount }}</span>
                    @endif
                </a>
                <a href="{{ route('monitoring.alerts') }}" class="flex items-center justify-between px-3 py-2 rounded-full font-medium transition {{ request()->routeIs('monitoring.alerts*') ? 'bg-[#ff6b3d] text-white shadow-md shadow-orange-500/20' : 'text-slate-300 hover:bg-white/5 hover:text-white' }}">
                    <span>Alerts &amp; ROP</span>
                    @if($activeAlertCount > 0)
                        <span class="px-2 py-0.5 text-[10px] rounded-full {{ request()->routeIs('monitoring.alerts*') ? 'bg-white text-[#ff6b3d]' : 'bg-rose-500/20 text-rose-300' }} font-bold">{{ $activeAlertCount }}</span>
                    @endif
                </a>
                <a href="{{ route('ai.index') }}" class="flex items-center justify-between px-3 py-2 rounded-full font-medium transition {{ request()->routeIs('ai.*') ? 'bg-[#ff6b3d] text-white shadow-md shadow-orange-500/20' : 'text-slate-300 hover:bg-white/5 hover:text-white' }}">
                    <span>Asisten AI (Ollama)</span>
                    <span class="px-2 py-0.5 text-[9px] rounded-full bg-emerald-500/20 text-emerald-300 font-bold">LLM</span>
                </a>
            </div>

            <!-- Operasional -->
            <div class="space-y-1">
                <div class="px-3 text-[10px] font-semibold uppercase tracking-wider text-slate-500">Operasional</div>
                <a href="{{ route('requisitions.index') }}" class="flex items-center justify-between px-3 py-2 rounded-full transition {{ request()->routeIs('requisitions.*') ? 'bg-[#ff6b3d] text-white font-medium shadow-md shadow-orange-500/20' : 'text-slate-300 hover:bg-white/5 hover:text-white' }}">
                    <span>Permintaan Unit</span>
                    @if($pendingReqCount > 0)
                        <span class="px-2 py-0.5 text-[10px] rounded-full bg-amber-400 text-slate-950 font-bold">{{ $pendingReqCount }}</span>
                    @endif
                </a>
                <a href="{{ route('distributions.index') }}" class="flex items-center justify-between px-3 py-2 rounded-full transition {{ request()->routeIs('distributions.*') ? 'bg-[#ff6b3d] text-white font-medium shadow-md shadow-orange-500/20' : 'text-slate-300 hover:bg-white/5 hover:text-white' }}">
                    <span>Distribusi FEFO</span>
                    @if($inTransitCount > 0)
                        <span class="px-2 py-0.5 text-[10px] rounded-full bg-sky-400 text-slate-950 font-bold">{{ $inTransitCount }}</span>
                    @endif
                </a>
                <a href="{{ route('returns.index') }}" class="block px-3 py-2 rounded-full transition {{ request()->routeIs('returns.*') ? 'bg-[#ff6b3d] text-white font-medium shadow-md shadow-orange-500/20' : 'text-slate-300 hover:bg-white/5 hover:text-white' }}">Retur Barang</a>
                <a href="{{ route('unit-stocks.index') }}" class="block px-3 py-2 rounded-full transition {{ request()->routeIs('unit-stocks.index') ? 'bg-[#ff6b3d] text-white font-medium shadow-md shadow-orange-500/20' : 'text-slate-300 hover:bg-white/5 hover:text-white' }}">Stok Divisi / Unit</a>
                <a href="{{ route('unit-stocks.consumptions') }}" class="block px-3 py-2 rounded-full transition {{ request()->routeIs('unit-stocks.consumptions*') ? 'bg-[#ff6b3d] text-white font-medium shadow-md shadow-orange-500/20' : 'text-slate-300 hover:bg-white/5 hover:text-white' }}">Pemakaian Unit</a>
            </div>

            <!-- Pengadaan & Gudang -->
            <div class="space-y-1">
                <div class="px-3 text-[10px] font-semibold uppercase tracking-wider text-slate-500">Pengadaan &amp; Gudang</div>
                <a href="{{ route('procurement.planning') }}" class="block px-3 py-2 rounded-full transition {{ request()->routeIs('procurement.planning*') ? 'bg-[#ff6b3d] text-white font-medium shadow-md shadow-orange-500/20' : 'text-slate-300 hover:bg-white/5 hover:text-white' }}">Perencanaan ROP</a>
                <a href="{{ route('procurement.prs') }}" class="block px-3 py-2 rounded-full transition {{ request()->routeIs('procurement.prs*') ? 'bg-[#ff6b3d] text-white font-medium shadow-md shadow-orange-500/20' : 'text-slate-300 hover:bg-white/5 hover:text-white' }}">Purchase Requisition</a>
                <a href="{{ route('procurement.pos') }}" class="block px-3 py-2 rounded-full transition {{ request()->routeIs('procurement.pos*') ? 'bg-[#ff6b3d] text-white font-medium shadow-md shadow-orange-500/20' : 'text-slate-300 hover:bg-white/5 hover:text-white' }}">Purchase Order</a>
                <a href="{{ route('receipts.index') }}" class="block px-3 py-2 rounded-full transition {{ request()->routeIs('receipts.*') ? 'bg-[#ff6b3d] text-white font-medium shadow-md shadow-orange-500/20' : 'text-slate-300 hover:bg-white/5 hover:text-white' }}">Penerimaan (GR)</a>
                <a href="{{ route('warehouse.stocks') }}" class="block px-3 py-2 rounded-full transition {{ request()->routeIs('warehouse.stocks') ? 'bg-[#ff6b3d] text-white font-medium shadow-md shadow-orange-500/20' : 'text-slate-300 hover:bg-white/5 hover:text-white' }}">Stok Gudang</a>
                <a href="{{ route('warehouse.stock-cards') }}" class="block px-3 py-2 rounded-full transition {{ request()->routeIs('warehouse.stock-cards*') ? 'bg-[#ff6b3d] text-white font-medium shadow-md shadow-orange-500/20' : 'text-slate-300 hover:bg-white/5 hover:text-white' }}">Kartu Stok</a>
                <a href="{{ route('warehouse.transfers') }}" class="block px-3 py-2 rounded-full transition {{ request()->routeIs('warehouse.transfers*') ? 'bg-[#ff6b3d] text-white font-medium shadow-md shadow-orange-500/20' : 'text-slate-300 hover:bg-white/5 hover:text-white' }}">Mutasi Gudang</a>
                <a href="{{ route('warehouse.opnames') }}" class="block px-3 py-2 rounded-full transition {{ request()->routeIs('warehouse.opnames*') ? 'bg-[#ff6b3d] text-white font-medium shadow-md shadow-orange-500/20' : 'text-slate-300 hover:bg-white/5 hover:text-white' }}">Stok Opname</a>
                <a href="{{ route('monitoring.batches') }}" class="block px-3 py-2 rounded-full transition {{ request()->routeIs('monitoring.batches*') ? 'bg-[#ff6b3d] text-white font-medium shadow-md shadow-orange-500/20' : 'text-slate-300 hover:bg-white/5 hover:text-white' }}">Batch &amp; Expiry</a>
            </div>

            <!-- Master Data & Harga -->
            <div class="space-y-1">
                <div class="px-3 text-[10px] font-semibold uppercase tracking-wider text-slate-500">Master &amp; Harga</div>
                <a href="{{ route('master.items') }}" class="block px-3 py-2 rounded-full transition {{ request()->routeIs('master.items*') ? 'bg-[#ff6b3d] text-white font-medium shadow-md shadow-orange-500/20' : 'text-slate-300 hover:bg-white/5 hover:text-white' }}">Master Barang</a>
                @if($canViewPrices)
                    <a href="{{ route('master.prices') }}" class="block px-3 py-2 rounded-full transition {{ request()->routeIs('master.prices*') ? 'bg-[#ff6b3d] text-white font-medium shadow-md shadow-orange-500/20' : 'text-slate-300 hover:bg-white/5 hover:text-white' }}">Master Harga Beli</a>
                @endif
                <a href="{{ route('master.suppliers') }}" class="block px-3 py-2 rounded-full transition {{ request()->routeIs('master.suppliers*') ? 'bg-[#ff6b3d] text-white font-medium shadow-md shadow-orange-500/20' : 'text-slate-300 hover:bg-white/5 hover:text-white' }}">Supplier</a>
                <a href="{{ route('master.warehouses') }}" class="block px-3 py-2 rounded-full transition {{ request()->routeIs('master.warehouses*') ? 'bg-[#ff6b3d] text-white font-medium shadow-md shadow-orange-500/20' : 'text-slate-300 hover:bg-white/5 hover:text-white' }}">Gudang &amp; Rak</a>
                <a href="{{ route('master.hospital-units') }}" class="block px-3 py-2 rounded-full transition {{ request()->routeIs('master.hospital-units*') ? 'bg-[#ff6b3d] text-white font-medium shadow-md shadow-orange-500/20' : 'text-slate-300 hover:bg-white/5 hover:text-white' }}">Divisi / Unit RS</a>
                <a href="{{ route('master.categories-units') }}" class="block px-3 py-2 rounded-full transition {{ request()->routeIs('master.categories-units*') ? 'bg-[#ff6b3d] text-white font-medium shadow-md shadow-orange-500/20' : 'text-slate-300 hover:bg-white/5 hover:text-white' }}">Kategori &amp; Satuan</a>
                <a href="{{ route('master.parameters') }}" class="block px-3 py-2 rounded-full transition {{ request()->routeIs('master.parameters*') ? 'bg-[#ff6b3d] text-white font-medium shadow-md shadow-orange-500/20' : 'text-slate-300 hover:bg-white/5 hover:text-white' }}">Parameter ROP</a>
            </div>

            <!-- Laporan, Anti-Fraud & Sinkronisasi -->
            <div class="space-y-1">
                <div class="px-3 text-[10px] font-semibold uppercase tracking-wider text-slate-500">Laporan &amp; Kontrol</div>
                <a href="{{ route('reports.index') }}" class="block px-3 py-2 rounded-full transition {{ request()->routeIs('reports.index') ? 'bg-[#ff6b3d] text-white font-medium shadow-md shadow-orange-500/20' : 'text-slate-300 hover:bg-white/5 hover:text-white' }}">Laporan Stok</a>
                @if($canViewPrices)
                    <a href="{{ route('reports.financial') }}" class="block px-3 py-2 rounded-full transition {{ request()->routeIs('reports.financial') ? 'bg-[#ff6b3d] text-white font-medium shadow-md shadow-orange-500/20' : 'text-slate-300 hover:bg-white/5 hover:text-white' }}">Laporan Keuangan</a>
                @endif
                <a href="{{ route('analytics.index') }}" class="block px-3 py-2 rounded-full transition {{ request()->routeIs('analytics.*') ? 'bg-[#ff6b3d] text-white font-medium shadow-md shadow-orange-500/20' : 'text-slate-300 hover:bg-white/5 hover:text-white' }}">Analitik KPI</a>
                <a href="{{ route('monitoring.fraud') }}" class="block px-3 py-2 rounded-full transition {{ request()->routeIs('monitoring.fraud') ? 'bg-[#ff6b3d] text-white font-medium shadow-md shadow-orange-500/20' : 'text-slate-300 hover:bg-white/5 hover:text-white' }}">Anti-Fraud &amp; Selisih</a>
                <a href="{{ route('integrations.simrs') }}" class="block px-3 py-2 rounded-full transition {{ request()->routeIs('integrations.simrs') ? 'bg-[#ff6b3d] text-white font-medium shadow-md shadow-orange-500/20' : 'text-slate-300 hover:bg-white/5 hover:text-white' }}">Sinkronisasi SIMRS</a>
                <a href="{{ route('settings.audit-logs') }}" class="block px-3 py-2 rounded-full transition {{ request()->routeIs('settings.audit-logs') ? 'bg-[#ff6b3d] text-white font-medium shadow-md shadow-orange-500/20' : 'text-slate-300 hover:bg-white/5 hover:text-white' }}">Audit Trail</a>
                <a href="{{ route('settings.index') }}" class="block px-3 py-2 rounded-full transition {{ request()->routeIs('settings.index') ? 'bg-[#ff6b3d] text-white font-medium shadow-md shadow-orange-500/20' : 'text-slate-300 hover:bg-white/5 hover:text-white' }}">Pengaturan Role</a>
            </div>
        </nav>
    </aside>

    <!-- Main Content Canvas -->
    <div class="flex-1 flex flex-col min-w-0">
        <!-- Clean Top Header -->
        <header class="no-print bg-white/90 backdrop-blur border-b border-slate-200/80 px-6 py-3.5 flex flex-wrap items-center justify-between gap-4 sticky top-0 z-20">
            <div class="flex items-center gap-3">
                <button type="button" onclick="toggleSidebar()" title="Tampilkan / Sembunyikan Menu" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-[#f4f6f9] hover:bg-slate-200/70 border border-slate-200 text-xs font-semibold text-slate-700 transition cursor-pointer">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16"/></svg>
                    <span>Menu</span>
                </button>
                <h1 class="text-lg font-bold text-slate-900 tracking-tight">@yield('header', 'Dashboard Logistik')</h1>
                @hasSection('subheader')
                    <span class="hidden md:inline-block text-xs text-slate-400">•</span>
                    <span class="hidden md:inline-block text-xs text-slate-500 truncate max-w-md">@yield('subheader')</span>
                @endif
            </div>

            <div class="flex flex-wrap items-center gap-2.5">
                @if($demoSwitchUsers->isNotEmpty())
                    <form method="POST" action="{{ route('auth.quick-switch') }}" class="flex items-center gap-2 bg-[#f4f6f9] border border-slate-200 rounded-full px-3 py-1.5">
                        @csrf
                        <span class="text-[11px] font-semibold text-slate-500">Peran:</span>
                        <select id="quick_role_user_id" name="user_id" onchange="this.form.submit()" class="text-xs bg-transparent font-semibold text-slate-800 focus:outline-none cursor-pointer">
                            @foreach($demoSwitchUsers as $u)
                                <option value="{{ $u->id }}" @selected($currentUser?->id === $u->id)>
                                    {{ $u->roleEnum()->label() }} — {{ $u->name }}
                                </option>
                            @endforeach
                        </select>
                    </form>
                @endif

                <a href="{{ route('monitoring.alerts') }}" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-xs font-semibold border transition {{ $criticalAlertCount > 0 ? 'bg-rose-50 border-rose-200 text-rose-700' : 'bg-[#f4f6f9] border-slate-200 text-slate-700' }}">
                    <span class="w-2 h-2 rounded-full {{ $criticalAlertCount > 0 ? 'bg-rose-500 animate-pulse' : 'bg-emerald-500' }}"></span>
                    <span>{{ $activeAlertCount }} Alert</span>
                </a>

                @if($currentUser)
                    <div class="flex items-center gap-2 pl-2 border-l border-slate-200">
                        <div class="w-8 h-8 rounded-full bg-slate-900 text-white flex items-center justify-center text-xs font-bold">
                            {{ strtoupper(substr($currentUser->name, 0, 2)) }}
                        </div>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="px-3 py-1.5 rounded-full text-xs font-medium text-slate-600 hover:text-rose-700 hover:bg-rose-50 border border-slate-200 transition cursor-pointer">
                                Keluar
                            </button>
                        </form>
                    </div>
                @endif
            </div>
        </header>

        <!-- Flash Alerts -->
        <div class="px-6 pt-4 space-y-2 no-print">
            @if(session('success'))
                <div class="rounded-2xl bg-emerald-50 border border-emerald-200 px-4 py-2.5 text-xs font-medium text-emerald-800">
                    {{ session('success') }}
                </div>
            @endif
            @if(session('error'))
                <div class="rounded-2xl bg-rose-50 border border-rose-200 px-4 py-2.5 text-xs font-medium text-rose-800">
                    {{ session('error') }}
                </div>
            @endif
            @if(session('info'))
                <div class="rounded-2xl bg-sky-50 border border-sky-200 px-4 py-2.5 text-xs font-medium text-sky-800">
                    {{ session('info') }}
                </div>
            @endif
            @if($errors->any())
                <div class="rounded-2xl bg-rose-50 border border-rose-200 px-4 py-2.5 text-xs text-rose-800">
                    <ul class="list-disc list-inside space-y-0.5">
                        @foreach($errors->all() as $err)
                            <li>{{ $err }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </div>

        <main class="flex-1 p-6 space-y-5">
            @yield('content')
        </main>
    </div>
</div>
<script>
    (function () {
        const sidebar = document.getElementById('app-sidebar');
        if (sidebar && localStorage.getItem('simrs_sidebar_collapsed') === '1') {
            sidebar.classList.add('is-collapsed');
        }
    })();

    function toggleSidebar() {
        const sidebar = document.getElementById('app-sidebar');
        if (!sidebar) return;
        if (window.innerWidth >= 1024) {
            const collapsed = sidebar.classList.toggle('is-collapsed');
            localStorage.setItem('simrs_sidebar_collapsed', collapsed ? '1' : '0');
        } else {
            sidebar.classList.toggle('hidden');
        }
    }
</script>
</body>
</html>
