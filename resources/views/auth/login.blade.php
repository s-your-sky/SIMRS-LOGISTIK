<!DOCTYPE html>
<html lang="id" class="h-full bg-slate-900">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Masuk — SIMRS Modul Logistik</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-full flex items-center justify-center p-6 font-sans antialiased text-slate-800">
    <div class="w-full max-w-4xl grid grid-cols-1 lg:grid-cols-5 bg-white rounded-2xl shadow-2xl overflow-hidden border border-slate-800">
        <!-- Left Panel: Login Form -->
        <div class="lg:col-span-2 p-8 flex flex-col justify-between bg-white">
            <div>
                <div class="flex items-center gap-3 mb-6">
                    <div class="w-11 h-11 rounded-xl bg-teal-600 text-white flex items-center justify-center font-bold text-lg shadow">RS</div>
                    <div>
                        <h1 class="text-lg font-bold text-slate-900">SIMRS LOGISTIK</h1>
                        <p class="text-xs text-slate-500">Smart Inventory &amp; Unit Replenishment</p>
                    </div>
                </div>

                @if($errors->any())
                    <div class="mb-4 rounded-xl bg-rose-50 border border-rose-200 p-3 text-xs text-rose-700">
                        {{ $errors->first() }}
                    </div>
                @endif

                <form method="POST" action="{{ route('login.attempt') }}" class="space-y-4">
                    @csrf
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Email Akun SIMRS</label>
                        <input type="email" name="email" value="{{ old('email', 'kepala.logistik@simrs.local') }}" required
                               class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm focus:border-teal-600 focus:outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Kata Sandi</label>
                        <input type="password" name="password" value="password" required
                               class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm focus:border-teal-600 focus:outline-none">
                        <p class="text-[11px] text-slate-400 mt-1">Kata sandi default seluruh akun demo: <code class="font-mono text-slate-600">password</code></p>
                    </div>
                    <button type="submit" class="w-full rounded-xl bg-teal-600 hover:bg-teal-700 text-white font-semibold py-2.5 text-sm transition cursor-pointer">
                        Masuk ke Modul Logistik
                    </button>
                </form>
            </div>

            <div class="mt-6 pt-4 border-t border-slate-100 text-[11px] text-slate-400">
                Mendukung 8 peran pengguna RBAC, FEFO Batch Tracking, ROP Alert &amp; Audit Trail.
            </div>
        </div>

        <!-- Right Panel: One-Click Demo Role Access -->
        <div class="lg:col-span-3 bg-slate-50 p-8 border-t lg:border-t-0 lg:border-l border-slate-200">
            <h2 class="text-sm font-bold text-slate-900 mb-1">Akses Cepat Multi-Peran (Quick Role Demo)</h2>
            <p class="text-xs text-slate-500 mb-4">Klik salah satu dari 8 peran organisasi rumah sakit di bawah ini untuk langsung menguji hak akses dan alur kerja lintas unit:</p>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                @foreach($demoUsers as $u)
                    <form method="POST" action="{{ route('auth.quick-switch') }}">
                        @csrf
                        <input type="hidden" name="user_id" value="{{ $u->id }}">
                        <button type="submit" class="w-full text-left p-3 rounded-xl bg-white hover:bg-teal-50 border border-slate-200 hover:border-teal-400 transition shadow-2xs cursor-pointer">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-xs font-bold text-slate-900">{{ $u->roleEnum()->label() }}</span>
                                <span class="text-[10px] px-2 py-0.5 rounded-full bg-slate-100 text-slate-600 font-medium">
                                    @if($u->hospitalUnit) {{ $u->hospitalUnit->unit_code }}
                                    @elseif($u->warehouse) {{ $u->warehouse->code }}
                                    @else Lintas Unit @endif
                                </span>
                            </div>
                            <div class="text-xs text-slate-600 mt-0.5">{{ $u->name }}</div>
                            <div class="text-[11px] text-slate-400 font-mono">{{ $u->email }}</div>
                        </button>
                    </form>
                @endforeach
            </div>
        </div>
    </div>
</body>
</html>
