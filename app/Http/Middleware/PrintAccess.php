<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Halaman cetak berisi data client dan rekening bank. Halaman ini hanya boleh
 * dibuka oleh pegawai yang login, atau lewat link bertanda tangan (signed URL)
 * yang dikirim sistem kepada client.
 */
class PrintAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->hasValidSignature()) {
            return $next($request);
        }

        return app(LegacyAuthenticate::class)->handle($request, function (Request $request) use ($next) {
            abort_if($request->session()->get('auth_user.role') === 'SUPPORT_OFFICER', 403, 'Menu ini tidak tersedia untuk role Support Officer.');

            return $next($request);
        });
    }
}
