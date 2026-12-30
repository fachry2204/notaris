<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AttendanceEmployeeRecapTest extends TestCase
{
    use DatabaseTransactions;

    private array $admin = ['auth_user' => ['id' => 'ae-admin', 'role' => 'ADMINISTRATOR', 'fullName' => 'Admin Test']];

    private function seedStaff(): void
    {
        DB::table('user')->insert(['id' => 'ae-u', 'username' => 'ae-u', 'email' => 'ae@example.invalid', 'fullName' => 'Pegawai Rekap', 'passwordHash' => 'x', 'role' => 'STAFFADMIN', 'isActive' => true, 'updatedAt' => now()]);
        $cols = collect(DB::select("select column_name n from information_schema.columns where table_schema=schema() and table_name='staff' and is_nullable='NO' and column_default is null and extra not like '%auto%'"))->pluck('n');
        $staff = ['id' => 'ae-s', 'userId' => 'ae-u', 'attendance_enabled' => true, 'createdAt' => '2020-01-01 00:00:00', 'updatedAt' => now(), 'join_date' => '2020-03-02'];
        foreach ($cols as $c) $staff[$c] ??= 'uji';
        DB::table('staff')->insert($staff);
        $loc = fn ($type, $label) => json_encode(['checkIn' => ['workLocationType' => $type, 'locationLabel' => $label]]);
        DB::table('attendance')->insert([
            ['id' => 'ae-a1', 'staffId' => 'ae-s', 'date' => '2020-03-02', 'checkIn' => '2020-03-02 07:30:00', 'checkOut' => '2020-03-02 16:30:00', 'status' => 'Hadir', 'notes' => $loc('Office', 'Kantor Notaris'), 'createdAt' => now(), 'updatedAt' => now()],
            ['id' => 'ae-a2', 'staffId' => 'ae-s', 'date' => '2020-03-03', 'checkIn' => '2020-03-03 23:00:00', 'checkOut' => null, 'status' => 'Hadir', 'notes' => $loc('WFH', 'Rumah'), 'createdAt' => now(), 'updatedAt' => now()],
            ['id' => 'ae-a3', 'staffId' => 'ae-s', 'date' => '2020-03-04', 'checkIn' => null, 'checkOut' => null, 'status' => 'Izin', 'notes' => null, 'createdAt' => now(), 'updatedAt' => now()],
        ]);
    }

    public function test_employee_list_and_detail_recap_match_the_filter(): void
    {
        $this->seedStaff();
        $q = '?start_date=2020-03-01&end_date=2020-03-31&search=Pegawai+Rekap';

        // Maret 2020 sejak masuk 2 Mar: 22 hari kerja = 2 hadir + 1 izin + 19 tidak masuk.
        $this->withSession($this->admin)->get('/dashboard/pegawai/absensi/pegawai'.$q)->assertOk()->assertInertia(fn ($p) => $p->where('employees.0.name', 'Pegawai Rekap')
            ->where('employees.0.present', 2)->where('employees.0.absent', 19)->where('employees.0.leave', 1)->where('employees.0.notCheckedOut', 1)->where('employees.0.total', 22));

        $this->withSession($this->admin)->get('/dashboard/pegawai/absensi/pegawai/ae-s'.$q)->assertOk()->assertInertia(fn ($p) => $p->where('summary.present', 2)->where('summary.late', 1)->where('summary.absent', 19)
            ->where('summary.workSeconds', 9 * 3600)->where('present.0.location', 'Office · Kantor Notaris')->where('present.0.checkIn', '07:30')->where('late.0.date', '2020-03-03')->where('late.0.location', 'WFH · Rumah')
            ->has('absent', 19)->where('absent.0.date', '2020-03-05'));

        DB::table('overtime_requests')->insert(['user_id' => 'ae-u', 'date' => '2020-03-02', 'start_at' => '2020-03-02 17:30:00', 'end_at' => '2020-03-02 19:00:00', 'minutes' => 90, 'reason' => 'uji', 'status' => 'APPROVED', 'attendance_notes' => json_encode(['start' => ['workLocationType' => 'Office', 'locationLabel' => 'Kantor']]), 'created_at' => now(), 'updated_at' => now()]);
        $this->withSession($this->admin)->get('/dashboard/pegawai/absensi/pegawai/ae-s'.$q)->assertInertia(fn ($p) => $p->where('overtimeMinutes', 90)->where('overtime.0.checkIn', '17:30')->where('overtime.0.checkOut', '19:00')->where('overtime.0.location', 'Office · Kantor'));

        // Rentang di luar masa kerja: pegawai yang belum masuk tidak muncul.
        $this->withSession($this->admin)->get('/dashboard/pegawai/absensi/pegawai?start_date=2020-01-01&end_date=2020-01-31&search=Pegawai+Rekap')->assertInertia(fn ($p) => $p->has('employees', 0));
    }

    public function test_only_managers_can_open_the_employee_recap(): void
    {
        $this->seedStaff();
        $staff = ['auth_user' => ['id' => 'x', 'role' => 'STAFFADMIN', 'fullName' => 'S']];
        $this->withSession($staff)->get('/dashboard/pegawai/absensi/pegawai')->assertStatus(403);
        $this->withSession($staff)->get('/dashboard/pegawai/absensi/pegawai/ae-s')->assertStatus(403);
    }
}
