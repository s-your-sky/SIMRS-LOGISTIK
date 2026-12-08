<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureRoleAccess
{
    /**
     * Handle an incoming request and verify user role membership.
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return redirect()->route('login');
        }

        if (! $user->is_active) {
            abort(403, 'Akun pengguna tidak aktif.');
        }

        if ($roles !== [] && ! $user->hasAnyRole($roles)) {
            abort(403, 'Anda tidak memiliki hak akses untuk menjalankan fungsi ini.');
        }

        return $next($request);
    }
}
