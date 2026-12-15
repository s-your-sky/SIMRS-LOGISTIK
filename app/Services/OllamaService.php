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

        try {
            $response = Http::timeout(3)->get("{$baseUrl}/api/tags");
            if (! $response->successful()) {
                return ['online' => false, 'model' => $configuredModel, 'models' => [], 'error' => 'HTTP '.$response->status()];
            }

            $models = collect($response->json('models', []))
                ->pluck('name')
                ->filter()
                ->values()
                ->all();

            return [
                'online' => true,
                'model' => $configuredModel,
                'models' => $models,
            ];
        } catch (\Throwable $e) {
            return [
                'online' => false,
                'model' => $configuredModel,
                'models' => [],
                'error' => $e->getMessage(),
            ];
        }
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
            $response = Http::timeout(90)->post("{$baseUrl}/api/chat", [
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

            if (! $response->successful()) {
                return [
                    'ok' => false,
                    'reply' => 'Gagal menghubungi Ollama (HTTP '.$response->status().').',
                    'action' => 'check_stock',
                    'payload' => [],
                    'stock_snapshot' => $stockSnapshot,
                    'error' => $response->body(),
                ];
            }

            $rawContent = (string) $response->json('message.content', '');
            $cleanJson = preg_replace('/<think>.*?<\/think>/s', '', $rawContent) ?? $rawContent;
            $cleanJson = trim($cleanJson);

            if (preg_match('/\{.*\}/s', $cleanJson, $matches)) {
                $cleanJson = $matches[0];
            }

            $decoded = json_decode($cleanJson, true);
            if (! is_array($decoded)) {
                return [
                    'ok' => false,
                    'reply' => 'Respons Ollama tidak berbentuk JSON yang valid.',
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
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'reply' => 'Ollama tidak dapat dijangkau di '.$baseUrl.'. Pastikan aplikasi Ollama sedang berjalan.',
                'action' => 'check_stock',
                'payload' => [],
                'stock_snapshot' => $stockSnapshot,
                'error' => $e->getMessage(),
            ];
        }
    }
}
