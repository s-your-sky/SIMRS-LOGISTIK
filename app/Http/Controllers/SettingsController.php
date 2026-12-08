<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\HospitalUnit;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SettingsController extends Controller
{
    public function __construct(public AuditService $auditService) {}

    public function index(): View
    {
        return view('settings.index', [
            'settings' => SystemSetting::query()->orderBy('setting_group')->orderBy('id')->get(),
            'users' => User::query()->with(['warehouse', 'hospitalUnit'])->orderBy('id')->get(),
            'roles' => UserRole::cases(),
            'warehouses' => Warehouse::query()->where('is_active', true)->get(),
            'units' => HospitalUnit::query()->where('is_active', true)->get(),
        ]);
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        if (! $actor->roleEnum()->canManageMasters()) {
            abort(403, 'Hanya Admin SIMRS atau Kepala Logistik yang dapat mengubah parameter pengaturan sistem.');
        }

        $validated = $request->validate([
            'settings' => ['required', 'array'],
            'settings.*' => ['nullable', 'string', 'max:500'],
        ]);

        foreach ($validated['settings'] as $key => $val) {
            SystemSetting::query()->where('setting_key', $key)->update([
                'setting_value' => (string) $val,
            ]);
        }

        $this->auditService->record(
            'update_system_settings',
            SystemSetting::class,
            null,
            'Memperbarui konfigurasi workflow, SLA, dan ambang pengingat sistem',
            null,
            null,
            $validated['settings'],
            $actor,
        );

        return redirect()->route('settings.index')->with('success', 'Pengaturan parameter sistem & notifikasi berhasil diperbarui.');
    }

    public function updateUserRole(Request $request, User $user): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        if ($actor->roleEnum() !== UserRole::Admin) {
            abort(403, 'Hanya Admin SIMRS yang berwenang mengubah role pengguna.');
        }

        $roleValues = array_map(fn (UserRole $r): string => $r->value, UserRole::cases());
        $validated = $request->validate([
            'role' => ['required', Rule::in($roleValues)],
            'warehouse_id' => ['nullable', 'exists:warehouses,id'],
            'hospital_unit_id' => ['nullable', 'exists:hospital_units,id'],
        ]);

        $oldRole = $user->roleEnum()->value;
        $user->update([
            'role' => $validated['role'],
            'warehouse_id' => $validated['warehouse_id'] ?? null,
            'hospital_unit_id' => $validated['hospital_unit_id'] ?? null,
            'can_access_all_locations' => $request->boolean('can_access_all_locations'),
        ]);

        $this->auditService->record(
            'update_user_rbac',
            User::class,
            $user->id,
            "Mengubah hak akses pengguna {$user->name} dari {$oldRole} menjadi {$validated['role']}",
            null,
            ['role' => $oldRole],
            ['role' => $validated['role']],
            $actor,
        );

        return redirect()->route('settings.index')->with('success', "Hak akses pengguna {$user->name} berhasil diperbarui.");
    }

    public function auditLogs(Request $request): View
    {
        $query = AuditLog::query()->with('user')->orderByDesc('id');

        if ($request->filled('action')) {
            $query->where('action', $request->string('action')->toString());
        }

        if ($request->filled('search')) {
            $term = '%'.$request->string('search')->toString().'%';
            $query->where(function ($q) use ($term): void {
                $q->where('description', 'like', $term)
                    ->orWhere('document_no', 'like', $term);
            });
        }

        $distinctActions = AuditLog::query()->select('action')->distinct()->orderBy('action')->pluck('action');

        return view('settings.audit_logs', [
            'logs' => $query->limit(200)->get(),
            'distinctActions' => $distinctActions,
            'selectedAction' => $request->string('action')->toString(),
        ]);
    }
}
