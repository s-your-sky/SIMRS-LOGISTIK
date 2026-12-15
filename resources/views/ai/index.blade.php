@extends('layouts.app')

@section('title', 'Asisten AI Ollama')
@section('header', 'Asisten AI Logistik (Ollama)')
@section('subheader', 'Otomasi Pesan Barang, Input Stok & Cek Stok Bahasa Alami')

@section('content')
<!-- Status & Quick Examples -->
<div class="bg-white rounded-3xl border border-slate-200/80 p-5 space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-3">
            <div class="w-10 h-10 rounded-2xl bg-slate-900 text-white flex items-center justify-center font-extrabold text-sm">AI</div>
            <div>
                <div class="text-sm font-bold text-slate-900">Ollama Local LLM</div>
                <div class="text-[11px] text-slate-400">Model aktif: <code class="font-mono text-slate-700">{{ $ollamaStatus['model'] }}</code></div>
            </div>
        </div>

        <span class="inline-flex items-center gap-2 px-3.5 py-1.5 rounded-full text-xs font-bold {{ $ollamaStatus['online'] ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-rose-50 text-rose-700 border border-rose-200' }}">
            <span class="w-2 h-2 rounded-full {{ $ollamaStatus['online'] ? 'bg-emerald-500 animate-pulse' : 'bg-rose-500' }}"></span>
            {{ $ollamaStatus['online'] ? 'Ollama Online' : 'Ollama Offline' }}
        </span>
    </div>

    <form method="POST" action="{{ route('ai.parse') }}" class="space-y-3">
        @csrf
        <div class="flex flex-wrap gap-2 text-xs">
            <input id="ai_prompt_input" type="text" name="prompt" value="{{ old('prompt', $lastPrompt) }}" required
                   placeholder="Contoh: Pesan 10 box masker bedah untuk IGD, atau Cek stok sarung tangan di gudang..."
                   class="flex-1 min-w-[260px] rounded-full border border-slate-200 bg-[#f4f6f9] px-5 py-3 text-sm focus:bg-white focus:border-[#ff6b3d] focus:outline-none">
            <button type="submit" class="px-6 py-3 rounded-full bg-[#ff6b3d] hover:bg-[#e85a2c] text-white font-bold text-sm shadow-md shadow-orange-500/20 transition cursor-pointer">
                Analisis AI
            </button>
        </div>

        <!-- 1-Click Prompt Chips -->
        <div class="flex flex-wrap items-center gap-2 text-[11px]">
            <span class="text-slate-400 font-semibold">Contoh cepat:</span>
            @foreach([
                'Cek stok masker bedah dan sarung tangan nitrile di gudang',
                'Pesan 10 box masker bedah untuk IGD karena menipis',
                'Buat PR pengadaan 50 box sarung tangan nitrile ke supplier',
                'Catat pemakaian 2 box sarung tangan di IGD',
                'Masukkan barang masuk 20 box kasa steril batch KS-2026-12',
            ] as $example)
                <button type="button" onclick="document.getElementById('ai_prompt_input').value = @js($example)"
                        class="px-3 py-1 rounded-full bg-[#f4f6f9] hover:bg-slate-200/70 text-slate-700 font-medium transition cursor-pointer">
                    {{ $example }}
                </button>
            @endforeach
        </div>
    </form>
</div>

