<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PayrollOvertimePayTest extends TestCase
{
    use DatabaseTransactions;

    private function admin(): array
    {
        return ['auth_user' => ['id' => 'local-test-admin', 'role' => 'ADMINISTRATOR', 'fullName' => 'Admin Test']];
    }

    private function employee(string $id, ?int $rate): void
    {
        DB::table('user')->insert(['id' => $id, 'username' => $id, 'email' => $id.'@example.invalid', 'fullName' => 'Pegawai '.$id, 'passwordHash' => 'x', 'role' => 'STAFFADMIN', 'isActive' => true, 'updatedAt' => now()]);
        DB::table('staff')->insert(['id' => 's-'.$id, 'userId' => $id, 'attendance_enabled' => true, 'createdAt' => now(), 'updatedAt' => now()]);
        $this->withSession($this->admin())->put('/dashboard/payroll/salaries/'.$id, ['base_salary' => 3000000, 'allowance' => 0, 'other_allowances' => [], 'bpjs_health' => 0, 'bpjs_employment' => 0, 'overtime_rate' => $rate, 'reason' => 'Awal'])->assertSessionHasNoErrors();
        DB::table('overtime_requests')->insert(['user_id' => $id, 'date' => '2020-06-03', 'start_at' => '2020-06-03 17:00:00', 'end_at' => '2020-06-03 19:30:00', 'minutes' => 150, 'reason' => 'Uji', 'status' => 'APPROVED', 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_overtime_is_paid_with_default_rate_or_the_employee_custom_rate(): void
    {
        DB::table('user')->update(['isActive' => false]);
        $this->employee('ot-default', null);   // pakai tarif default
        $this->employee('ot-custom', 30000);   // tarif khusus
        $this->withSession($this->admin())->put('/dashboard/payroll/settings', ['rules' => [], 'overtime_rate' => 20000])->assertSessionHasNoErrors();

        $this->withSession($this->admin())->post('/dashboard/payroll', ['period' => '2020-06'])->assertSessionHasNoErrors();
        $items = DB::table('payroll_items')->get()->keyBy('user_id');

        $this->assertSame(50000, (int) $items['ot-default']->overtime_pay);   // 150 menit = 2,5 jam x 20.000
        $this->assertSame(3050000, (int) $items['ot-default']->net_salary);
        $this->assertSame(75000, (int) $items['ot-custom']->overtime_pay);    // 2,5 jam x 30.000
        $this->assertSame(3075000, (int) $items['ot-custom']->net_salary);
    }

    public function test_no_rate_set_means_no_overtime_pay(): void
    {
        DB::table('user')->update(['isActive' => false]);
        $this->employee('ot-none', null);
        $this->withSession($this->admin())->put('/dashboard/payroll/settings', ['rules' => []])->assertSessionHasNoErrors();
        $this->withSession($this->admin())->post('/dashboard/payroll', ['period' => '2020-06'])->assertSessionHasNoErrors();
        $this->assertSame(0, (int) DB::table('payroll_items')->where('user_id', 'ot-none')->value('overtime_pay'));
    }
}
