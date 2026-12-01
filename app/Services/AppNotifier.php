<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\VAPID;
use Minishlink\WebPush\WebPush;
use Throwable;

/**
 * Notifikasi aplikasi untuk admin dan pimpinan: disimpan di pusat notifikasi (database)
 * lalu dikirim sebagai Web Push ke perangkat yang sudah berlangganan. Kegagalan di sini
 * tidak pernah menggagalkan aksi utama (simpan quotation, absensi, dll).
 */
class AppNotifier
{
    private const VAPID_SETTINGS_KEY = 'WEB_PUSH_VAPID';
    private const MANAGER_ROLES = ['ADMINISTRATOR', 'PIMPINAN'];

    /** Kunci penerima berbentuk "admin:<id>" atau "user:<id>" dari sesi login. */
    public static function recipientKey(?string $source, ?string $id): ?string
    {
        if (! $id || ! in_array($source, ['admin', 'user'], true)) return null;
        return $source.':'.$id;
    }

    public static function sessionRecipientKey(\Illuminate\Contracts\Session\Session $session): ?string
    {
        return self::recipientKey($session->get('auth_user.source'), $session->get('auth_user.id'));
    }

    public function notify(string $type, string $title, string $body, ?string $url = null, ?string $actorKey = null): void
    {
        try {
            $recipients = $this->managerKeys()->reject(fn (string $key) => $key === $actorKey)->values();
            if ($recipients->isEmpty()) return;

            $now = now();
            DB::table('app_notifications')->insert($recipients->map(fn (string $key) => [
                'id' => 'ntf-'.Str::lower(Str::random(24)),
                'recipient' => $key,
                'type' => $type,
                'title' => Str::limit($title, 190, ''),
                'body' => Str::limit($body, 500, ''),
                'url' => $url ? Str::limit($url, 250, '') : null,
                'readAt' => null,
                'createdAt' => $now,
            ])->all());

            $this->pushToDevices($recipients, $title, $body, $url);
        } catch (Throwable $exception) {
            Log::warning('Application notification failed; the main action remains saved.', ['type' => $type, 'exception' => get_class($exception)]);
        }
    }

    /** @return Collection<int, string> */
    public function managerKeys(): Collection
    {
        $admins = DB::table('admin')->where('isActive', true)->whereIn('role', self::MANAGER_ROLES)->pluck('id')
            ->map(fn ($id) => 'admin:'.$id);
        $users = DB::table('user')->where('isActive', true)->whereIn('role', self::MANAGER_ROLES)->pluck('id')
            ->map(fn ($id) => 'user:'.$id);

        return $admins->merge($users)->values();
    }

    /** Kunci VAPID dibuat sekali lalu disimpan di pengaturan aplikasi (kunci privat terenkripsi). */
    public function vapidPublicKey(): string
    {
        return $this->vapid()['publicKey'];
    }

    public function saveSubscription(string $recipient, array $subscription): void
    {
        $endpoint = (string) $subscription['endpoint'];
        $hash = hash('sha256', $endpoint);
        DB::table('push_subscriptions')->updateOrInsert(
            ['endpointHash' => $hash],
            [
                'id' => 'psub-'.Str::lower(Str::random(24)),
                'recipient' => $recipient,
                'endpoint' => $endpoint,
                'p256dh' => (string) $subscription['keys']['p256dh'],
                'auth' => (string) $subscription['keys']['auth'],
                'createdAt' => now(),
            ],
        );
    }

    private function pushToDevices(Collection $recipients, string $title, string $body, ?string $url): void
    {
        // Pustaka Web Push memicu E_USER_NOTICE bila GMP/BCMath tidak terpasang (hanya saran kecepatan). Laravel mengubah
        // notice menjadi exception sehingga push batal diam-diam, jadi notice ini saja yang diabaikan selama proses kirim.
        $previous = null;
        $previous = set_error_handler(function (int $level, string $message, string $file = '', int $line = 0) use (&$previous) {
            if ($level === E_USER_NOTICE && str_contains($message, 'GMP or BCMath')) return true;

            return $previous ? (bool) $previous($level, $message, $file, $line) : false;
        });
        try {
            $this->sendPush($recipients, $title, $body, $url);
        } finally {
            restore_error_handler();
        }
    }

    private function sendPush(Collection $recipients, string $title, string $body, ?string $url): void
    {
        $subscriptions = DB::table('push_subscriptions')->whereIn('recipient', $recipients->all())->get();
        if ($subscriptions->isEmpty()) return;

        $keys = $this->vapid();
        $webPush = new WebPush([
            'VAPID' => [
                'subject' => 'mailto:notifikasi@'.(parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'localhost'),
                'publicKey' => $keys['publicKey'],
                'privateKey' => Crypt::decryptString($keys['privateKeyEncrypted']),
            ],
        ]);
        $payload = json_encode(['title' => Str::limit($title, 120, ''), 'body' => Str::limit($body, 200, ''), 'url' => $url ?: '/dashboard/notifications'], JSON_UNESCAPED_UNICODE);

        foreach ($subscriptions as $subscription) {
            $webPush->queueNotification(
                Subscription::create(['endpoint' => $subscription->endpoint, 'publicKey' => $subscription->p256dh, 'authToken' => $subscription->auth]),
                $payload,
            );
        }

        foreach ($webPush->flush() as $report) {
            if (! $report->isSuccess() && in_array($report->getResponse()?->getStatusCode(), [404, 410], true)) {
                DB::table('push_subscriptions')->where('endpointHash', hash('sha256', (string) $report->getEndpoint()))->delete();
            }
        }
    }

    /** @return array{publicKey: string, privateKeyEncrypted: string} */
    private function vapid(): array
    {
        $row = DB::table('app_settings')->where('settings_key', self::VAPID_SETTINGS_KEY)->value('settings_value');
        $stored = $row ? json_decode((string) $row, true) : null;
        if (is_array($stored) && isset($stored['publicKey'], $stored['privateKeyEncrypted'])) return $stored;

        $generated = VAPID::createVapidKeys();
        $stored = ['publicKey' => $generated['publicKey'], 'privateKeyEncrypted' => Crypt::encryptString($generated['privateKey'])];
        DB::table('app_settings')->updateOrInsert(
            ['settings_key' => self::VAPID_SETTINGS_KEY],
            ['id' => 'setting-'.Str::lower(Str::random(16)), 'settings_value' => json_encode($stored), 'created_at' => now(), 'updated_at' => now()],
        );

        return $stored;
    }
}
