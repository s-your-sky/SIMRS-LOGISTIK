<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class AuditService
{
    /**
     * Record an immutable audit trail entry.
     *
     * @param  array<string, mixed>|null  $oldValues
     * @param  array<string, mixed>|null  $newValues
     */
    public function record(
        string $action,
        string $entityType,
        ?int $entityId,
        string $description,
        ?string $documentNo = null,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?User $actor = null,
    ): AuditLog {
        $userId = $actor?->id ?? Auth::id();
        $ipAddress = request()?->ip();

        return AuditLog::query()->create([
            'user_id' => $userId,
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'document_no' => $documentNo,
            'description' => $description,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'ip_address' => $ipAddress,
            'created_at' => Carbon::now(),
        ]);
    }

    /**
     * Generate a unique sequential document number with prefix and YYYYMM stamp.
     */
    public function generateDocumentNumber(string $prefix, string $table, string $column): string
    {
        $period = Carbon::now()->format('Ym');
        $basePrefix = sprintf('%s-%s-', strtoupper($prefix), $period);

        $latest = DB::table($table)
            ->where($column, 'like', $basePrefix.'%')
            ->orderByDesc('id')
            ->value($column);

        $nextSequence = 1;
        if (is_string($latest) && str_starts_with($latest, $basePrefix)) {
            $numericTail = (int) substr($latest, strlen($basePrefix));
            $nextSequence = $numericTail + 1;
        }

        return sprintf('%s%04d', $basePrefix, $nextSequence);
    }
}
