<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PayrollRefreshDraftTest extends TestCase
{
    use DatabaseTransactions;

    private function admin(): array
    {
        return ['auth_user' => ['id' => 'local-test-admin', 'role' => 'ADMINISTRATOR', 'fullName' => 'Admin Test']];
    }

    private function salary(int $base): void
    {
        $this->withSession($this->admin())->put('/dashboard/payroll/salaries/rf-user', ['base_salary' => $base, 'allowance' => 0, 'other_allowances' => [], 'bpjs_health' => 0, 'bpjs_employment' => 0, 'reason' => 'Revisi'])->assertSessionHasNoErrors();
    }

    public function test_refresh_recalculates_the_draft_in_place_and_only_for_drafts(): void
    {
        DB::table('user')->update(['isActive' => false]);
        DB::table('user')->insert(['id' => 'rf-user', 'username' => 'rf-user', 'email' => 'rf@example.invalid', 'fullName' => 'Pegawai Refresh', 'passwordHash' => 'x', 'role' => 'STAFFADMIN', 'isActive' => true, 'updatedAt' => now()]);
        DB::table('staff')->insert(['id' => 'rf-staff', 'userId' => 'rf-user', 'attendance_enabled' => false, 'createdAt' => now(), 'updatedAt' => now()]);
        $this->salary(3000000);
        $this->withSession($this->admin())->post('/dashboard/payroll', ['period' => '2020-07', 'payment_date' => '2020-08-01'])->assertSessionHasNoErrors();
        $id = (int) DB::table('payroll_periods')->where('period', '2020-07')->value('id');
        $this->assertSame(3000000, (int) DB::table('payroll_items')->where('payroll_period_id', $id)->value('net_salary'));

        $this->salary(3500000); // revisi gaji setelah draf dibuat
        $this->withSession($this->admin())->post("/dashboard/payroll/{$id}/refresh")->assertSessionHasNoErrors();

        $this->assertSame($id, (int) DB::table('payroll_periods')->where('period', '2020-07')->value('id')); // draf yang sama
        $this->assertSame('2020-08-01', substr((string) DB::table('payroll_periods')->where('id', $id)->value('payment_date'), 0, 10));
        $this->assertSame(1, DB::table('payroll_items')->where('payroll_period_id', $id)->count());
        $this->assertSame(3500000, (int) DB::table('payroll_items')->where('payroll_period_id', $id)->value('net_salary'));

        DB::table('payroll_periods')->where('id', $id)->update(['status' => 'REVIEWED']);
        $this->withSession($this->admin())->post("/dashboard/payroll/{$id}/refresh")->assertSessionHasErrors('status');
        $this->assertSame(3500000, (int) DB::table('payroll_items')->where('payroll_period_id', $id)->value('net_salary'));
        $this->withSession(['auth_user' => ['id' => 's', 'role' => 'SUPPORT_OFFICER', 'fullName' => 'S']])->post("/dashboard/payroll/{$id}/refresh")->assertForbidden();
    }
}
