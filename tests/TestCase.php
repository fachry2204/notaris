<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;

abstract class TestCase extends BaseTestCase
{
    /**
     * Middleware login memeriksa bahwa akun di sesi masih ada dan aktif.
     * Banyak test memakai sesi buatan; buat akun uji yang cocok bila id-nya
     * belum ada sama sekali. Akun yang sengaja dibuat nonaktif oleh test tidak diubah.
     */
    public function withSession(array $data)
    {
        $user = $data['auth_user'] ?? null;

        if (is_array($user) && ! empty($user['id'])) {
            $this->ensureSessionAccount($user);
        }

        return parent::withSession($data);
    }

    /** Tes lama menyimpan berkas tanpa membuka form; sertakan versi berkas saat ini seperti yang dilakukan form asli. */
    public function put($uri, array $data = [], array $headers = [])
    {
        if (! array_key_exists('loadedAt', $data) && preg_match('#^/dashboard/jobs/(badan_hukum|non_badan_hukum|ppat)/([^/]+)$#', (string) $uri, $m)) {
            $data['loadedAt'] = (string) DB::table($m[1])->where('id', $m[2])->value('updatedAt');
        }

        return parent::put($uri, $data, $headers);
    }

    /** Siapkan pemegang PIN hapus uji dan kirim PIN-nya, untuk penghapusan oleh pegawai biasa. */
    protected function withDeletePin(): static
    {
        DB::table('user')->updateOrInsert(['id' => 'test-pin-holder'], ['username' => 'test-pin-holder', 'email' => 'test-pin-holder@example.invalid', 'passwordHash' => 'not-used', 'fullName' => 'Pemegang PIN Uji', 'role' => 'PIMPINAN', 'isActive' => true, 'deletePinHash' => \Illuminate\Support\Facades\Hash::make('135790'), 'createdAt' => now(), 'updatedAt' => now()]);

        return $this->withHeader('X-Delete-Pin', '135790');
    }

    private function ensureSessionAccount(array $user): void
    {
        $id = (string) $user['id'];
        if (DB::table('admin')->where('id', $id)->exists() || DB::table('user')->where('id', $id)->exists()) {
            return;
        }

        $role = (string) ($user['role'] ?? 'STAFFADMIN');
        $source = ($user['source'] ?? null) === 'admin' && in_array($role, ['ADMINISTRATOR', 'PIMPINAN'], true) ? 'admin' : 'user';
        $username = 'session-'.substr(md5($id), 0, 12);

        DB::table($source)->insert([
            'id' => $id,
            'username' => $username,
            'email' => $username.'@example.invalid',
            'passwordHash' => 'not-used',
            'fullName' => (string) ($user['fullName'] ?? 'Akun Uji'),
            'role' => $role,
            'isActive' => true,
            'createdAt' => now(),
            'updatedAt' => now(),
        ]);
    }
}
