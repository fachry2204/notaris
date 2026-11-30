<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireRole
{
    /**
     * Batasi route pada role tertentu, mis. `role:ADMINISTRATOR,PIMPINAN`.
     * Menu yang disembunyikan di frontend tidak cukup karena URL tetap dapat dibuka langsung.
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        abort_unless(
            in_array($request->session()->get('auth_user.role'), $roles, true),
            403,
            'Anda tidak memiliki akses ke halaman ini.'
        );

        return $next($request);
    }
}
