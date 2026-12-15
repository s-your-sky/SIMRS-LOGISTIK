<?php

namespace App\Services;

use App\Models\HospitalUnit;
use App\Models\Item;
use App\Models\Warehouse;
use Illuminate\Support\Facades\Http;

class OllamaService
{
    public function __construct(
        public StockLedgerService $stockLedger,
        public SmartInventoryService $smartInventory,
    ) {}

    /**
     * Check if local Ollama service is reachable and list available models.
     *
     * @return array{online: bool, model: string, models: array<int, string>, error?: string}
     */
    public function status(): array
    {
        $baseUrl = rtrim((string) config('services.ollama.url', 'http://127.0.0.1:11434'), '/');
        $configuredModel = (string) config('services.ollama.model', 'qwen3:8b');
        $fallbackKey = (string) config('services.ai_fallback.api_key', '');
        $fallbackModel = (string) config('services.ai_fallback.model', 'llama-3.3-70b-versatile');

        try {
            $response = Http::connectTimeout(2)->timeout(3)->get("{$baseUrl}/api/tags");
            if ($response->successful()) {
                $models = collect($response->json('models', []))
                    ->pluck('name')
                    ->filter()
                    ->values()
                    ->all();

                return [
                    'online' => true,
                    'mode' => 'local',
                    'model' => $configuredModel,
                    'models' => $models,
                ];
            }
        } catch (\Throwable) {
            // Fall through to cloud fallback check
        }

        if ($fallbackKey !== '') {
            return [
                'online' => true,
                'mode' => 'cloud_fallback',
                'model' => $fallbackModel,
                'models' => [$fallbackModel],
            ];
        }

        return [
            'online' => true,
            'mode' => 'built_in',
            'model' => 'simrs-smart-parser',
            'models' => ['simrs-smart-parser'],
        ];
    }

