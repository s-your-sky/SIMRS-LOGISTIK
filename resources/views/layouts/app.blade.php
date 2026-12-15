<!DOCTYPE html>
<html lang="id" class="h-full bg-app-bg">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'SIMRS Logistik') — Smart Inventory</title>
    <script>
        (function () {
            const fs = parseInt(localStorage.getItem('simrs_font_size_px') || '16', 10);
            if (!isNaN(fs) && fs >= 12 && fs <= 26) {
                document.documentElement.style.fontSize = fs + 'px';
            }
        })();
    </script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        @media print {
            .no-print { display: none !important; }
            main { padding: 0 !important; }
        }
        @media (min-width: 1024px) {
            #app-sidebar.is-collapsed { display: none !important; }
        }
        .ai-tour-highlight {
            position: relative !important;
            z-index: 60 !important;
            outline: 4px solid #ff6b3d !important;
            outline-offset: 4px !important;
            border-radius: 1rem !important;
            box-shadow: 0 0 0 9999px rgba(15, 23, 42, 0.48) !important;
            background-color: #ffffff;
        }
    </style>
</head>
<body class="h-full font-sans text-slate-800 antialiased bg-app-bg">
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
    <!-- Mobile Sidebar Backdrop -->
    <div id="sidebar-backdrop"
        class="no-print fixed inset-0 z-30 bg-slate-900/50 backdrop-blur-[1px] hidden lg:hidden"
        aria-hidden="true"></div>

    <!-- Dark Slate Sidebar -->
    <aside id="app-sidebar" class="no-print fixed inset-y-0 left-0 z-40 w-64 max-w-[85vw] -translate-x-full transition-transform duration-200 ease-in-out lg:sticky lg:top-0 lg:bottom-auto lg:h-screen lg:translate-x-0 bg-[#1d2128] text-slate-300 flex-shrink-0 flex flex-col">
        <!-- Brand / User Profile Card -->
        <div class="px-4 pt-5 pb-4 border-b border-white/10 flex items-center justify-between gap-2">
            <a href="{{ route('dashboard') }}" class="flex-1 flex items-center gap-3 px-2 py-2 rounded-2xl bg-white/5 border border-white/10 min-w-0">
                <div class="w-9 h-9 rounded-xl bg-main flex items-center justify-center text-slate-900 font-extrabold text-sm shadow-sm flex-shrink-0">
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

        @php
            $roleVal = $roleEnum?->value ?? '';
            $hasFullMenu = in_array($roleVal, ['admin', 'kepala_logistik', 'auditor', 'manajemen'], true);
            $isUnitRole = in_array($roleVal, ['petugas_unit', 'kepala_unit'], true);
            $isWarehouseRole = $roleVal === 'petugas_gudang';
            $isProcurementRole = $roleVal === 'petugas_pengadaan';
        @endphp

        <nav class="flex-1 overflow-y-auto px-3 py-4 space-y-4 text-xs">
            <!-- Overview -->
            <div class="space-y-1">
                <div class="px-3 text-[10px] font-semibold uppercase tracking-wider text-slate-500">Utama</div>
                <a href="{{ route('dashboard') }}" class="flex items-center justify-between px-3 py-2.5 rounded-full font-medium transition {{ request()->routeIs('dashboard') ? 'bg-main text-slate-900 font-semibold shadow-sm' : 'text-slate-300 hover:bg-white/5 hover:text-white' }}">
                    <span>Dashboard</span>
                    @if($criticalAlertCount > 0 && ! $isUnitRole)
                        <span class="px-2 py-0.5 text-[10px] rounded-full bg-rose-500 text-white font-bold">{{ $criticalAlertCount }}</span>
                    @endif
                </a>
                @if(! $isUnitRole)
                    <a href="{{ route('monitoring.alerts') }}" class="flex items-center justify-between px-3 py-2 rounded-full font-medium transition {{ request()->routeIs('monitoring.alerts*') ? 'bg-[#ff6b3d] text-white shadow-md shadow-orange-500/20' : 'text-slate-300 hover:bg-white/5 hover:text-white' }}">
                        <span>Alerts &amp; ROP</span>
                        @if($activeAlertCount > 0)
                            <span class="px-2 py-0.5 text-[10px] rounded-full {{ request()->routeIs('monitoring.alerts*') ? 'bg-white text-[#ff6b3d]' : 'bg-rose-500/20 text-rose-300' }} font-bold">{{ $activeAlertCount }}</span>
                        @endif
                    </a>
                @endif
            </div>

            <!-- Operasional Unit & Distribusi -->
            @if($hasFullMenu || $isUnitRole || $isWarehouseRole)
                <div class="space-y-1">
                    <div class="px-3 text-[10px] font-semibold uppercase tracking-wider text-slate-500">Operasional</div>
                    <a href="{{ route('requisitions.index') }}" class="flex items-center justify-between px-3 py-2 rounded-full transition {{ request()->routeIs('requisitions.*') ? 'bg-[#ff6b3d] text-white font-medium shadow-md shadow-orange-500/20' : 'text-slate-300 hover:bg-white/5 hover:text-white' }}">
                        <span>Permintaan Unit</span>
                        @if($pendingReqCount > 0)
                            <span class="px-2 py-0.5 text-[10px] rounded-full bg-amber-400 text-slate-950 font-bold">{{ $pendingReqCount }}</span>
                        @endif
                    </a>
                    <a href="{{ route('distributions.index') }}" class="flex items-center justify-between px-3 py-2 rounded-full transition {{ request()->routeIs('distributions.*') ? 'bg-[#ff6b3d] text-white font-medium shadow-md shadow-orange-500/20' : 'text-slate-300 hover:bg-white/5 hover:text-white' }}">
                        <span>{{ $isUnitRole ? 'Penerimaan Unit' : 'Distribusi FEFO' }}</span>
                        @if($inTransitCount > 0)
                            <span class="px-2 py-0.5 text-[10px] rounded-full bg-sky-400 text-slate-950 font-bold">{{ $inTransitCount }}</span>
                        @endif
                    </a>
                    <a href="{{ route('returns.index') }}" class="block px-3 py-2 rounded-full transition {{ request()->routeIs('returns.*') ? 'bg-[#ff6b3d] text-white font-medium shadow-md shadow-orange-500/20' : 'text-slate-300 hover:bg-white/5 hover:text-white' }}">Retur Barang</a>
                    @if($hasFullMenu || $isUnitRole)
                        <a href="{{ route('unit-stocks.index') }}" class="block px-3 py-2 rounded-full transition {{ request()->routeIs('unit-stocks.index') ? 'bg-[#ff6b3d] text-white font-medium shadow-md shadow-orange-500/20' : 'text-slate-300 hover:bg-white/5 hover:text-white' }}">{{ $isUnitRole ? 'Stok Unit Saya' : 'Stok Divisi / Unit' }}</a>
                        <a href="{{ route('unit-stocks.consumptions') }}" class="block px-3 py-2 rounded-full transition {{ request()->routeIs('unit-stocks.consumptions*') ? 'bg-[#ff6b3d] text-white font-medium shadow-md shadow-orange-500/20' : 'text-slate-300 hover:bg-white/5 hover:text-white' }}">Pemakaian Unit</a>
                    @endif
                </div>
            @endif

            <!-- Pengadaan -->
            @if($hasFullMenu || $isProcurementRole)
                <div class="space-y-1">
                    <div class="px-3 text-[10px] font-semibold uppercase tracking-wider text-slate-500">Pengadaan</div>
                    <a href="{{ route('procurement.planning') }}" class="block px-3 py-2 rounded-full transition {{ request()->routeIs('procurement.planning*') ? 'bg-[#ff6b3d] text-white font-medium shadow-md shadow-orange-500/20' : 'text-slate-300 hover:bg-white/5 hover:text-white' }}">Perencanaan ROP</a>
                    <a href="{{ route('procurement.prs') }}" class="block px-3 py-2 rounded-full transition {{ request()->routeIs('procurement.prs*') ? 'bg-[#ff6b3d] text-white font-medium shadow-md shadow-orange-500/20' : 'text-slate-300 hover:bg-white/5 hover:text-white' }}">Purchase Requisition</a>
                    <a href="{{ route('procurement.pos') }}" class="block px-3 py-2 rounded-full transition {{ request()->routeIs('procurement.pos*') ? 'bg-[#ff6b3d] text-white font-medium shadow-md shadow-orange-500/20' : 'text-slate-300 hover:bg-white/5 hover:text-white' }}">Purchase Order</a>
                </div>
            @endif

            <!-- Gudang & Batch -->
            @if($hasFullMenu || $isWarehouseRole)
                <div class="space-y-1">
                    <div class="px-3 text-[10px] font-semibold uppercase tracking-wider text-slate-500">Gudang</div>
                    <a href="{{ route('receipts.index') }}" class="block px-3 py-2 rounded-full transition {{ request()->routeIs('receipts.*') ? 'bg-[#ff6b3d] text-white font-medium shadow-md shadow-orange-500/20' : 'text-slate-300 hover:bg-white/5 hover:text-white' }}">Penerimaan (GR)</a>
                    <a href="{{ route('warehouse.stocks') }}" class="block px-3 py-2 rounded-full transition {{ request()->routeIs('warehouse.stocks') ? 'bg-[#ff6b3d] text-white font-medium shadow-md shadow-orange-500/20' : 'text-slate-300 hover:bg-white/5 hover:text-white' }}">Stok Gudang</a>
                    <a href="{{ route('warehouse.stock-cards') }}" class="block px-3 py-2 rounded-full transition {{ request()->routeIs('warehouse.stock-cards*') ? 'bg-[#ff6b3d] text-white font-medium shadow-md shadow-orange-500/20' : 'text-slate-300 hover:bg-white/5 hover:text-white' }}">Kartu Stok</a>
                    <a href="{{ route('warehouse.transfers') }}" class="block px-3 py-2 rounded-full transition {{ request()->routeIs('warehouse.transfers*') ? 'bg-[#ff6b3d] text-white font-medium shadow-md shadow-orange-500/20' : 'text-slate-300 hover:bg-white/5 hover:text-white' }}">Mutasi Gudang</a>
                    <a href="{{ route('warehouse.opnames') }}" class="block px-3 py-2 rounded-full transition {{ request()->routeIs('warehouse.opnames*') ? 'bg-[#ff6b3d] text-white font-medium shadow-md shadow-orange-500/20' : 'text-slate-300 hover:bg-white/5 hover:text-white' }}">Stok Opname</a>
                    <a href="{{ route('monitoring.batches') }}" class="block px-3 py-2 rounded-full transition {{ request()->routeIs('monitoring.batches*') ? 'bg-[#ff6b3d] text-white font-medium shadow-md shadow-orange-500/20' : 'text-slate-300 hover:bg-white/5 hover:text-white' }}">Batch &amp; Expiry</a>
                </div>
            @endif

            <!-- Master Data & Harga -->
            @if($hasFullMenu || $isWarehouseRole || $isProcurementRole)
                <div class="space-y-1">
                    <div class="px-3 text-[10px] font-semibold uppercase tracking-wider text-slate-500">Master Data</div>
                    <a href="{{ route('master.items') }}" class="block px-3 py-2 rounded-full transition {{ request()->routeIs('master.items*') ? 'bg-[#ff6b3d] text-white font-medium shadow-md shadow-orange-500/20' : 'text-slate-300 hover:bg-white/5 hover:text-white' }}">Master Barang</a>
                    @if($canViewPrices)
                        <a href="{{ route('master.prices') }}" class="block px-3 py-2 rounded-full transition {{ request()->routeIs('master.prices*') ? 'bg-[#ff6b3d] text-white font-medium shadow-md shadow-orange-500/20' : 'text-slate-300 hover:bg-white/5 hover:text-white' }}">Master Harga Beli</a>
                    @endif
                    @if($hasFullMenu || $isProcurementRole)
                        <a href="{{ route('master.suppliers') }}" class="block px-3 py-2 rounded-full transition {{ request()->routeIs('master.suppliers*') ? 'bg-[#ff6b3d] text-white font-medium shadow-md shadow-orange-500/20' : 'text-slate-300 hover:bg-white/5 hover:text-white' }}">Supplier</a>
                        <a href="{{ route('master.parameters') }}" class="block px-3 py-2 rounded-full transition {{ request()->routeIs('master.parameters*') ? 'bg-[#ff6b3d] text-white font-medium shadow-md shadow-orange-500/20' : 'text-slate-300 hover:bg-white/5 hover:text-white' }}">Parameter ROP</a>
                    @endif
                    @if($hasFullMenu || $isWarehouseRole)
                        <a href="{{ route('master.warehouses') }}" class="block px-3 py-2 rounded-full transition {{ request()->routeIs('master.warehouses*') ? 'bg-[#ff6b3d] text-white font-medium shadow-md shadow-orange-500/20' : 'text-slate-300 hover:bg-white/5 hover:text-white' }}">Gudang &amp; Rak</a>
                    @endif
                    @if($hasFullMenu)
                        <a href="{{ route('master.hospital-units') }}" class="block px-3 py-2 rounded-full transition {{ request()->routeIs('master.hospital-units*') ? 'bg-[#ff6b3d] text-white font-medium shadow-md shadow-orange-500/20' : 'text-slate-300 hover:bg-white/5 hover:text-white' }}">Divisi / Unit RS</a>
                        <a href="{{ route('master.categories-units') }}" class="block px-3 py-2 rounded-full transition {{ request()->routeIs('master.categories-units*') ? 'bg-[#ff6b3d] text-white font-medium shadow-md shadow-orange-500/20' : 'text-slate-300 hover:bg-white/5 hover:text-white' }}">Kategori &amp; Satuan</a>
                    @endif
                </div>
            @endif

            <!-- Laporan, Anti-Fraud & Sinkronisasi (Admin, Kepala Logistik, Auditor, Manajemen + Laporan untuk Pengadaan/Gudang) -->
            @if($hasFullMenu || $isProcurementRole || $isWarehouseRole)
                <div class="space-y-1">
                    <div class="px-3 text-[10px] font-semibold uppercase tracking-wider text-slate-500">Laporan &amp; Kontrol</div>
                    <a href="{{ route('reports.index') }}" class="block px-3 py-2 rounded-full transition {{ request()->routeIs('reports.index') ? 'bg-[#ff6b3d] text-white font-medium shadow-md shadow-orange-500/20' : 'text-slate-300 hover:bg-white/5 hover:text-white' }}">Laporan Stok</a>
                    @if($canViewPrices)
                        <a href="{{ route('reports.financial') }}" class="block px-3 py-2 rounded-full transition {{ request()->routeIs('reports.financial') ? 'bg-[#ff6b3d] text-white font-medium shadow-md shadow-orange-500/20' : 'text-slate-300 hover:bg-white/5 hover:text-white' }}">Laporan Keuangan</a>
                    @endif
                    @if($hasFullMenu)
                        <a href="{{ route('analytics.index') }}" class="block px-3 py-2 rounded-full transition {{ request()->routeIs('analytics.*') ? 'bg-[#ff6b3d] text-white font-medium shadow-md shadow-orange-500/20' : 'text-slate-300 hover:bg-white/5 hover:text-white' }}">Analitik KPI</a>
                        <a href="{{ route('monitoring.fraud') }}" class="block px-3 py-2 rounded-full transition {{ request()->routeIs('monitoring.fraud') ? 'bg-[#ff6b3d] text-white font-medium shadow-md shadow-orange-500/20' : 'text-slate-300 hover:bg-white/5 hover:text-white' }}">Anti-Fraud &amp; Selisih</a>
                        <a href="{{ route('integrations.simrs') }}" class="block px-3 py-2 rounded-full transition {{ request()->routeIs('integrations.simrs') ? 'bg-[#ff6b3d] text-white font-medium shadow-md shadow-orange-500/20' : 'text-slate-300 hover:bg-white/5 hover:text-white' }}">Sinkronisasi SIMRS</a>
                        <a href="{{ route('settings.audit-logs') }}" class="block px-3 py-2 rounded-full transition {{ request()->routeIs('settings.audit-logs') ? 'bg-[#ff6b3d] text-white font-medium shadow-md shadow-orange-500/20' : 'text-slate-300 hover:bg-white/5 hover:text-white' }}">Audit Trail</a>
                        <a href="{{ route('settings.index') }}" class="block px-3 py-2 rounded-full transition {{ request()->routeIs('settings.index') ? 'bg-[#ff6b3d] text-white font-medium shadow-md shadow-orange-500/20' : 'text-slate-300 hover:bg-white/5 hover:text-white' }}">Pengaturan Role</a>
                    @endif
                </div>
            @endif
        </nav>
    </aside>

    <!-- Main Content Canvas -->
    <div class="flex-1 flex flex-col min-w-0">
        <!-- Clean Top Header -->
        <header class="no-print bg-white/90 backdrop-blur border-b border-slate-200/80 px-6 py-3.5 flex flex-wrap items-center justify-between gap-4 sticky top-0 z-20">
            <div class="flex items-center gap-3">
                <button type="button" id="sidebar-open-btn" onclick="toggleSidebar()" aria-controls="app-sidebar" aria-expanded="false" title="Tampilkan / Sembunyikan Menu" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-main hover:bg-main-hover border border-main text-xs font-semibold text-slate-900 transition cursor-pointer">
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
                <!-- Font Size Adjuster (Step +/- & Reset) -->
                <div class="flex items-center gap-0.5 bg-[#f4f6f9] border border-slate-200 rounded-full p-0.5 text-[11px] font-bold" title="Ukuran Tulisan">
                    <button type="button" onclick="adjustAppFontSize(-2)" class="px-2.5 py-1 rounded-full text-slate-700 hover:bg-white transition cursor-pointer" title="Perkecil Tulisan">A-</button>
                    <button type="button" onclick="resetAppFontSize()" id="fs-reset-btn" class="px-2.5 py-1 rounded-full text-slate-800 hover:bg-white transition cursor-pointer" title="Ukuran Normal (16px)">A</button>
                    <button type="button" onclick="adjustAppFontSize(2)" class="px-2.5 py-1 rounded-full text-slate-700 hover:bg-white transition cursor-pointer" title="Perbesar Tulisan">A+</button>
                </div>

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

                @if(! $isUnitRole)
                    <a href="{{ route('monitoring.alerts') }}" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-xs font-semibold border transition {{ $criticalAlertCount > 0 ? 'bg-rose-50 border-rose-200 text-rose-700' : 'bg-[#f4f6f9] border-slate-200 text-slate-700' }}">
                        <span class="w-2 h-2 rounded-full {{ $criticalAlertCount > 0 ? 'bg-rose-500 animate-pulse' : 'bg-emerald-500' }}"></span>
                        <span>{{ $activeAlertCount }} Alert</span>
                    </a>
                @endif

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

