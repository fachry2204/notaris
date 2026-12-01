<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AttendanceOffTest extends TestCase
{
    private function makeAccount(string $id, int $attendanceEnabled): void
    {
        DB::table('user')->insert([
            'id' => $id, 'username' => $id, 'email' => $id.'@example.invalid', 'passwordHash' => 'unused',
            'fullName' => 'Pimpinan Uji', 'role' => 'PIMPINAN', 'isActive' => true, 'createdAt' => now(), 'updatedAt' => now(),
        ]);
        DB::table('staff')->insert([
            'id' => 'staff-'.$id, 'userId' => $id, 'attendance_enabled' => $attendanceEnabled, 'payroll_enabled' => 0,
            'createdAt' => now(), 'updatedAt' => now(),
        ]);
    }

    public function test_account_outside_attendance_sees_no_check_in_form_or_own_attendance(): void
    {
        DB::beginTransaction();
        try {
            $this->makeAccount('att-off-user', 0);
            $session = ['auth_user' => ['id' => 'att-off-user', 'role' => 'PIMPINAN', 'source' => 'user', 'fullName' => 'Pimpinan Uji']];

            $this->withSession($session)->get('/dashboard/pegawai/absensi/absenku')
                ->assertOk()
                ->assertInertia(fn ($page) => $page->where('attendanceDisabled', true)->where('hasStaff', false));

            // Pimpinan dan admin tidak dinilai KPI, jadi halaman KPI-nya tidak tersedia.
            $this->withSession($session)->get('/dashboard/productivity/att-off-user')
                ->assertOk()
                ->assertInertia(fn ($page) => $page->component('Modules/KpiNotApplicable')->where('employee.role', 'PIMPINAN'));
        } finally {
            DB::rollBack();
        }
    }
}