    /**
     * Parse natural-language hospital logistics command into a structured action plan using Ollama.
     *
     * @return array{
     *     ok: bool,
     *     reply: string,
     *     action: string,
     *     payload: array<string, mixed>,
     *     stock_snapshot: array<int, array<string, mixed>>,
     *     error?: string
     * }
     */
    public function parseCommand(string $prompt): array
    {
        if (function_exists('set_time_limit')) {
            @set_time_limit(120);
        }

        $baseUrl = rtrim((string) config('services.ollama.url', 'http://127.0.0.1:11434'), '/');
        $model = (string) config('services.ollama.model', 'qwen3:8b');

        $items = Item::query()->with(['baseUnit', 'preferredSupplier'])->where('status', 'active')->get();
        $warehouses = Warehouse::query()->where('is_active', true)->get();
        $units = HospitalUnit::query()->where('is_active', true)->get();

        $mainWarehouse = $warehouses->firstWhere('code', 'GDG-UTM') ?? $warehouses->first();

        $stockSnapshot = $items->map(function (Item $item) use ($mainWarehouse): array {
            $whStock = $mainWarehouse !== null
                ? $this->stockLedger->getLocationStockSummary($item->id, 'warehouse', $mainWarehouse->id)['available_qty']
                : 0.0;

            return [
                'id' => $item->id,
                'code' => $item->item_code,
                'name' => $item->name,
                'unit' => $item->baseUnit?->name ?? 'Unit',
                'warehouse_available' => $whStock,
                'price' => (float) $item->standard_cost,
            ];
        })->values()->all();

        $catalogContext = collect($stockSnapshot)
            ->map(fn (array $i): string => "{$i['code']} | {$i['name']} | Satuan: {$i['unit']} | Stok Gudang Utama: {$i['warehouse_available']}")
            ->implode("\n");

        $unitContext = $units
            ->map(fn (HospitalUnit $u): string => "{$u->unit_code} | {$u->unit_name}")
            ->implode("\n");

        $warehouseContext = $warehouses
            ->map(fn (Warehouse $w): string => "{$w->code} | {$w->name}")
            ->implode("\n");

        $systemPrompt = <<<PROMPT
Anda adalah Asisten AI Otomasi Logistik Rumah Sakit (SIMRS).
Tugas Anda: memahami perintah pengguna (Bahasa Indonesia / Inggris) dan mengubahnya menjadi JSON terstruktur yang akurat berdasarkan data master berikut.

DAFTAR BARANG AKTIF:
{$catalogContext}

DAFTAR UNIT / DIVISI RS:
{$unitContext}

DAFTAR GUDANG:
{$warehouseContext}

PANDUAN FITUR SIMRS LOGISTIK (untuk menjawab pertanyaan "cara menggunakan..."):
- Permintaan Unit (/requisitions): Unit mengajukan permintaan → Admin/Ka.Unit/Ka.Logistik melakukan ACC → Gudang melakukan Picking FEFO di Distribusi FEFO (/distributions) → Unit klik Konfirmasi Terima.
- Pengadaan & PR (/procurement/planning, /procurement/prs, /procurement/pos): Cek item ≤ ROP → Buat PR → ACC Kepala Logistik → Konversi ke PO → Verifikasi Penerimaan Barang (GR) di /receipts.
- Stok Opname (/warehouse/opnames): Hitung fisik gudang → jika ada selisih, buat Stock Adjustment → wajib ACC Kepala Logistik.
- Master Harga Beli (/master/prices): Update harga beli & supplier; kenaikan ≥ 15% memicu alert anomali.
- Laporan & Export CSV (/reports, /reports/financial, Dashboard Export CSV): Unduh laporan stok divisi (Farmasi, Rawat Inap, IGD, Gizi, CSSD), laporan keuangan, dan alur logistik dalam CSV/PDF.
- Anti-Fraud (/monitoring/fraud): Ledger terkunci (koreksi hanya via Reversal), melacak siapa yang mengambil/mengubah stok.

ATURAN OUTPUT (WAJIB JSON VALID):
Kembalikan hanya JSON dengan struktur persis berikut:
{
  "action": "guide" | "check_stock" | "create_requisition" | "create_pr" | "record_consumption" | "create_receipt_draft",
  "guide_key": "requisition" | "opname" | "procurement" | "reports" | "prices" | "fraud" | null,
  "reply": "jawaban ringkas, ramah & langkah-langkah jelas dalam Bahasa Indonesia untuk operator",
  "unit_code": "kode unit misal UNT-IGD (jika relevan, atau null)",
  "warehouse_code": "kode gudang misal GDG-UTM (default GDG-UTM)",
  "urgency": "normal" | "urgent" | "emergency",
  "reason": "alasan singkat jika ada",
  "items": [
    {
      "item_code": "kode barang persis dari daftar misal BMHP-002",
      "qty": 10,
      "batch_number": "nomor batch jika input barang masuk, atau null"
    }
  ]
}

Panduan pemilihan action:
- "guide": jika user bertanya cara menggunakan website/fitur (contoh: "cara pesan barang", "bagaimana stok opname?", "cara export laporan").
- "check_stock": jika user hanya bertanya stok, barang hampir habis, atau cek ketersediaan.
- "create_requisition": jika user ingin memesan / minta barang dari gudang ke unit/divisi (contoh: "pesan 10 box masker untuk IGD").
- "create_pr": jika user ingin membuat Purchase Requisition / pengadaan ke supplier (contoh: "buat PR sarung tangan 50 box").
- "record_consumption": jika user ingin mencatat pemakaian/penggunaan barang di unit (contoh: "catat pemakaian 3 box masker di IGD").
- "create_receipt_draft": jika user ingin memasukkan / mencatat barang masuk dari supplier ke gudang (contoh: "masukkan barang masuk 20 box sarung tangan").
PROMPT;

        try {
            $response = Http::connectTimeout(2)->timeout(90)->post("{$baseUrl}/api/chat", [
                'model' => $model,
                'stream' => false,
                'think' => false,
                'keep_alive' => '15m',
                'format' => 'json',
                'messages' => [
                    ['role' => 'system', 'content' => $systemPrompt],
                    ['role' => 'user', 'content' => $prompt],
                ],
                'options' => [
                    'temperature' => 0.1,
                    'num_predict' => 350,
                ],
            ]);

            if ($response->successful()) {
                return $this->decodeJsonResponse((string) $response->json('message.content', ''), $prompt, $stockSnapshot);
            }
        } catch (\Throwable) {
            // Local AI unreachable; automatically try Cloud AI fallback below
        }

        $fallbackResult = $this->callCloudFallback($systemPrompt, $prompt, $stockSnapshot);
        if ($fallbackResult !== null) {
            return $fallbackResult;
        }

        return $this->builtInSmartFallback($prompt, $stockSnapshot, $units);
    }

