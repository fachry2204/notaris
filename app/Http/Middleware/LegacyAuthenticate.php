<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class LegacyAuthenticate
{
    public function handle(Request $request, Closure $next): Response
    {
        if (!$request->session()->has('auth_user')) {
            return redirect()->route('login');
        }

        if (! $this->accountIsActive($request->session()->get('auth_user'))) {
            $request->session()->forget('auth_user');

            return redirect()->route('login')
                ->withErrors(['username' => 'Akun Anda sudah tidak aktif. Silakan hubungi Administrator.']);
        }

        // Password awal/reset: satu-satunya halaman yang boleh dibuka adalah Profil sampai password diganti.
        if ($request->session()->get('auth_user.mustChangePassword') && ! $request->is('dashboard/profile')) {
            return redirect()->route('profile.show')->with('success', 'Ganti password awal Anda terlebih dahulu sebelum memakai aplikasi.');
        }

        // Sesi yang dibuat sebelum rename role masih membawa kunci lama 'OB'.
        if ($request->session()->get('auth_user.role') === 'OB') {
            $request->session()->put('auth_user.role', 'SUPPORT_OFFICER');
        }

        if ($request->session()->get('auth_user.role') === 'SUPPORT_OFFICER' && $request->is(
            'dashboard/quotation', 'dashboard/quotation/*', 'dashboard/invoice', 'dashboard/invoice/*',
            'dashboard/clients', 'dashboard/clients/*', 'dashboard/jobs', 'dashboard/jobs/*',
            'dashboard/akta', 'dashboard/modules', 'dashboard/modules/*', 'dashboard/attachments/*'
        )) {
            abort(403, 'Menu ini tidak tersedia untuk role Support Officer.');
        }

        return $next($request);
    }

    /**
     * Akun yang dinonaktifkan atau dihapus tidak boleh tetap memakai sesi lamanya.
     */
    private function accountIsActive(mixed $user): bool
    {
        if (! is_array($user) || empty($user['id'])) {
            return false;
        }

        $sources = in_array($user['source'] ?? null, ['admin', 'user'], true)
            ? [$user['source']]
            : ['admin', 'user'];

        foreach ($sources as $source) {
            if (DB::table($source)->where('id', $user['id'])->where('isActive', true)->exists()) {
                return true;
            }
        }

        return false;
    }
}
