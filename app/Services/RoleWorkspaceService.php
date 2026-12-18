<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Delivery;
use App\Models\GoodsReceipt;
use App\Models\InventoryAlert;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequisition;
use App\Models\Requisition;
use App\Models\RoleTask;
use App\Models\StockAdjustment;
use App\Models\TeamMessage;
use App\Models\User;
use Illuminate\Support\Collection;

class RoleWorkspaceService
{
    /**
     * Build role-specific Chat, Tasks, Activities, and Notifications for the given user.
     * Admin sees everything across all roles; other roles see items scoped to their role.
     *
     * @return array{
     *     chat_messages: Collection<int, TeamMessage>,
     *     chat_contacts: Collection<int, User>,
     *     tasks: Collection<int, RoleTask>,
     *     activities: Collection<int, array<string, mixed>>,
     *     notifications: Collection<int, array<string, mixed>>
     * }
     */
    public function forUser(User $user, ?string $chatChannel = null): array
    {
        $role = $user->roleEnum();
        $roleValue = $role->value;
        $isAdmin = $role === UserRole::Admin;

        // 1. Role-scoped Team Conversations (Chat)
        $chatQuery = TeamMessage::query()->with('sender')->orderBy('created_at');
        if (! $isAdmin) {
            $chatQuery->where(function ($q) use ($roleValue, $user): void {
                $q->where('target_role', 'all')
                    ->orWhere('target_role', $roleValue)
                    ->orWhere('sender_id', $user->id);
            });
        } elseif ($chatChannel !== null && $chatChannel !== 'all') {
            $chatQuery->where(function ($q) use ($chatChannel): void {
                $q->where('target_role', $chatChannel)
                    ->orWhereHas('sender', fn ($sq) => $sq->where('role', $chatChannel));
            });
        }

        $chatMessages = $chatQuery->get()->take(-20)->values();
        $chatContacts = User::query()
            ->where('is_active', true)
            ->orderBy('id')
            ->get();

        // 2. Role-scoped Tasks
        $taskQuery = RoleTask::query()->orderBy('is_completed')->orderByRaw("CASE priority WHEN 'high' THEN 1 WHEN 'medium' THEN 2 ELSE 3 END")->orderByDesc('id');
        if (! $isAdmin) {
            $taskQuery->where(function ($q) use ($roleValue): void {
                $q->where('target_role', $roleValue)
                    ->orWhere('target_role', 'all');
            });
        }
        $tasks = $taskQuery->limit(12)->get();

        // 3. Role-scoped Activities
        $activities = $this->buildRoleActivities($user, $role, $isAdmin);

        // 4. Role-scoped Notifications
        $notifications = $this->buildRoleNotifications($user, $role, $isAdmin);

        return [
            'chat_messages' => $chatMessages,
            'chat_contacts' => $chatContacts,
            'tasks' => $tasks,
            'activities' => $activities,
            'notifications' => $notifications,
        ];
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    protected function buildRoleActivities(User $user, UserRole $role, bool $isAdmin): Collection
    {
        $query = AuditLog::query()->with('user')->orderByDesc('created_at');

        if (! $isAdmin) {
            $allowedActions = match ($role) {
                UserRole::KepalaLogistik => null, // sees all operational logs
                UserRole::PetugasGudang => ['verify_receipt', 'create_receipt', 'pick_dispatch', 'create_transfer', 'receive_transfer', 'create_opname', 'quarantine_batch'],
                UserRole::PetugasPengadaan => ['create_pr', 'approve_pr', 'create_po', 'update_po_followup', 'update_purchase_price', 'create_supplier'],
                UserRole::KepalaUnit, UserRole::PetugasUnit => ['create_requisition', 'submit_requisition', 'decide_requisition', 'confirm_delivery', 'record_consumption', 'create_return'],
                UserRole::Auditor => ['reverse_transaction', 'approve_adjustment', 'update_purchase_price', 'update_user_role', 'create_opname'],
                UserRole::Manajemen => ['approve_pr', 'create_po', 'approve_adjustment', 'update_purchase_price'],
                default => [],
            };

            if ($allowedActions !== null && $allowedActions !== []) {
                $query->where(function ($q) use ($allowedActions, $user): void {
                    $q->whereIn('action', $allowedActions)
                        ->orWhere('user_id', $user->id);
                });
            }
        }

        return $query->limit(8)->get()->map(fn (AuditLog $log): array => [
            'user_name' => $log->user?->name ?? 'Sistem',
            'user_role' => $log->user?->roleEnum()?->label() ?? 'System',
            'initials' => strtoupper(substr($log->user?->name ?? 'SY', 0, 2)),
            'description' => $log->description,
            'time' => $log->created_at?->diffForHumans() ?? '-',
        ]);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    protected function buildRoleNotifications(User $user, UserRole $role, bool $isAdmin): Collection
    {
        $items = collect();

        // Pending Requisitions -> Admin, Kepala Logistik, Kepala Unit
        if ($isAdmin || in_array($role, [UserRole::KepalaLogistik, UserRole::KepalaUnit], true)) {
            $pendingReqs = Requisition::query()
                ->with(['requestingUnit', 'requester'])
                ->whereIn('status', ['submitted', 'waiting_approval'])
                ->orderByDesc('id')
                ->limit(4)
                ->get();

            foreach ($pendingReqs as $req) {
                $items->push([
                    'color' => 'bg-amber-500',
                    'icon' => 'ACC',
                    'text' => ($req->requester?->name ?? 'Unit')." ajukan {$req->requisition_no} ({$req->requestingUnit?->unit_code})",
                    'time' => $req->created_at?->diffForHumans() ?? 'Baru',
                    'url' => route('requisitions.index'),
                ]);
            }
        }

        // Approved Requisitions ready to pick -> Admin, Petugas Gudang
        if ($isAdmin || $role === UserRole::PetugasGudang) {
            $readyPick = Requisition::query()
                ->with('requestingUnit')
                ->whereIn('status', ['approved', 'processing'])
                ->orderByDesc('id')
                ->limit(3)
                ->get();

            foreach ($readyPick as $req) {
                $items->push([
                    'color' => 'bg-sky-500',
                    'icon' => 'FEFO',
                    'text' => "Siap picking FEFO: {$req->requisition_no} → {$req->requestingUnit?->unit_name}",
                    'time' => $req->updated_at?->diffForHumans() ?? 'Baru',
                    'url' => route('distributions.index'),
                ]);
            }
        }

        // In-transit Deliveries -> Admin, Petugas Unit, Kepala Unit
        if ($isAdmin || in_array($role, [UserRole::PetugasUnit, UserRole::KepalaUnit], true)) {
            $inTransit = Delivery::query()
                ->with('requisition.requestingUnit')
                ->where('status', 'in_transit')
                ->orderByDesc('id')
                ->limit(3)
                ->get();

            foreach ($inTransit as $dlv) {
                $items->push([
                    'color' => 'bg-emerald-500',
                    'icon' => 'TRM',
                    'text' => "Barang dikirim ({$dlv->delivery_no}) ke {$dlv->requisition?->requestingUnit?->unit_name} — konfirmasi terima",
                    'time' => $dlv->dispatched_at?->diffForHumans() ?? 'Baru',
                    'url' => route('distributions.index'),
                ]);
            }
        }

        // Pending PR / Adjustment ACC -> Admin, Kepala Logistik
        if ($isAdmin || $role === UserRole::KepalaLogistik) {
            $pendingPrs = PurchaseRequisition::query()->where('status', 'submitted')->limit(3)->get();
            foreach ($pendingPrs as $pr) {
                $items->push([
                    'color' => 'bg-violet-500',
                    'icon' => 'PR',
                    'text' => "PR {$pr->pr_no} menunggu persetujuan ACC",
                    'time' => $pr->created_at?->diffForHumans() ?? 'Baru',
                    'url' => route('procurement.prs'),
                ]);
            }

            $pendingAdj = StockAdjustment::query()->where('approval_status', 'pending')->limit(3)->get();
            foreach ($pendingAdj as $adj) {
                $items->push([
                    'color' => 'bg-rose-500',
                    'icon' => 'ADJ',
                    'text' => "Adjustment {$adj->adjustment_no} butuh ACC Kepala Logistik",
                    'time' => $adj->created_at?->diffForHumans() ?? 'Baru',
                    'url' => route('warehouse.opnames'),
                ]);
            }
        }

        // Role-filtered InventoryAlerts
        $alertTypes = match ($role) {
            UserRole::Admin => null, // Admin sees all
            UserRole::KepalaLogistik => ['low_stock', 'critical_stock', 'out_of_stock', 'expiry_warning', 'expired_item', 'delayed_po', 'price_anomaly'],
            UserRole::PetugasGudang => ['expiry_warning', 'expired_item', 'critical_stock'],
            UserRole::PetugasPengadaan => ['low_stock', 'critical_stock', 'out_of_stock', 'delayed_po', 'price_anomaly'],
            UserRole::KepalaUnit, UserRole::PetugasUnit => ['unit_stock_alert'],
            UserRole::Manajemen => ['critical_stock', 'out_of_stock', 'delayed_po', 'price_anomaly'],
            UserRole::Auditor => ['price_anomaly', 'expired_item'],
        };

        $alertsQuery = InventoryAlert::query()
            ->whereIn('status', ['new', 'acknowledged', 'in_progress'])
            ->orderByDesc('triggered_at')
            ->limit(5);

        if ($alertTypes !== null) {
            $alertsQuery->whereIn('alert_type', $alertTypes);
        }

        foreach ($alertsQuery->get() as $alert) {
            $items->push([
                'color' => $alert->priority === 'critical' ? 'bg-rose-500' : 'bg-[#ff6b3d]',
                'icon' => 'ALT',
                'text' => $alert->title,
                'time' => $alert->triggered_at?->diffForHumans() ?? 'Baru',
                'url' => route('monitoring.alerts'),
            ]);
        }

        // Unread/Recent Team Chat mention for this role
        $recentChat = TeamMessage::query()
            ->with('sender')
            ->when(! $isAdmin, fn ($q) => $q->whereIn('target_role', [$role->value, 'all']))
            ->orderByDesc('id')
            ->limit(2)
            ->get();

        foreach ($recentChat as $msg) {
            $items->push([
                'color' => 'bg-indigo-500',
                'icon' => 'MSG',
                'text' => ($msg->sender?->name ?? 'Tim').': '.str($msg->message)->limit(55),
                'time' => $msg->created_at?->diffForHumans() ?? 'Baru',
                'url' => '#team-chat',
            ]);
        }

        return $items->take(8)->values();
    }
}