@if($preview)
    <div class="grid grid-cols-1 xl:grid-cols-12 gap-5">
        <!-- AI Reply & Parsed Action Confirmation -->
        <div class="xl:col-span-7 bg-white rounded-3xl border border-slate-200/80 p-5 space-y-4">
            <div class="flex items-center justify-between">
                <h2 class="text-sm font-bold text-slate-900">Hasil Analisis Ollama ({{ $ollamaStatus['model'] }})</h2>
                <span class="px-3 py-1 rounded-full bg-indigo-50 text-indigo-700 text-[11px] font-bold uppercase">
                    {{ str_replace('_', ' ', $preview['action']) }}
                </span>
            </div>

            <div class="p-4 rounded-2xl bg-[#f4f6f9] text-xs text-slate-800 leading-relaxed">
                {{ $preview['reply'] }}
            </div>

            @if(! $preview['ok'] && ! empty($preview['error']))
                <div class="p-3 rounded-2xl bg-rose-50 border border-rose-200 text-xs text-rose-700">
                    {{ $preview['error'] }}
                </div>
            @endif

            @if($preview['action'] !== 'check_stock' && count($preview['items']) > 0)
                <form method="POST" action="{{ route('ai.execute') }}" class="space-y-4 border-t border-slate-100 pt-4">
                    @csrf
                    <input type="hidden" name="action" value="{{ $preview['action'] }}">
                    <input type="hidden" name="unit_id" value="{{ $preview['unit_id'] }}">
                    <input type="hidden" name="warehouse_id" value="{{ $preview['warehouse_id'] }}">
                    <input type="hidden" name="urgency" value="{{ $preview['urgency'] }}">
                    <input type="hidden" name="reason" value="{{ $preview['reason'] }}">

                    <div class="grid grid-cols-2 gap-3 text-xs bg-[#fafbfc] p-3.5 rounded-2xl border border-slate-100">
                        <div>
                            <span class="text-[10px] text-slate-400 font-semibold">Gudang</span>
                            <div class="font-bold text-slate-900">{{ $preview['warehouse_name'] ?? '-' }}</div>
                        </div>
                        <div>
                            <span class="text-[10px] text-slate-400 font-semibold">Unit / Divisi</span>
                            <div class="font-bold text-slate-900">{{ $preview['unit_name'] ?? '-' }}</div>
                        </div>
                    </div>

                    <div class="space-y-2">
                        @foreach($preview['items'] as $idx => $item)
                            <div class="flex flex-wrap items-center justify-between gap-2 p-3 rounded-2xl border border-slate-200/80 text-xs">
                                <input type="hidden" name="items[{{ $idx }}][item_id]" value="{{ $item['item_id'] }}">
                                <div>
                                    <div class="font-bold text-slate-900">{{ $item['item_name'] }}</div>
                                    <div class="text-[10px] text-slate-400">{{ $item['item_code'] }} • {{ $item['unit_name'] }}</div>
                                </div>
                                <div class="flex items-center gap-2">
                                    @if($preview['action'] === 'create_receipt_draft')
                                        <input type="text" name="items[{{ $idx }}][batch_number]" value="{{ $item['batch_number'] }}" placeholder="No. Batch"
                                               class="w-28 rounded-full border border-slate-200 bg-[#f4f6f9] px-3 py-1 text-xs">
                                    @endif
                                    <input type="number" step="0.01" min="0.01" name="items[{{ $idx }}][qty]" value="{{ $item['qty'] }}"
                                           class="w-20 rounded-full border border-slate-200 bg-[#f4f6f9] px-3 py-1 text-xs font-bold text-right">
                                    <span class="text-slate-500 font-semibold">{{ $item['unit_name'] }}</span>
                                </div>
                            </div>
                        @endforeach
                    </div>

                    <button type="submit" class="w-full py-3 rounded-full bg-slate-900 hover:bg-slate-800 text-white font-bold text-xs transition cursor-pointer">
                        Konfirmasi &amp; Jalankan Otomasi (Tercatat di Audit Trail)
                    </button>
                </form>
            @endif
        </div>

        <!-- Live Stock Snapshot -->
        <div class="xl:col-span-5 bg-white rounded-3xl border border-slate-200/80 overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-100">
                <h2 class="text-sm font-bold text-slate-900">Snapshot Stok Gudang Utama</h2>
            </div>
            <table class="w-full text-xs text-left">
                <thead class="bg-[#f4f6f9] text-slate-500 uppercase text-[10px]">
                    <tr>
                        <th class="px-4 py-3">Barang</th>
                        <th class="px-4 py-3 text-right">Tersedia</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($preview['stock_snapshot'] as $st)
                        <tr>
                            <td class="px-4 py-2.5">
                                <div class="font-bold text-slate-900">{{ $st['name'] }}</div>
                                <div class="text-[10px] text-slate-400">{{ $st['code'] }}</div>
                            </td>
                            <td class="px-4 py-2.5 text-right font-bold {{ $st['warehouse_available'] <= 10 ? 'text-rose-600' : 'text-emerald-700' }}">
                                {{ $st['warehouse_available'] }} {{ $st['unit'] }}
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endif
@endsection
