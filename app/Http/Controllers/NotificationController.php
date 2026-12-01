<?php

namespace App\Http\Controllers;

use App\Services\AppNotifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class NotificationController extends Controller
{
    public function __construct(private readonly AppNotifier $notifier) {}

    public function index(Request $request): JsonResponse
    {
        $recipient = AppNotifier::sessionRecipientKey($request->session());
        $isManager = in_array($request->session()->get('auth_user.role'), ['ADMINISTRATOR', 'PIMPINAN'], true);
        if (! $recipient || ! $isManager) {
            return response()->json(['items' => [], 'unread' => 0, 'publicKey' => null]);
        }

        // Cadangan bila penjadwal server belum berjalan: laporan absen harian tetap terkirim sekali per hari.
        app(\App\Services\AttendanceAlertService::class)->reportAbsentees(now('Asia/Jakarta'));

        // Daftar hanya berisi yang belum dibaca: setelah dibaca atau "Tandai semua dibaca", notifikasi hilang dari daftar.
        $items = DB::table('app_notifications')->where('recipient', $recipient)->whereNull('readAt')
            ->orderByDesc('createdAt')->limit(20)
            ->get(['id', 'type', 'title', 'body', 'url', 'readAt', 'createdAt']);

        return response()->json([
            'items' => $items,
            'unread' => DB::table('app_notifications')->where('recipient', $recipient)->whereNull('readAt')->count(),
            'publicKey' => $this->notifier->vapidPublicKey(),
        ]);
    }

    public function read(Request $request, string $id): JsonResponse
    {
        $recipient = AppNotifier::sessionRecipientKey($request->session());
        abort_unless($recipient, 403);
        DB::table('app_notifications')->where('id', $id)->where('recipient', $recipient)->whereNull('readAt')->update(['readAt' => now()]);

        return response()->json(['ok' => true]);
    }

    public function readAll(Request $request): JsonResponse
    {
        $recipient = AppNotifier::sessionRecipientKey($request->session());
        abort_unless($recipient, 403);
        DB::table('app_notifications')->where('recipient', $recipient)->whereNull('readAt')->update(['readAt' => now()]);

        return response()->json(['ok' => true]);
    }

    public function subscribe(Request $request): JsonResponse
    {
        $recipient = AppNotifier::sessionRecipientKey($request->session());
        abort_unless($recipient && in_array($request->session()->get('auth_user.role'), ['ADMINISTRATOR', 'PIMPINAN'], true), 403);
        $data = $request->validate([
            'endpoint' => ['required', 'string', 'max:2000', 'starts_with:https://'],
            'keys.p256dh' => ['required', 'string', 'max:255'],
            'keys.auth' => ['required', 'string', 'max:255'],
        ]);
        $this->notifier->saveSubscription($recipient, $data);

        return response()->json(['ok' => true]);
    }
}