    /**
     * Zero-dependency built-in Indonesian logistics parser when neither local Ollama nor Cloud API is available.
     *
     * @param  array<int, array<string, mixed>>  $stockSnapshot
     * @param  \Illuminate\Support\Collection<int, HospitalUnit>  $units
     * @return array<string, mixed>
     */
    protected function builtInSmartFallback(string $prompt, array $stockSnapshot, $units): array
    {
        $lower = mb_strtolower($prompt);

        // 1. Guide / How-to
        if (str_contains($lower, 'cara') || str_contains($lower, 'bagaimana') || str_contains($lower, 'panduan') || str_contains($lower, 'tutorial')) {
            $guideKey = match (true) {
                str_contains($lower, 'opname') || str_contains($lower, 'selisih') => 'opname',
                str_contains($lower, 'pr') || str_contains($lower, 'pengadaan') || str_contains($lower, 'rop') => 'procurement',
                str_contains($lower, 'laporan') || str_contains($lower, 'export') || str_contains($lower, 'csv') => 'reports',
                str_contains($lower, 'harga') => 'prices',
                str_contains($lower, 'fraud') || str_contains($lower, 'audit') => 'fraud',
                default => 'requisition',
            };

            $guideReplies = [
                'requisition' => "Untuk memesan barang unit:\n1. Buka menu Permintaan Unit (/requisitions).\n2. Pilih barang, jumlah & urgensi lalu klik Kirim Persetujuan.\n3. Tunggu ACC Kepala Unit / Kepala Logistik.\n4. Konfirmasi penerimaan saat barang tiba.",
                'opname' => "Untuk melakukan Stok Opname:\n1. Buka menu Stok Opname (/warehouse/opnames).\n2. Pilih gudang & barang, masukkan jumlah fisik aktual.\n3. Jika ada selisih, tunggu ACC Kepala Logistik.",
                'procurement' => "Untuk membuat PR Pengadaan:\n1. Buka Perencanaan ROP (/procurement/planning).\n2. Centang barang di bawah ROP lalu klik Buat PR.",
                'reports' => "Untuk mengunduh Laporan:\n1. Buka Laporan Stok (/reports) atau Laporan Keuangan (/reports/financial).\n2. Klik Unduh CSV atau Cetak PDF.",
                'prices' => "Untuk update Harga Pembelian:\n1. Buka Master Harga Beli (/master/prices).\n2. Ubah harga atau supplier lalu klik Simpan.",
                'fraud' => "Untuk memantau Anti-Fraud:\n1. Buka Anti-Fraud & Selisih (/monitoring/fraud).\n2. Periksa penarikan stok per user, selisih opname, dan reversal.",
            ];

            return [
                'ok' => true,
                'reply' => $guideReplies[$guideKey],
                'action' => 'guide',
                'payload' => [
                    'guide_key' => $guideKey,
                    'unit_code' => null,
                    'warehouse_code' => 'GDG-UTM',
                    'urgency' => 'normal',
                    'reason' => $prompt,
                    'items' => [],
                ],
                'stock_snapshot' => $stockSnapshot,
            ];
        }

        // Match quantity (first number in prompt, default 1)
        $qty = 1.0;
        if (preg_match('/(\d+(?:[.,]\d+)?)/', $lower, $m)) {
            $qty = max(1.0, (float) str_replace(',', '.', $m[1]));
        }

        // Match item(s) by keyword overlap against active catalog
        $matchedItems = [];
        $keywords = ['masker', 'sarung tangan', 'nitrile', 'kasa', 'apron', 'handrub', 'antiseptik', 'sprei', 'linen', 'kertas', 'spuit', 'infus', 'nacl', 'pouch', 'steril', 'tape', 'autoclave', 'susu', 'disinfektan'];
        foreach ($stockSnapshot as $st) {
            $itemLower = mb_strtolower($st['name'].' '.$st['code']);
            foreach ($keywords as $kw) {
                if (str_contains($lower, $kw) && str_contains($itemLower, $kw)) {
                    $matchedItems[] = [
                        'item_code' => $st['code'],
                        'qty' => $qty,
                        'batch_number' => null,
                        'snapshot' => $st,
                    ];
                    break;
                }
            }
        }

        // Fallback fuzzy match using prompt words (>= 4 chars)
        if ($matchedItems === []) {
            $words = preg_split('/\s+/', preg_replace('/[^a-z0-9\s]/', ' ', $lower) ?? '') ?: [];
            foreach ($stockSnapshot as $st) {
                $itemLower = mb_strtolower($st['name'].' '.$st['code']);
                foreach ($words as $w) {
                    if (strlen($w) >= 4 && str_contains($itemLower, $w)) {
                        $matchedItems[] = [
                            'item_code' => $st['code'],
                            'qty' => $qty,
                            'batch_number' => null,
                            'snapshot' => $st,
                        ];
                        break 2;
                    }
                }
            }
        }

        // Match unit code
        $unitCode = null;
        $unitMap = [
            'igd' => 'UNT-IGD',
            'gawat darurat' => 'UNT-IGD',
            'rawat inap' => 'UNT-RNP',
            'ranap' => 'UNT-RNP',
            'icu' => 'UNT-ICU',
            'gizi' => 'UNT-GZI',
            'dapur' => 'UNT-GZI',
            'farmasi' => 'UNT-FRM',
            'cssd' => 'UNT-CSSD',
        ];
        foreach ($unitMap as $kw => $code) {
            if (str_contains($lower, $kw)) {
                $unitCode = $code;
                break;
            }
        }

        // 2. Check Stock
        if (str_contains($lower, 'cek') || str_contains($lower, 'stok') || str_contains($lower, 'sisa') || str_contains($lower, 'berapa') || str_contains($lower, 'menipis') || str_contains($lower, 'habis')) {
            $list = $matchedItems !== []
                ? collect($matchedItems)->pluck('snapshot')
                : collect($stockSnapshot)->filter(fn ($s) => $s['warehouse_available'] <= 30)->take(5);

            if ($list->isEmpty()) {
                $list = collect($stockSnapshot)->take(5);
            }

            $lines = $list->map(fn ($s) => "• {$s['name']} ({$s['code']}): {$s['warehouse_available']} {$s['unit']}")->implode("\n");

            return [
                'ok' => true,
                'reply' => "Informasi stok Gudang Utama:\n{$lines}",
                'action' => 'check_stock',
                'payload' => [
                    'guide_key' => null,
                    'unit_code' => $unitCode,
                    'warehouse_code' => 'GDG-UTM',
                    'urgency' => 'normal',
                    'reason' => $prompt,
                    'items' => [],
                ],
                'stock_snapshot' => $stockSnapshot,
            ];
        }

        // 3. Determine operational action
        $action = match (true) {
            str_contains($lower, 'keluar') || str_contains($lower, 'pakai') || str_contains($lower, 'pemakaian') || str_contains($lower, 'konsumsi') || str_contains($lower, 'ambil') => 'record_consumption',
            str_contains($lower, 'pr') || str_contains($lower, 'pengadaan') || str_contains($lower, 'supplier') => 'create_pr',
            str_contains($lower, 'masuk') || str_contains($lower, 'terima') || str_contains($lower, 'gr') => 'create_receipt_draft',
            default => 'create_requisition',
        };

        $itemsPayload = array_map(fn ($m) => [
            'item_code' => $m['item_code'],
            'qty' => $m['qty'],
            'batch_number' => $m['batch_number'],
        ], array_slice($matchedItems, 0, 3));

        $itemNames = collect($matchedItems)->take(3)->map(fn ($m) => "{$m['qty']} {$m['snapshot']['unit']} {$m['snapshot']['name']}")->implode(', ');
        $reply = $itemsPayload !== []
            ? "Siap diproses ({$action}): {$itemNames}. Klik Konfirmasi & Jalankan."
            : 'Sebutkan nama barang yang ingin diproses (contoh: masker, sarung tangan, kasa, apron, infus NaCl).';

        return [
            'ok' => true,
            'reply' => $reply,
            'action' => $itemsPayload !== [] ? $action : 'check_stock',
            'payload' => [
                'guide_key' => null,
                'unit_code' => $unitCode,
                'warehouse_code' => 'GDG-UTM',
                'urgency' => str_contains($lower, 'darurat') || str_contains($lower, 'segera') ? 'high' : 'normal',
                'reason' => $prompt,
                'items' => $itemsPayload,
            ],
            'stock_snapshot' => $stockSnapshot,
        ];
    }