<!-- Floating AI Robot Pop-Up (Bottom Right) -->
<div id="ai-floating-widget" class="no-print fixed bottom-5 right-5 z-50 flex flex-col items-end gap-3">
    <!-- Pop-up Chat Panel -->
    <div id="ai-popup-panel" class="hidden w-[350px] sm:w-[400px] bg-white rounded-3xl shadow-2xl border border-slate-200/90 overflow-hidden flex flex-col max-h-[540px]">
        <!-- Header -->
        <div class="px-4 py-3.5 bg-[#1d2128] text-white flex items-center justify-between">
            <div class="flex items-center gap-2.5">
                <img src="{{ asset('images/ai-robot.jpg') }}" alt="AI Robot" class="w-9 h-9 rounded-full object-cover bg-white border border-white/20">
                <div>
                    <div class="text-xs font-bold">Asisten AI Logistik</div>
                    <div class="text-[10px] text-emerald-400 font-semibold">Asisten Pintar • Panduan &amp; Otomasi</div>
                </div>
            </div>
            <button type="button" onclick="toggleAiPopup()" title="Tutup" class="w-7 h-7 rounded-full bg-white/10 hover:bg-white/20 text-white flex items-center justify-center text-xs font-bold cursor-pointer">
                ✕
            </button>
        </div>

        <!-- Quick Guide & Automation Chips -->
        <div class="px-3.5 py-2.5 bg-[#f4f6f9] border-b border-slate-200/70 flex flex-wrap gap-1.5 text-[10px]">
            <button type="button" onclick="sendAiQuick('Bagaimana cara memesan barang untuk unit?')" class="px-2.5 py-1 rounded-full bg-white border border-slate-200 text-slate-700 font-semibold hover:border-[#ff6b3d] cursor-pointer">Cara pesan barang?</button>
            <button type="button" onclick="sendAiQuick('Bagaimana cara melakukan stok opname?')" class="px-2.5 py-1 rounded-full bg-white border border-slate-200 text-slate-700 font-semibold hover:border-[#ff6b3d] cursor-pointer">Cara stok opname?</button>
            <button type="button" onclick="sendAiQuick('Cek stok masker bedah dan sarung tangan di gudang')" class="px-2.5 py-1 rounded-full bg-white border border-slate-200 text-slate-700 font-semibold hover:border-[#ff6b3d] cursor-pointer">Cek stok gudang</button>
            <button type="button" onclick="sendAiQuick('Pesan 10 box masker bedah untuk IGD')" class="px-2.5 py-1 rounded-full bg-orange-50 border border-orange-200 text-[#ff6b3d] font-semibold hover:bg-orange-100 cursor-pointer">Pesan 10 masker IGD</button>
        </div>

        <!-- Messages -->
        <div id="ai-popup-messages" class="flex-1 overflow-y-auto p-4 space-y-3 bg-[#f8fafc] text-xs min-h-[220px]">
            <div class="flex items-start gap-2">
                <img src="{{ asset('images/ai-robot.jpg') }}" alt="AI" class="w-7 h-7 rounded-full object-cover bg-white border border-slate-200 flex-shrink-0">
                <div class="bg-white border border-slate-200/80 rounded-2xl px-3.5 py-2.5 text-slate-700 shadow-2xs">
                    Halo! Saya Asisten AI SIMRS. Tanya cara pakai fitur atau ketik perintah pesan/input/cek stok.
                </div>
            </div>
        </div>

        <!-- Input -->
        <form id="ai-popup-form" onsubmit="submitAiPopup(event)" class="p-3 bg-white border-t border-slate-100 flex items-center gap-2 text-xs">
            <input id="ai-popup-input" type="text" required placeholder="Tanya cara pakai atau perintah stok..."
                   class="flex-1 rounded-full border border-slate-200 bg-[#f4f6f9] px-3.5 py-2 focus:bg-white focus:border-[#ff6b3d] focus:outline-none">
            <button id="ai-popup-send" type="submit" class="px-4 py-2 rounded-full bg-[#ff6b3d] hover:bg-[#e85a2c] text-white font-bold cursor-pointer">
                Kirim
            </button>
        </form>
    </div>

    <!-- Floating Robot Trigger Button -->
    <button id="ai-robot-trigger" type="button" onclick="toggleAiPopup()" title="Buka Asisten AI"
            class="w-15 h-15 rounded-full bg-white border-2 border-[#ff6b3d] shadow-xl hover:scale-105 transition flex items-center justify-center relative cursor-pointer overflow-hidden">
        <img src="{{ asset('images/ai-robot.jpg') }}" alt="Asisten AI" class="w-full h-full object-cover">
        <span class="absolute top-1 right-1 w-3 h-3 rounded-full bg-emerald-500 border-2 border-white"></span>
    </button>
