<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StaffJoinLeaveDatesTest extends TestCase
{
    use DatabaseTransactions;

    private array $admin = ['auth_user' => ['id' => 'sj-admin', 'role' => 'ADMINISTRATOR', 'fullName' => 'Admin Test']];

    public function test_join_and_leave_dates_are_saved_validated_and_shown(): void
    {
        $base = ['fullName' => 'Pegawai Tanggal', 'username' => 'sj-user', 'email' => 'sj@example.invalid', 'role' => 'STAFFADMIN'];
        $this->withSession($this->admin)->post('/dashboard/pegawai/data', $base + ['join_date' => '2026-05-10', 'leave_date' => '2026-05-01'])->assertSessionHasErrors('leave_date'); // keluar sebelum masuk
        $this->withSession($this->admin)->post('/dashboard/pegawai/data', $base + ['join_date' => '2026-05-10'])->assertSessionHasNoErrors();
        $id = DB::table('user')->where('username', 'sj-user')->value('id');
        $row = DB::table('staff')->where('userId', $id)->first();
        $this->assertSame(['2026-05-10', null], [substr((string) $row->join_date, 0, 10), $row->leave_date]);

        $this->withSession($this->admin)->put("/dashboard/pegawai/data/{$id}", $base + ['isActive' => true, 'join_date' => '2026-05-10', 'leave_date' => '2026-12-31'])->assertSessionHasNoErrors();
        $this->assertSame('2026-12-31', substr((string) DB::table('staff')->where('userId', $id)->value('leave_date'), 0, 10));

        $this->withSession($this->admin)->get('/dashboard/pegawai/data?search=Pegawai+Tanggal')->assertInertia(fn ($p) => $p->where('staff.data.0.join_date', fn ($v) => str_starts_with((string) $v, '2026-05-10'))->where('staff.data.0.leave_date', fn ($v) => str_starts_with((string) $v, '2026-12-31')));
    }

    public function test_absence_deduction_only_counts_days_between_join_and_leave(): void
    {
        DB::table('user')->insert(['id' => 'sj-u', 'username' => 'sj-u', 'email' => 'sju@example.invalid', 'fullName' => 'Pegawai Keluar', 'passwordHash' => 'x', 'role' => 'STAFFADMIN', 'isActive' => true, 'updatedAt' => now()]);
        $cols = collect(DB::select("select column_name n from information_schema.columns where table_schema=schema() and table_name='staff' and is_nullable='NO' and column_default is null and extra not like '%auto%'"))->pluck('n');
        $staff = ['id' => 'sj-s', 'userId' => 'sj-u', 'attendance_enabled' => true, 'payroll_enabled' => true, 'createdAt' => '2020-01-01 00:00:00', 'updatedAt' => now(), 'join_date' => '2020-03-10', 'leave_date' => '2020-03-20'];
        foreach ($cols as $c) $staff[$c] ??= 'uji';
        DB::table('staff')->insert($staff);
        DB::table('payroll_profiles')->insert(['user_id' => 'sj-u', 'base_salary' => 5000000, 'allowance' => 0, 'other_allowances' => '[]', 'bpjs_health' => 0, 'bpjs_employment' => 0, 'absence_deduction' => 100000, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('user')->where('id', '!=', 'sj-u')->update(['isActive' => false]);
        DB::table('staff')->where('id', '!=', 'sj-s')->update(['payroll_enabled' => false]);

        $this->withSession($this->admin)->post('/dashboard/payroll', ['period' => '2020-03'])->assertSessionHasNoErrors();
        // 10-20 Maret 2020 = 9 hari kerja (Sen-Jum); sebelum masuk dan sesudah keluar tidak dihitung.
        $this->assertSame(9 * 100000, (int) DB::table('payroll_items')->where('user_id', 'sj-u')->value('absent_deduction'));
    }
}
