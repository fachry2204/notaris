<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class AccessControlTest extends TestCase
{
    use DatabaseTransactions;

    private function staff(string $role, string $id = 'acl-staff'): array
    {
        DB::table('user')->insert(['id' => $id, 'username' => $id, 'email' => $id.'@example.invalid', 'passwordHash' => Hash::make('rahasia-uji'), 'fullName' => 'Pegawai Uji', 'role' => $role, 'isActive' => true, 'createdAt' => now(), 'updatedAt' => now()]);

        return ['auth_user' => ['id' => $id, 'username' => $id, 'fullName' => 'Pegawai Uji', 'role' => $role, 'source' => 'user']];
    }

    public function test_staff_and_ob_cannot_open_manager_only_pages(): void
    {
        foreach (['STAFFADMIN', 'SUPPORT_OFFICER'] as $role) {
            $session = $this->staff($role, 'acl-'.strtolower($role));
            foreach (['/dashboard/finance', '/dashboard/reports', '/dashboard/reports/export', '/dashboard/stats', '/dashboard/pegawai/data', '/dashboard/pegawai/new', '/dashboard/pegawai/laporan', '/dashboard/pegawai/acl-target', '/dashboard/pegawai/acl-target/edit'] as $url) {
                $this->withSession($session)->get($url)->assertForbidden();
            }
        }
    }

    public function test_staff_cannot_escalate_role_or_reset_passwords(): void
    {
        $session = $this->staff('STAFFADMIN');
        $this->withSession($session)->put('/dashboard/pegawai/data/acl-staff', ['fullName' => 'Pegawai Uji', 'email' => 'acl-staff@example.invalid', 'role' => 'ADMINISTRATOR', 'isActive' => 1])->assertForbidden();
        $this->withSession($session)->post('/dashboard/pegawai/data/acl-staff/reset-password')->assertForbidden();
        $this->withSession($session)->patch('/dashboard/pegawai/data/acl-staff/status')->assertForbidden();
        $this->withSession($session)->post('/dashboard/finance/income', [])->assertForbidden();
        $this->assertSame('STAFFADMIN', DB::table('user')->where('id', 'acl-staff')->value('role'));
    }

    public function test_deactivated_or_deleted_account_loses_existing_session(): void
    {
        $session = $this->staff('STAFFADMIN');
        $this->withSession($session)->get('/dashboard')->assertOk();

        DB::table('user')->where('id', 'acl-staff')->update(['isActive' => false]);
        $this->withSession($session)->get('/dashboard')->assertRedirect('/login');

        DB::table('user')->where('id', 'acl-staff')->delete();
        $this->flushSession();
        $this->app['session']->put('auth_user', $session['auth_user']);
        $this->get('/dashboard')->assertRedirect('/login');
    }

    public function test_login_is_rate_limited_per_username(): void
    {
        $this->staff('STAFFADMIN');
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['username' => 'acl-staff', 'password' => 'salah'])->assertSessionHasErrors('username');
        }
        $this->post('/login', ['username' => 'acl-staff', 'password' => 'rahasia-uji'])
            ->assertSessionHasErrors(['username' => 'Terlalu banyak percobaan masuk. Coba lagi dalam 60 detik.']);
        $this->assertNull(session('auth_user'));
    }

    public function test_print_pages_require_login_or_signed_link(): void
    {
        DB::table('client')->insert(['id' => 'acl-client', 'name' => 'Client Cetak', 'type' => 'individual', 'updatedAt' => now()]);
        DB::table('invoice')->insert(['id' => 'acl-invoice', 'invoiceNumber' => 'ACL/INV/1', 'amount' => 1000, 'status' => 'Belum Bayar', 'date' => today(), 'createdAt' => now(), 'updatedAt' => now()]);

        $this->get('/print/invoice/acl-invoice')->assertRedirect('/login');
        $this->get('/print/invoice/acl-invoice?signature=palsu')->assertRedirect('/login');
        $this->get(URL::signedRoute('print.invoice', ['id' => 'acl-invoice']))->assertOk();
        $this->withSession($this->staff('STAFFADMIN'))->get('/print/invoice/acl-invoice')->assertOk();
        $this->withSession($this->staff('SUPPORT_OFFICER', 'acl-ob'))->get('/print/invoice/acl-invoice')->assertForbidden();
    }
}