    /**
     * Automatic fallback to Cloud LLM API (Groq / Gemini / OpenAI-compatible) when local AI is unreachable.
     *
     * @param  array<int, array<string, mixed>>  $stockSnapshot
     * @return array<string, mixed>|null
     */
    protected function callCloudFallback(string $systemPrompt, string $prompt, array $stockSnapshot): ?array
    {
        $apiKey = trim((string) config('services.ai_fallback.api_key', ''));
        if ($apiKey === '') {
            return null;
        }

        $provider = strtolower((string) config('services.ai_fallback.provider', 'groq'));
        $model = (string) config('services.ai_fallback.model', 'llama-3.3-70b-versatile');
        $customUrl = trim((string) config('services.ai_fallback.url', ''));

        try {
            if ($provider === 'gemini') {
                $endpoint = $customUrl !== ''
                    ? $customUrl
                    : "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}";

                $res = Http::timeout(30)->post($endpoint, [
                    'systemInstruction' => ['parts' => [['text' => $systemPrompt]]],
                    'contents' => [['role' => 'user', 'parts' => [['text' => $prompt]]]],
                    'generationConfig' => [
                        'temperature' => 0.1,
                        'responseMimeType' => 'application/json',
                    ],
                ]);

                if (! $res->successful()) {
                    return null;
                }

                $raw = (string) ($res->json('candidates.0.content.parts.0.text') ?? '');
                return $this->decodeJsonResponse($raw, $prompt, $stockSnapshot);
            }

            $endpoint = $customUrl !== ''
                ? $customUrl
                : ($provider === 'openai'
                    ? 'https://api.openai.com/v1/chat/completions'
                    : 'https://api.groq.com/openai/v1/chat/completions');

            $res = Http::timeout(30)
                ->withToken($apiKey)
                ->post($endpoint, [
                    'model' => $model,
                    'temperature' => 0.1,
                    'response_format' => ['type' => 'json_object'],
                    'messages' => [
                        ['role' => 'system', 'content' => $systemPrompt],
                        ['role' => 'user', 'content' => $prompt],
                    ],
                ]);

            if (! $res->successful()) {
                return null;
            }

            $raw = (string) ($res->json('choices.0.message.content') ?? '');
            return $this->decodeJsonResponse($raw, $prompt, $stockSnapshot);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $stockSnapshot
     * @return array<string, mixed>
     */
    protected function decodeJsonResponse(string $rawContent, string $prompt, array $stockSnapshot): array
    {
        $cleanJson = preg_replace('/<think>.*?<\/think>/s', '', $rawContent) ?? $rawContent;
        $cleanJson = trim($cleanJson);

        if (preg_match('/\{.*\}/s', $cleanJson, $matches)) {
            $cleanJson = $matches[0];
        }

        $decoded = json_decode($cleanJson, true);
        if (! is_array($decoded)) {
            return [
                'ok' => false,
                'reply' => 'Respons AI tidak berbentuk JSON yang valid.',
                'action' => 'check_stock',
                'payload' => [],
                'stock_snapshot' => $stockSnapshot,
                'error' => $rawContent,
            ];
        }

        return [
            'ok' => true,
            'reply' => (string) ($decoded['reply'] ?? 'Permintaan berhasil dianalisis.'),
            'action' => (string) ($decoded['action'] ?? 'check_stock'),
            'payload' => [
                'guide_key' => $decoded['guide_key'] ?? null,
                'unit_code' => $decoded['unit_code'] ?? null,
                'warehouse_code' => $decoded['warehouse_code'] ?? 'GDG-UTM',
                'urgency' => $decoded['urgency'] ?? 'normal',
                'reason' => $decoded['reason'] ?? $prompt,
                'items' => is_array($decoded['items'] ?? null) ? $decoded['items'] : [],
            ],
            'stock_snapshot' => $stockSnapshot,
        ];
    }
}
