<!DOCTYPE html>
<html lang="id" class="h-full bg-[#1d2128]">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Masuk — SIMRS Logistik</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-full flex items-center justify-center p-6 font-sans antialiased text-slate-800 bg-[#1d2128]">
    <div class="w-full max-w-4xl grid grid-cols-1 lg:grid-cols-5 bg-white rounded-3xl shadow-2xl overflow-hidden">
        <!-- Login Form -->
        <div class="lg:col-span-2 p-8 flex flex-col justify-between bg-white">
            <div>
                <div class="flex items-center gap-3 mb-7">
                    <div class="w-11 h-11 rounded-2xl bg-[#ff6b3d] text-white flex items-center justify-center font-extrabold text-base shadow-md shadow-orange-500/20">RS</div>
                    <div>
                        <h1 class="text-lg font-bold text-slate-900 tracking-tight">SIMRS LOGISTIK</h1>
                        <p class="text-xs text-slate-400">Smart Inventory &amp; FEFO</p>
                    </div>
                </div>

                @if($errors->any())
                    <div class="mb-4 rounded-2xl bg-rose-50 border border-rose-200 p-3 text-xs text-rose-700">
                        {{ $errors->first() }}
                    </div>
                @endif

                <form method="POST" action="{{ route('login.attempt') }}" class="space-y-4">
                    @csrf
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1.5">Email</label>
                        <input type="email" name="email" value="{{ old('email', 'kepala.logistik@simrs.local') }}" required
                               class="w-full rounded-2xl border border-slate-200 bg-slate-50 px-4 py-2.5 text-sm focus:border-[#ff6b3d] focus:bg-white focus:outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1.5">Kata Sandi</label>
                        <input type="password" name="password" value="password" required
                               class="w-full rounded-2xl border border-slate-200 bg-slate-50 px-4 py-2.5 text-sm focus:border-[#ff6b3d] focus:bg-white focus:outline-none">
                        <p class="text-[11px] text-slate-400 mt-1.5">Default demo: <code class="font-mono text-slate-600">password</code></p>
                    </div>
                    <button type="submit" class="w-full rounded-full bg-[#ff6b3d] hover:bg-[#e85a2c] text-white font-semibold py-2.5 text-sm shadow-md shadow-orange-500/20 transition cursor-pointer">
                        Masuk
                    </button>
                </form>
            </div>

            <div class="mt-6 pt-4 border-t border-slate-100 text-[11px] text-slate-400">
                8 Role RBAC • FEFO • Anti-Fraud Audit
            </div>
        </div>

        <!-- Quick Role Demo -->
        <div class="lg:col-span-3 bg-[#f4f6f9] p-8 border-t lg:border-t-0 lg:border-l border-slate-200/70">
            <div class="flex items-center justify-between mb-4">
                <h2 class="text-sm font-bold text-slate-900">Quick Role Demo</h2>
                <span class="px-2.5 py-0.5 rounded-full bg-white text-[11px] font-semibold text-slate-500 border border-slate-200">8 Peran</span>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                @foreach($demoUsers as $u)
                    <form method="POST" action="{{ route('auth.quick-switch') }}">
                        @csrf
                        <input type="hidden" name="user_id" value="{{ $u->id }}">
                        <button type="submit" class="w-full text-left p-3.5 rounded-2xl bg-white hover:bg-orange-50/60 border border-slate-200/80 hover:border-[#ff6b3d] transition cursor-pointer">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-xs font-bold text-slate-900">{{ $u->roleEnum()->label() }}</span>
                                <span class="text-[10px] px-2 py-0.5 rounded-full bg-slate-100 text-slate-600 font-semibold">
                                    @if($u->hospitalUnit) {{ $u->hospitalUnit->unit_code }}
                                    @elseif($u->warehouse) {{ $u->warehouse->code }}
                                    @else Lintas Unit @endif
                                </span>
                            </div>
                            <div class="text-xs text-slate-600 mt-1 truncate">{{ $u->name }}</div>
                            <div class="text-[10px] text-slate-400 font-mono truncate">{{ $u->email }}</div>
                        </button>
                    </form>
                @endforeach
            </div>
        </div>
    </div>
</body>
</html>
