<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\HospitalUnit;
use App\Models\InventoryBalance;
use App\Models\InventoryTransaction;
use App\Models\Warehouse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class IntegrationController extends Controller
{
    public function simrs(): View
    {
        $units = HospitalUnit::query()->orderBy('unit_code')->get();
        $warehouses = Warehouse::query()->orderBy('code')->get();
        $roles = UserRole::cases();

        $totalBalances = InventoryBalance::query()->count();
        $totalTransactions = InventoryTransaction::query()->count();

        return view('integrations.simrs', [
            'units' => $units,
            'warehouses' => $warehouses,
            'roles' => $roles,
            'totalBalances' => $totalBalances,
            'totalTransactions' => $totalTransactions,
        ]);
    }

    public function syncStocks(Request $request): JsonResponse
    {
        $unitCode = $request->string('unit_code')->toString();
        $unitId = null;
        if ($unitCode !== '') {
            $unitId = HospitalUnit::query()->where('unit_code', $unitCode)->value('id');
        }

        $balances = InventoryBalance::query()
            ->with(['item.category', 'item.baseUnit', 'batch'])
            ->when($unitId !== null, fn ($q) => $q->where('location_type', 'unit')->where('location_id', $unitId))
            ->limit(200)
            ->get()
            ->map(fn (InventoryBalance $b): array => [
                'location_type' => $b->location_type,
                'location_id' => $b->location_id,
                'item_code' => $b->item?->item_code,
                'item_name' => $b->item?->name,
                'category' => $b->item?->category?->code,
                'batch_number' => $b->batch?->batch_number,
                'expiry_date' => $b->batch?->expiry_date?->format('Y-m-d'),
                'physical_qty' => $b->physical_qty,
                'available_qty' => $b->availableQty(),
                'unit' => $b->item?->baseUnit?->code,
            ]);

        return response()->json([
            'status' => 'ok',
            'synced_at' => now()->toIso8601String(),
            'count' => $balances->count(),
            'data' => $balances,
        ]);
    }

    public function syncTransactions(Request $request): JsonResponse
    {
        $transactions = InventoryTransaction::query()
            ->with(['creator:id,name,email,role', 'lines.item:id,item_code,name'])
            ->orderByDesc('transaction_date')
            ->limit(100)
            ->get()
            ->map(fn (InventoryTransaction $tx): array => [
                'transaction_no' => $tx->transaction_no,
                'type' => $tx->transaction_type,
                'transaction_at' => $tx->transaction_date?->toIso8601String(),
                'actor' => [
                    'id' => $tx->creator?->id,
                    'name' => $tx->creator?->name,
                    'role' => $tx->creator?->role?->value ?? $tx->creator?->role,
                ],
                'is_locked' => true,
                'lines' => $tx->lines->map(fn ($l): array => [
                    'item_code' => $l->item?->item_code,
                    'item_name' => $l->item?->name,
                    'qty_in' => $l->qty_in,
                    'qty_out' => $l->qty_out,
                ]),
            ]);

        return response()->json([
            'status' => 'ok',
            'synced_at' => now()->toIso8601String(),
            'count' => $transactions->count(),
            'data' => $transactions,
        ]);
    }
}
