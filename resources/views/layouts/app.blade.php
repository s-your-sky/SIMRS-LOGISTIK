<!DOCTYPE html>
<html lang="id" class="h-full bg-app-bg">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Modul Logistik SIMRS') — Smart Inventory RS</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        @media print {
            .no-print {
                display: none !important;
            }

            main {
                padding: 0 !important;
            }
        }
    </style>
</head>

<body class="h-full font-sans text-slate-800 antialiased">
    @php
        /** @var \App\Models\User|null $currentUser */
        $currentUser = auth()->user();
        $roleEnum = $currentUser?->roleEnum();
        $activeAlertCount = \App\Models\InventoryAlert::query()->whereIn('status', ['new', 'acknowledged', 'in_progress'])->count();
        $criticalAlertCount = \App\Models\InventoryAlert::query()->whereIn('status', ['new', 'acknowledged', 'in_progress'])->where('priority', 'critical')->count();
        $pendingReqCount = \App\Models\Requisition::query()->whereIn('status', ['submitted', 'waiting_approval'])->count();
        $inTransitCount = \App\Models\Delivery::query()->where('status', 'in_transit')->count();
        /** @var \Illuminate\Database\Eloquent\Collection<int, \App\Models\User> $demoSwitchUsers */
        $demoSwitchUsers = \App\Models\User::query()->with(['warehouse', 'hospitalUnit'])->where('is_active', true)->orderBy('id')->get();
    @endphp

    <div class="min-h-screen flex flex-col lg:flex-row">
        <!-- Mobile Sidebar Backdrop -->
        <div id="sidebar-backdrop"
            class="no-print fixed inset-0 z-30 bg-slate-900/50 backdrop-blur-[1px] hidden lg:hidden"
            aria-hidden="true"></div>

        <!-- Sidebar Navigasi (Bab 4 Struktur Menu) -->
        <aside id="app-sidebar"
            class="no-print fixed inset-y-0 left-0 z-40 w-72 max-w-[85vw] -translate-x-full transition-transform duration-200 ease-in-out lg:sticky lg:top-0 lg:bottom-auto lg:h-screen lg:translate-x-0 bg-slate-900 text-slate-200 shrink-0 flex flex-col border-r border-slate-800">
            <div class="px-5 py-4 border-b border-slate-800 flex items-center justify-between gap-2">
                <a href="{{ route('dashboard') }}" class="flex items-center gap-3 min-w-0">
                    <div
                        class="w-10 h-10 rounded-xl bg-main/20 border border-main/40 flex items-center justify-center text-main font-bold text-lg shrink-0">
                        RS
                    </div>
                    <div class="min-w-0">
                        <div class="text-sm font-bold tracking-wide text-white truncate">SIMRS LOGISTIK</div>
                        <div class="text-[11px] text-main truncate">Smart Inventory &amp; FEFO</div>
                    </div>
                </a>
                <button type="button" id="sidebar-close-btn" aria-label="Tutup menu navigasi"
                    class="lg:hidden inline-flex items-center justify-center w-8 h-8 rounded-lg text-slate-400 hover:text-white hover:bg-slate-800 transition cursor-pointer shrink-0">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <nav class="flex-1 overflow-y-auto px-3 py-4 space-y-5 text-xs">
                <!-- 1. Dashboard -->
                <div>
                    <div class="px-3 mb-1.5 text-[10px] font-semibold uppercase tracking-wider text-slate-400">Ringkasan
                        Utama</div>
                    <a href="{{ route('dashboard') }}"
                        class="flex items-center justify-between px-3 py-2 rounded-lg font-medium {{ request()->routeIs('dashboard') ? 'bg-main text-slate-900 font-semibold' : 'text-slate-300 hover:bg-slate-800' }}">
                        <span>Dashboard Logistik</span>
                        @if($criticalAlertCount > 0)
                            <span
                                class="px-1.5 py-0.5 text-[10px] rounded-full bg-rose-500 text-white font-bold">{{ $criticalAlertCount }}</span>
                        @endif
                    </a>
                </div>

                <!-- 2. Master Data -->
                <div>
                    <div class="px-3 mb-1.5 text-[10px] font-semibold uppercase tracking-wider text-slate-400">Master
                        Data</div>
                    <div class="space-y-0.5">
                        <a href="{{ route('master.items') }}"
                            class="block px-3 py-1.5 rounded-lg {{ request()->routeIs('master.items*') ? 'bg-main text-slate-900 font-semibold' : 'text-slate-300 hover:bg-slate-800' }}">Master
                            Barang</a>
                        <a href="{{ route('master.categories-units') }}"
                            class="block px-3 py-1.5 rounded-lg {{ request()->routeIs('master.categories-units*') ? 'bg-main text-slate-900 font-semibold' : 'text-slate-300 hover:bg-slate-800' }}">Kategori
                            &amp; Satuan</a>
                        <a href="{{ route('master.suppliers') }}"
                            class="block px-3 py-1.5 rounded-lg {{ request()->routeIs('master.suppliers*') ? 'bg-main text-slate-900 font-semibold' : 'text-slate-300 hover:bg-slate-800' }}">Master
                            Supplier</a>
                        <a href="{{ route('master.warehouses') }}"
                            class="block px-3 py-1.5 rounded-lg {{ request()->routeIs('master.warehouses*') ? 'bg-main text-slate-900 font-semibold' : 'text-slate-300 hover:bg-slate-800' }}">Gudang
                            &amp; Lokasi Rak</a>
                        <a href="{{ route('master.hospital-units') }}"
                            class="block px-3 py-1.5 rounded-lg {{ request()->routeIs('master.hospital-units*') ? 'bg-main text-slate-900 font-semibold' : 'text-slate-300 hover:bg-slate-800' }}">Unit
                            / Instalasi RS</a>
                        <a href="{{ route('master.parameters') }}"
                            class="block px-3 py-1.5 rounded-lg {{ request()->routeIs('master.parameters*') ? 'bg-main text-slate-900 font-semibold' : 'text-slate-300 hover:bg-slate-800' }}">Parameter
                            ROP &amp; Safety Stock</a>
                    </div>
                </div>

                <!-- 3. Permintaan & Distribusi -->
                <div>
                    <div class="px-3 mb-1.5 text-[10px] font-semibold uppercase tracking-wider text-slate-400">
                        Permintaan &amp; Distribusi</div>
                    <div class="space-y-0.5">
                        <a href="{{ route('requisitions.index') }}"
                            class="flex items-center justify-between px-3 py-1.5 rounded-lg {{ request()->routeIs('requisitions.*') ? 'bg-main text-slate-900 font-semibold' : 'text-slate-300 hover:bg-slate-800' }}">
                            <span>Permintaan Unit</span>
                            @if($pendingReqCount > 0)
                                <span
                                    class="px-1.5 py-0.5 text-[10px] rounded-full bg-amber-500 text-slate-950 font-bold">{{ $pendingReqCount }}</span>
                            @endif
                        </a>
                        <a href="{{ route('distributions.index') }}"
                            class="flex items-center justify-between px-3 py-1.5 rounded-lg {{ request()->routeIs('distributions.*') ? 'bg-main text-slate-900 font-semibold' : 'text-slate-300 hover:bg-slate-800' }}">
                            <span>Picking FEFO &amp; Distribusi</span>
                            @if($inTransitCount > 0)
                                <span
                                    class="px-1.5 py-0.5 text-[10px] rounded-full bg-sky-500 text-white font-bold">{{ $inTransitCount }}</span>
                            @endif
                        </a>
                        <a href="{{ route('returns.index') }}"
                            class="block px-3 py-1.5 rounded-lg {{ request()->routeIs('returns.*') ? 'bg-main text-slate-900 font-semibold' : 'text-slate-300 hover:bg-slate-800' }}">Retur
                            Unit &amp; Supplier</a>
                    </div>
                </div>

                <!-- 4. Pengadaan & Penerimaan -->
                <div>
                    <div class="px-3 mb-1.5 text-[10px] font-semibold uppercase tracking-wider text-slate-400">Pengadaan
                        &amp; Penerimaan</div>
                    <div class="space-y-0.5">
                        <a href="{{ route('procurement.planning') }}"
                            class="block px-3 py-1.5 rounded-lg {{ request()->routeIs('procurement.planning*') ? 'bg-main text-slate-900 font-semibold' : 'text-slate-300 hover:bg-slate-800' }}">Perencanaan
                            Kebutuhan</a>
                        <a href="{{ route('procurement.prs') }}"
                            class="block px-3 py-1.5 rounded-lg {{ request()->routeIs('procurement.prs*') ? 'bg-main text-slate-900 font-semibold' : 'text-slate-300 hover:bg-slate-800' }}">Purchase
                            Requisition (PR)</a>
                        <a href="{{ route('procurement.pos') }}"
                            class="block px-3 py-1.5 rounded-lg {{ request()->routeIs('procurement.pos*') ? 'bg-main text-slate-900 font-semibold' : 'text-slate-300 hover:bg-slate-800' }}">Purchase
                            Order (PO)</a>
                        <a href="{{ route('receipts.index') }}"
                            class="block px-3 py-1.5 rounded-lg {{ request()->routeIs('receipts.*') ? 'bg-main text-slate-900 font-semibold' : 'text-slate-300 hover:bg-slate-800' }}">Penerimaan
                            Barang (GR)</a>
                    </div>
                </div>

                <!-- 5. Manajemen Gudang & Stok Unit -->
                <div>
                    <div class="px-3 mb-1.5 text-[10px] font-semibold uppercase tracking-wider text-slate-400">Gudang
                        &amp; Stok Unit</div>
                    <div class="space-y-0.5">
                        <a href="{{ route('warehouse.stocks') }}"
                            class="block px-3 py-1.5 rounded-lg {{ request()->routeIs('warehouse.stocks') ? 'bg-main text-slate-900 font-semibold' : 'text-slate-300 hover:bg-slate-800' }}">Stok
                            Gudang</a>
                        <a href="{{ route('warehouse.stock-cards') }}"
                            class="block px-3 py-1.5 rounded-lg {{ request()->routeIs('warehouse.stock-cards*') ? 'bg-main text-slate-900 font-semibold' : 'text-slate-300 hover:bg-slate-800' }}">Kartu
                            Stok &amp; Koreksi</a>
                        <a href="{{ route('warehouse.transfers') }}"
                            class="block px-3 py-1.5 rounded-lg {{ request()->routeIs('warehouse.transfers*') ? 'bg-main text-slate-900 font-semibold' : 'text-slate-300 hover:bg-slate-800' }}">Mutasi
                            Antar-Gudang</a>
                        <a href="{{ route('warehouse.opnames') }}"
                            class="block px-3 py-1.5 rounded-lg {{ request()->routeIs('warehouse.opnames*') ? 'bg-main text-slate-900 font-semibold' : 'text-slate-300 hover:bg-slate-800' }}">Stok
                            Opname &amp; Adjustment</a>
                        <a href="{{ route('unit-stocks.index') }}"
                            class="block px-3 py-1.5 rounded-lg {{ request()->routeIs('unit-stocks.index') ? 'bg-main text-slate-900 font-semibold' : 'text-slate-300 hover:bg-slate-800' }}">Stok
                            Unit &amp; Replenishment</a>
                        <a href="{{ route('unit-stocks.consumptions') }}"
                            class="block px-3 py-1.5 rounded-lg {{ request()->routeIs('unit-stocks.consumptions*') ? 'bg-main text-slate-900 font-semibold' : 'text-slate-300 hover:bg-slate-800' }}">Penggunaan
                            Barang Unit</a>
                    </div>
                </div>

                <!-- 6. Monitoring, Laporan & Pengaturan -->
                <div>
                    <div class="px-3 mb-1.5 text-[10px] font-semibold uppercase tracking-wider text-slate-400">
                        Monitoring, Laporan &amp; Sistem</div>
                    <div class="space-y-0.5">
                        <a href="{{ route('monitoring.alerts') }}"
                            class="flex items-center justify-between px-3 py-1.5 rounded-lg {{ request()->routeIs('monitoring.alerts*') ? 'bg-main text-slate-900 font-semibold' : 'text-slate-300 hover:bg-slate-800' }}">
                            <span>Decision Alerts &amp; ROP</span>
                            @if($activeAlertCount > 0)
                                <span
                                    class="px-1.5 py-0.5 text-[10px] rounded-full bg-rose-500 text-white font-bold">{{ $activeAlertCount }}</span>
                            @endif
                        </a>
                        <a href="{{ route('monitoring.batches') }}"
                            class="block px-3 py-1.5 rounded-lg {{ request()->routeIs('monitoring.batches*') ? 'bg-main text-slate-900 font-semibold' : 'text-slate-300 hover:bg-slate-800' }}">Batch,
                            Lot &amp; Expiry FEFO</a>
                        <a href="{{ route('reports.index') }}"
                            class="block px-3 py-1.5 rounded-lg {{ request()->routeIs('reports.*') ? 'bg-main text-slate-900 font-semibold' : 'text-slate-300 hover:bg-slate-800' }}">Laporan
                            Operasional &amp; Ekspor</a>
                        <a href="{{ route('analytics.index') }}"
                            class="block px-3 py-1.5 rounded-lg {{ request()->routeIs('analytics.*') ? 'bg-main text-slate-900 font-semibold' : 'text-slate-300 hover:bg-slate-800' }}">Analitik
                            KPI &amp; Slow-Moving</a>
                        <a href="{{ route('settings.index') }}"
                            class="block px-3 py-1.5 rounded-lg {{ request()->routeIs('settings.index') ? 'bg-main text-slate-900 font-semibold' : 'text-slate-300 hover:bg-slate-800' }}">Pengaturan
                            &amp; Hak Akses</a>
                        <a href="{{ route('settings.audit-logs') }}"
                            class="block px-3 py-1.5 rounded-lg {{ request()->routeIs('settings.audit-logs') ? 'bg-main text-slate-900 font-semibold' : 'text-slate-300 hover:bg-slate-800' }}">Audit
                            Trail</a>
                    </div>
                </div>
            </nav>
        </aside>

        <!-- Main Content Area -->
        <div class="flex-1 flex flex-col min-w-0">
            <!-- Header Bar + Quick Role Switcher -->
            <header
                class="no-print bg-white border-b border-slate-200 px-4 sm:px-6 py-3 flex flex-wrap items-center justify-between gap-4 sticky top-0 z-20">
                <div class="flex items-center gap-3 min-w-0">
                    <button type="button" id="sidebar-open-btn" aria-label="Buka menu navigasi"
                        aria-controls="app-sidebar" aria-expanded="false"
                        class="lg:hidden inline-flex items-center justify-center w-9 h-9 rounded-lg border border-slate-200 bg-white text-slate-700 hover:bg-main-soft hover:border-main transition cursor-pointer shrink-0">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16" />
                        </svg>
                    </button>
                    <div class="min-w-0">
                        <h1 class="text-lg font-bold text-slate-900">@yield('header', 'Modul Logistik SIMRS')</h1>
                        <p class="text-xs text-slate-500">
                            @yield('subheader', 'Smart Inventory Management, Warehouse & Unit Replenishment')</p>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-3">
                    <!-- Quick Role Switcher -->
                    @if($demoSwitchUsers->isNotEmpty())
                        <form method="POST" action="{{ route('auth.quick-switch') }}"
                            class="flex items-center gap-1.5 bg-slate-100 border border-slate-200 rounded-lg px-2.5 py-1">
                            @csrf
                            <label for="quick_role_user_id" class="text-[11px] font-semibold text-slate-600">Demo
                                Peran:</label>
                            <select id="quick_role_user_id" name="user_id" onchange="this.form.submit()"
                                class="text-xs bg-transparent font-medium text-slate-800 focus:outline-none cursor-pointer">
                                @foreach($demoSwitchUsers as $u)
                                    @php /** @var \App\Models\User $u */ @endphp
                                    <option value="{{ $u->id }}" @selected($currentUser?->id === $u->id)>
                                        {{ $u->roleEnum()->label() }} — {{ $u->name }}
                                        @if($u->hospitalUnit) ({{ $u->hospitalUnit->unit_code }}) @elseif($u->warehouse)
                                        ({{ $u->warehouse->code }}) @endif
                                    </option>
                                @endforeach
                            </select>
                        </form>
                    @endif

                    <a href="{{ route('monitoring.alerts') }}"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold border {{ $criticalAlertCount > 0 ? 'bg-rose-50 border-rose-200 text-rose-700' : 'bg-slate-50 border-slate-200 text-slate-700' }}">
                        <span>Alert Aktif: {{ $activeAlertCount }}</span>
                    </a>

                    @if($currentUser)
                        <div class="flex items-center gap-2 pl-2 border-l border-slate-200">
                            <div class="text-right">
                                <div class="text-xs font-bold text-slate-800">{{ $currentUser->name }}</div>
                                <div class="text-[11px] text-main-dark font-medium">
                                    {{ $roleEnum?->label() }}
                                    @if($currentUser->hospitalUnit)
                                        • {{ $currentUser->hospitalUnit->unit_name }}
                                    @elseif($currentUser->warehouse)
                                        • {{ $currentUser->warehouse->name }}
                                    @endif
                                </div>
                            </div>
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit"
                                    class="px-2.5 py-1.5 rounded-lg text-xs font-medium text-slate-600 hover:text-rose-700 hover:bg-rose-50 border border-slate-200">
                                    Keluar
                                </button>
                            </form>
                        </div>
                    @endif
                </div>
            </header>

            <!-- Flash Messages & Validation Errors -->
            <div class="px-6 pt-4 space-y-2 no-print">
                @if(session('success'))
                    <div
                        class="rounded-xl bg-emerald-50 border border-emerald-200 px-4 py-3 text-xs font-medium text-emerald-800 flex items-center justify-between">
                        <span>{{ session('success') }}</span>
                    </div>
                @endif
                @if(session('error'))
                    <div class="rounded-xl bg-rose-50 border border-rose-200 px-4 py-3 text-xs font-medium text-rose-800">
                        {{ session('error') }}
                    </div>
                @endif
                @if(session('info'))
                    <div class="rounded-xl bg-sky-50 border border-sky-200 px-4 py-3 text-xs font-medium text-sky-800">
                        {{ session('info') }}
                    </div>
                @endif
                @if($errors->any())
                    <div class="rounded-xl bg-rose-50 border border-rose-200 px-4 py-3 text-xs text-rose-800">
                        <div class="font-bold mb-1">Periksa kembali input Anda:</div>
                        <ul class="list-disc list-inside space-y-0.5">
                            @foreach($errors->all() as $err)
                                <li>{{ $err }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </div>

            <main class="flex-1 p-6 space-y-6">
                @yield('content')
            </main>
        </div>
    </div>
</body>

</html>