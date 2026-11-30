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
