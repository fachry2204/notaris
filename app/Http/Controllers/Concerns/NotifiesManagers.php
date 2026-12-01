<?php

namespace App\Http\Controllers\Concerns;

use App\Services\AppNotifier;
use Illuminate\Http\Request;

trait NotifiesManagers
{
    /** Kirim notifikasi ke admin dan pimpinan, kecuali pengguna yang sedang melakukan aksi. */
    protected function notifyManagers(Request $request, string $type, string $title, string $body, ?string $url = null): void
    {
        app(AppNotifier::class)->notify($type, $title, $body, $url, AppNotifier::sessionRecipientKey($request->session()));
    }

    protected function actorName(Request $request): string
    {
        return (string) ($request->session()->get('auth_user.fullName') ?: 'Pengguna');
    }
}
