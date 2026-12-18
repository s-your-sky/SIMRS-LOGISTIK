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
use Illuminate\Support\Facades\Hash;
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

    public function storeUser(Request $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        if ($actor->roleEnum() !== UserRole::Admin) {
            abort(403, 'Hanya Admin SIMRS yang berwenang menambah pengguna.');
        }

        $roleValues = array_map(fn (UserRole $r): string => $r->value, UserRole::cases());
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:6'],
            'role' => ['required', Rule::in($roleValues)],
            'warehouse_id' => ['nullable', 'exists:warehouses,id'],
            'hospital_unit_id' => ['nullable', 'exists:hospital_units,id'],
        ]);

        $newUser = User::query()->create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'role' => $validated['role'],
            'warehouse_id' => $validated['warehouse_id'] ?? null,
            'hospital_unit_id' => $validated['hospital_unit_id'] ?? null,
            'can_access_all_locations' => $request->boolean('can_access_all_locations'),
            'is_active' => true,
        ]);

        $this->auditService->record(
            'create_user',
            User::class,
            $newUser->id,
            "Menambahkan akun pengguna baru {$newUser->name} ({$newUser->email}) dengan peran {$validated['role']}",
            null,
            null,
            ['email' => $newUser->email, 'role' => $validated['role']],
            $actor,
        );

        return redirect()->route('settings.index')->with('success', "Pengguna {$newUser->name} berhasil ditambahkan.");
    }

    public function updateUser(Request $request, User $user): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        if ($actor->roleEnum() !== UserRole::Admin) {
            abort(403, 'Hanya Admin SIMRS yang berwenang mengedit pengguna.');
        }

        $roleValues = array_map(fn (UserRole $r): string => $r->value, UserRole::cases());
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'password' => ['nullable', 'string', 'min:6'],
            'role' => ['required', Rule::in($roleValues)],
            'warehouse_id' => ['nullable', 'exists:warehouses,id'],
            'hospital_unit_id' => ['nullable', 'exists:hospital_units,id'],
        ]);

        $data = [
            'name' => $validated['name'],
            'email' => $validated['email'],
            'role' => $validated['role'],
            'warehouse_id' => $validated['warehouse_id'] ?? null,
            'hospital_unit_id' => $validated['hospital_unit_id'] ?? null,
            'can_access_all_locations' => $request->boolean('can_access_all_locations'),
            'is_active' => $request->boolean('is_active', true),
        ];

        if (! empty($validated['password'])) {
            $data['password'] = Hash::make($validated['password']);
        }

        $user->update($data);

        $this->auditService->record(
            'update_user_profile',
            User::class,
            $user->id,
            "Memperbarui profil/hak akses pengguna {$user->name} ({$validated['role']})",
            null,
            null,
            ['email' => $user->email, 'role' => $validated['role']],
            $actor,
        );

        return redirect()->route('settings.index')->with('success', "Profil pengguna {$user->name} berhasil diperbarui.");
    }

    public function updateOwnProfile(Request $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($actor->id)],
            'password' => ['nullable', 'string', 'min:6'],
        ]);

        $data = [
            'name' => $validated['name'],
            'email' => $validated['email'],
        ];
        if (! empty($validated['password'])) {
            $data['password'] = Hash::make($validated['password']);
        }

        $actor->update($data);

        return redirect()->back()->with('success', 'Profil akun Anda berhasil diperbarui.');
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