</div>

<script>
    (function () {
        const sidebar = document.getElementById('app-sidebar');
        if (sidebar && window.innerWidth >= 1024 && localStorage.getItem('simrs_sidebar_collapsed') === '1') {
            sidebar.classList.add('is-collapsed');
        }
    })();

    function applyAppFontSize(px) {
        const clamped = Math.max(12, Math.min(26, px));
        document.documentElement.style.fontSize = clamped + 'px';
        localStorage.setItem('simrs_font_size_px', String(clamped));
        const resetBtn = document.getElementById('fs-reset-btn');
        if (resetBtn) {
            const isNormal = clamped === 16;
            resetBtn.classList.toggle('bg-slate-900', isNormal);
            resetBtn.classList.toggle('text-white', isNormal);
            resetBtn.textContent = isNormal ? 'A' : Math.round((clamped / 16) * 100) + '%';
        }
    }

    function adjustAppFontSize(delta) {
        const current = parseInt(localStorage.getItem('simrs_font_size_px') || '16', 10) || 16;
        applyAppFontSize(current + delta);
    }

    function resetAppFontSize() {
        applyAppFontSize(16);
    }

    (function () {
        const currentFs = parseInt(localStorage.getItem('simrs_font_size_px') || '16', 10) || 16;
        applyAppFontSize(currentFs);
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

    function toggleAiPopup() {
        const panel = document.getElementById('ai-popup-panel');
        if (!panel) return;
        panel.classList.toggle('hidden');
        if (!panel.classList.contains('hidden')) {
            document.getElementById('ai-popup-input')?.focus();
        }
    }

    function sendAiQuick(text) {
        const input = document.getElementById('ai-popup-input');
        if (!input) return;
        input.value = text;
        document.getElementById('ai-popup-form')?.requestSubmit();
    }

    function appendAiBubble(html, isUser = false) {
        const box = document.getElementById('ai-popup-messages');
        if (!box) return;
        const wrap = document.createElement('div');
        wrap.className = isUser ? 'flex justify-end' : 'flex items-start gap-2';
        if (isUser) {
            wrap.innerHTML = `<div class="max-w-[82%] bg-slate-900 text-white rounded-2xl px-3.5 py-2">${html}</div>`;
        } else {
            wrap.innerHTML = `
                <img src="{{ asset('images/ai-robot.jpg') }}" alt="AI" class="w-7 h-7 rounded-full object-cover bg-white border border-slate-200 flex-shrink-0">
                <div class="max-w-[85%] bg-white border border-slate-200/80 rounded-2xl px-3.5 py-2.5 text-slate-700 shadow-2xs space-y-2">${html}</div>
            `;
        }
        box.appendChild(wrap);
        box.scrollTop = box.scrollHeight;
    }

    async function submitAiPopup(e) {
        e.preventDefault();
        const input = document.getElementById('ai-popup-input');
        const btn = document.getElementById('ai-popup-send');
        const prompt = input.value.trim();
        if (!prompt) return;

        const escapeHtml = (s) => String(s).replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m]));
        appendAiBubble(escapeHtml(prompt), true);
        input.value = '';
        btn.disabled = true;
        btn.textContent = '...';

        try {
            const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            const res = await fetch("{{ route('ai.chat') }}", {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrf,
                },
                body: JSON.stringify({ prompt }),
            });
            const data = await res.json();
            let bodyHtml = `<div class="whitespace-pre-line">${escapeHtml(data.reply || 'Selesai.')}</div>`;

            if (data.ok && data.action === 'guide' && data.guide_url) {
                bodyHtml += `
                    <div class="mt-2 pt-2 border-t border-slate-100">
                        <a href="${escapeHtml(data.guide_url)}" class="block text-center w-full py-2 px-3 rounded-full bg-[#ff6b3d] hover:bg-[#e85a2c] text-white font-bold text-[11px] transition">
                            Buka &amp; Pandu di Layar →
                        </a>
                    </div>
                `;
            }

            if (data.ok && data.action && !['guide', 'check_stock'].includes(data.action) && Array.isArray(data.items) && data.items.length > 0) {
                const itemsInputs = data.items.map((it, idx) => `
                    <input type="hidden" name="items[${idx}][item_id]" value="${it.item_id}">
                    <input type="hidden" name="items[${idx}][qty]" value="${it.qty}">
                    <input type="hidden" name="items[${idx}][batch_number]" value="${escapeHtml(it.batch_number || '')}">
                    <div class="text-[11px] font-semibold text-slate-800">• ${escapeHtml(it.item_name)}: ${it.qty} ${escapeHtml(it.unit_name)}</div>
                `).join('');

                bodyHtml += `
                    <form method="POST" action="{{ route('ai.execute') }}" class="mt-2 pt-2 border-t border-slate-100 space-y-1.5">
                        <input type="hidden" name="_token" value="${csrf}">
                        <input type="hidden" name="action" value="${escapeHtml(data.action)}">
                        <input type="hidden" name="unit_id" value="${data.unit_id || ''}">
                        <input type="hidden" name="warehouse_id" value="${data.warehouse_id || ''}">
                        <input type="hidden" name="urgency" value="${escapeHtml(data.urgency || 'normal')}">
                        <input type="hidden" name="reason" value="${escapeHtml(data.reason || prompt)}">
                        ${itemsInputs}
                        <button type="submit" class="w-full py-1.5 px-3 rounded-full bg-slate-900 hover:bg-slate-800 text-white font-bold text-[11px] cursor-pointer">
                            Konfirmasi &amp; Jalankan
                        </button>
                    </form>
                `;
            }

            appendAiBubble(bodyHtml, false);
        } catch (err) {
            appendAiBubble('Gagal menghubungi Asisten AI.', false);
        } finally {
            btn.disabled = false;
            btn.textContent = 'Kirim';
        }
    }

    // Interactive On-Screen Spotlight Tour
    const AI_TOURS = {
        requisition: [
            { selector: 'select[name="requesting_unit_id"]', title: '1. Pilih Unit / Divisi Pemohon', text: 'Pilih unit rumah sakit yang membutuhkan barang (misal IGD, Farmasi, Rawat Inap, CSSD).' },
            { selector: 'select[name="item_id"]', title: '2. Pilih Barang & Jumlah', text: 'Pilih nama barang, masukkan jumlah yang diminta, dan tentukan tingkat urgensi.' },
            { selector: 'form[action*="/requisitions"] button[type="submit"]', title: '3. Ajukan Permintaan', text: 'Klik tombol ini untuk mengirim permintaan agar di-ACC oleh Kepala Unit / Kepala Logistik.' },
            { selector: 'table', title: '4. Pantau Status & ACC', text: 'Permintaan yang sudah di-ACC akan muncul di sini dan siap diproses di menu Distribusi FEFO.' }
        ],
        opname: [
            { selector: 'form[action*="/warehouse/opnames"]', title: '1. Input Hasil Hitung Fisik', text: 'Pilih gudang, barang, dan masukkan jumlah stok fisik hasil hitung lapangan.' },
            { selector: 'table', title: '2. Cek Selisih & ACC Adjustment', text: 'Jika ada selisih sistem vs fisik, dokumen Adjustment wajib di-ACC Kepala Logistik.' }
        ],
        procurement: [
            { selector: 'table', title: '1. Cek Barang ≤ ROP', text: 'Centang barang yang statusnya Reorder / Kritis lalu klik Buat PR.' }
        ],
        reports: [
            { selector: 'form[action*="/reports"]', title: '1. Filter Laporan', text: 'Pilih jenis laporan (Stok Gudang/Divisi, Pengadaan, Opname) dan periode tanggal.' },
            { selector: 'a[href*="export-csv"]', title: '2. Unduh CSV / Cetak PDF', text: 'Klik tombol ini untuk mengunduh laporan ke Excel/CSV atau cetak PDF.' }
        ],
        prices: [
            { selector: 'table', title: '1. Update Harga Pembelian', text: 'Ubah harga satuan atau supplier utama lalu klik Simpan. Kenaikan ≥ 15% otomatis memicu Alert.' }
        ],
        fraud: [
            { selector: 'table', title: '1. Lacak Penarikan & Selisih', text: 'Semua penarikan stok, selisih opname, dan perubahan harga tercatat permanen di sini.' }
        ]
    };

    let activeTourSteps = [];
    let activeTourIdx = 0;

    function renderTourStep() {
        document.querySelectorAll('.ai-tour-highlight').forEach(el => el.classList.remove('ai-tour-highlight'));
        let card = document.getElementById('ai-tour-card');
        if (!activeTourSteps.length) {
            card?.remove();
            return;
        }
        const step = activeTourSteps[activeTourIdx];
        const target = document.querySelector(step.selector);
        if (target) {
            target.classList.add('ai-tour-highlight');
            target.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
        if (!card) {
            card = document.createElement('div');
            card.id = 'ai-tour-card';
            card.className = 'no-print fixed bottom-24 right-5 z-[70] w-80 bg-white rounded-3xl shadow-2xl border-2 border-[#ff6b3d] p-4 text-xs space-y-2.5';
            document.body.appendChild(card);
        }
        card.innerHTML = `
            <div class="flex items-center justify-between">
                <span class="px-2.5 py-0.5 rounded-full bg-orange-50 text-[#ff6b3d] font-bold text-[10px]">Panduan Layar • ${activeTourIdx + 1}/${activeTourSteps.length}</span>
                <button type="button" onclick="endAiTour()" class="text-slate-400 hover:text-slate-700 font-bold cursor-pointer">✕</button>
            </div>
            <div class="text-sm font-extrabold text-slate-900">${step.title}</div>
            <div class="text-slate-600 leading-relaxed">${step.text}</div>
            <div class="flex items-center justify-between pt-1">
                <button type="button" onclick="prevAiTour()" ${activeTourIdx === 0 ? 'disabled' : ''} class="px-3 py-1.5 rounded-full border border-slate-200 font-semibold text-slate-600 disabled:opacity-40 cursor-pointer">← Kembali</button>
                ${activeTourIdx < activeTourSteps.length - 1
                    ? '<button type="button" onclick="nextAiTour()" class="px-4 py-1.5 rounded-full bg-[#ff6b3d] text-white font-bold cursor-pointer">Lanjut →</button>'
                    : '<button type="button" onclick="endAiTour()" class="px-4 py-1.5 rounded-full bg-emerald-600 text-white font-bold cursor-pointer">Selesai ✓</button>'}
            </div>
        `;
    }

    function nextAiTour() { if (activeTourIdx < activeTourSteps.length - 1) { activeTourIdx++; renderTourStep(); } }
    function prevAiTour() { if (activeTourIdx > 0) { activeTourIdx--; renderTourStep(); } }
    function endAiTour() { activeTourSteps = []; renderTourStep(); }

    (function () {
        const params = new URLSearchParams(window.location.search);
        const tourKey = params.get('ai_tour');
        if (tourKey && AI_TOURS[tourKey]) {
            activeTourSteps = AI_TOURS[tourKey].filter(s => document.querySelector(s.selector));
            activeTourIdx = 0;
            if (activeTourSteps.length > 0) {
                setTimeout(renderTourStep, 250);
            }
        }
    })();
</script>
</body>
</html>
