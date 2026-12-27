<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AttendanceManualCheckoutTest extends TestCase
{
    use DatabaseTransactions;

    private function row(string $id, string $checkIn, ?string $checkOut = null): void
    {
        DB::table('attendance')->insert(['id' => $id, 'staffId' => 'mc-staff', 'date' => '2026-12-10', 'checkIn' => $checkIn, 'checkOut' => $checkOut, 'status' => 'Hadir', 'createdAt' => now(), 'updatedAt' => now()]);
    }

    public function test_manager_checks_out_manually_at_17_and_others_cannot(): void
    {
        $this->row('mc-1', '2026-12-10 08:05:00');
        $admin = ['auth_user' => ['id' => 'local-test-admin', 'role' => 'PIMPINAN', 'fullName' => 'Pimpinan Test']];
        $staff = ['auth_user' => ['id' => 'mc-user', 'role' => 'STAFFADMIN', 'fullName' => 'Pegawai']];

        $this->withSession($staff)->post('/dashboard/pegawai/absensi/mc-1/checkout')->assertForbidden();
        $this->assertNull(DB::table('attendance')->where('id', 'mc-1')->value('checkOut'));

        $this->withSession($admin)->post('/dashboard/pegawai/absensi/mc-1/checkout')->assertSessionHas('success');
        $this->assertSame('2026-12-10 17:00:00', (string) DB::table('attendance')->where('id', 'mc-1')->value('checkOut'));

        // sudah checkout: tidak bisa diulang
        $this->withSession($admin)->post('/dashboard/pegawai/absensi/mc-1/checkout')->assertSessionHasErrors('checkOut');
    }

    public function test_checkout_after_17_is_refused_and_edit_rejects_checkout_before_checkin(): void
    {
        $this->row('mc-2', '2026-12-10 18:30:00');
        $admin = ['auth_user' => ['id' => 'local-test-admin', 'role' => 'ADMINISTRATOR', 'fullName' => 'Admin Test']];
        $this->withSession($admin)->post('/dashboard/pegawai/absensi/mc-2/checkout')->assertSessionHasErrors('checkOut');
        $this->assertNull(DB::table('attendance')->where('id', 'mc-2')->value('checkOut'));

        $this->withSession($admin)->put('/dashboard/pegawai/absensi/mc-2', ['checkIn' => '2026-12-10 18:30', 'checkOut' => '2026-12-10 08:00'])->assertSessionHasErrors('checkOut');
        $this->withSession($admin)->put('/dashboard/pegawai/absensi/mc-2', ['checkIn' => '2026-12-10 08:00', 'checkOut' => '2026-12-10 17:30'])->assertSessionHas('success');
    }
}
