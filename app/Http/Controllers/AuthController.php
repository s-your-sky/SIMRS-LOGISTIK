<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function __construct(public AuditService $auditService) {}

    public function showLogin(): View
    {
        $demoUsers = User::query()
            ->with(['warehouse', 'hospitalUnit'])
            ->where('is_active', true)
            ->orderBy('id')
            ->get();

        return view('auth.login', [
            'demoUsers' => $demoUsers,
        ]);
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (Auth::attempt(['email' => $credentials['email'], 'password' => $credentials['password'], 'is_active' => true], $request->boolean('remember'))) {
            $request->session()->regenerate();
            /** @var User $user */
            $user = Auth::user();
            $this->auditService->record('login', User::class, $user->id, "Pengguna {$user->name} ({$user->roleEnum()->label()}) berhasil login.");

            return redirect()->intended(route('dashboard'));
        }

        return back()->withErrors([
            'email' => 'Email atau kata sandi tidak sesuai, atau akun tidak aktif.',
        ])->onlyInput('email');
    }

    public function quickSwitch(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
        ]);

        $targetUser = User::query()->where('is_active', true)->findOrFail($validated['user_id']);
        Auth::login($targetUser);
        $request->session()->regenerate();

        $this->auditService->record(
            'quick_role_switch',
            User::class,
            $targetUser->id,
            "Beralih peran demo ke {$targetUser->name} ({$targetUser->roleEnum()->label()})",
            null,
            null,
            ['role' => $targetUser->roleEnum()->value],
            $targetUser,
        );

        return redirect()->back()->with('success', "Berhasil beralih ke akun {$targetUser->name} — Peran: {$targetUser->roleEnum()->label()}.");
    }

    public function logout(Request $request): RedirectResponse
    {
        /** @var User|null $user */
        $user = Auth::user();
        if ($user !== null) {
            $this->auditService->record('logout', User::class, $user->id, "Pengguna {$user->name} keluar dari sistem.");
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
