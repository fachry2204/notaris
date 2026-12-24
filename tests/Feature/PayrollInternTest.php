<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PayrollInternTest extends TestCase
{
    use DatabaseTransactions;

    private function admin(): array
    {
        return ['auth_user' => ['id' => 'local-test-admin', 'role' => 'ADMINISTRATOR', 'fullName' => 'Admin Test']];
    }

    public function test_intern_without_existing_salary_profile_can_be_saved_with_empty_base_salary(): void
    {
        DB::table('user')->insert(['id' => 'in2-user', 'username' => 'in2-user', 'email' => 'in2@example.invalid', 'fullName' => 'Magang Baru', 'passwordHash' => 'x', 'role' => 'STAFFADMIN', 'isActive' => true, 'updatedAt' => now()]);
        DB::table('staff')->insert(['id' => 'in2-staff', 'userId' => 'in2-user', 'attendance_enabled' => true, 'createdAt' => now(), 'updatedAt' => now()]);
        $body = ['is_intern' => true, 'meal_allowance' => 70000, 'base_salary' => null, 'allowance' => 0, 'other_allowances' => [], 'bpjs_health' => 0, 'bpjs_employment' => 0, 'overtime_rate' => null, 'reason' => 'Anak magang baru'];
        $this->withSession($this->admin())->put('/dashboard/payroll/salaries/in2-user', $body)->assertSessionHasNoErrors();
        $this->assertSame(70000, (int) DB::table('payroll_profiles')->where('user_id', 'in2-user')->value('meal_allowance'));
        // Bukan magang: gaji pokok tetap wajib.
        $this->withSession($this->admin())->put('/dashboard/payroll/salaries/in2-user', [...$body, 'is_intern' => false])->assertSessionHasErrors('base_salary');
    }

    public function test_intern_gets_meal_allowance_for_complete_days_only_without_deductions(): void
    {
        DB::table('user')->update(['isActive' => false]);
        DB::table('user')->insert(['id' => 'in-user', 'username' => 'in-user', 'email' => 'in@example.invalid', 'fullName' => 'Anak Magang', 'passwordHash' => 'x', 'role' => 'STAFFADMIN', 'isActive' => true, 'updatedAt' => now()]);
        DB::table('staff')->insert(['id' => 'in-staff', 'userId' => 'in-user', 'attendance_enabled' => true, 'createdAt' => now(), 'updatedAt' => now()]);
        // Gaji pokok dan BPJS yang dikirim diabaikan untuk magang.
        $this->withSession($this->admin())->put('/dashboard/payroll/salaries/in-user', ['is_intern' => true, 'meal_allowance' => 25000, 'base_salary' => 9999999, 'allowance' => 500000, 'other_allowances' => [], 'bpjs_health' => 100000, 'bpjs_employment' => 100000, 'reason' => 'Magang'])->assertSessionHasNoErrors();
        $profile = DB::table('payroll_profiles')->where('user_id', 'in-user')->first();
        $this->assertSame([0, 0, 0, 25000], [(int) $profile->base_salary, (int) $profile->allowance, (int) $profile->bpjs_health, (int) $profile->meal_allowance]);

        // 3 hari: tepat waktu, sangat telat (tetap dihitung), dan satu hari tanpa absen pulang (tidak dihitung).
        foreach ([['2020-05-04', '08:00', '17:00'], ['2020-05-05', '13:30', '18:00'], ['2020-05-06', '08:00', null]] as $i => [$date, $in, $out]) {
            DB::table('attendance')->insert(['id' => 'in-att-'.$i, 'staffId' => 'in-staff', 'date' => $date, 'checkIn' => "$date $in:00", 'checkOut' => $out ? "$date $out:00" : null, 'createdAt' => now(), 'updatedAt' => now()]);
        }
        DB::table('overtime_requests')->insert(['user_id' => 'in-user', 'date' => '2020-05-04', 'start_at' => '2020-05-04 17:00:00', 'end_at' => '2020-05-04 19:00:00', 'minutes' => 120, 'reason' => 'Uji', 'status' => 'APPROVED', 'created_at' => now(), 'updated_at' => now()]);
        $this->withSession($this->admin())->post('/dashboard/payroll', ['period' => '2020-05'])->assertSessionHasNoErrors();
        $item = DB::table('payroll_items')->where('user_id', 'in-user')->first();

        $this->assertSame(0, (int) $item->base_salary);
        $this->assertSame(50000, (int) $item->allowance);       // 2 hari x 25.000
        $this->assertSame(0, (int) $item->late_deduction);
        $this->assertSame(0, (int) $item->other_deduction);
        $this->assertSame(50000, (int) $item->net_salary);
        $this->assertSame(2, json_decode($item->salary_details, true)['intern']['days']);
        $this->assertSame(120, (int) json_decode($item->salary_details, true)['accepted_overtime_minutes']);   // lembur tetap dicatat
    }
}
