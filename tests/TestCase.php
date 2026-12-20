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
