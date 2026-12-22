<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PayrollFeeTest extends TestCase
{
    use DatabaseTransactions;

    private function admin(): array
    {
        return ['auth_user' => ['id' => 'local-test-admin', 'role' => 'ADMINISTRATOR', 'fullName' => 'Admin Test']];
    }

    private function seedFeeData(): void
    {
        DB::table('user')->update(['isActive' => false]);
        DB::table('user')->insert(['id' => 'pf-user', 'username' => 'pf-user', 'email' => 'pf@example.invalid', 'fullName' => 'Pegawai Fee', 'passwordHash' => 'x', 'role' => 'STAFFADMIN', 'isActive' => true, 'updatedAt' => now()]);
        DB::table('staff')->insert(['id' => 'pf-staff', 'userId' => 'pf-user', 'createdAt' => now(), 'updatedAt' => now()]);
        $this->withSession($this->admin())->put('/dashboard/payroll/salaries/pf-user', ['base_salary' => 3000000, 'allowance' => 0, 'other_allowances' => [], 'bpjs_health' => 0, 'bpjs_employment' => 0, 'reason' => 'Awal'])->assertSessionHasNoErrors();
        DB::table('client')->insert(['id' => 'pf-client', 'name' => 'Klien Fee', 'type' => 'individual', 'createdAt' => now(), 'updatedAt' => now()]);
        foreach (['pf-job-1' => '2020-03-10', 'pf-job-2' => null] as $job => $signed) {
            DB::table('badan_hukum')->insert(['id' => $job, 'trackingCode' => strtoupper($job), 'clientId' => 'pf-client', 'title' => 'Berkas '.$job, 'type' => 'PT / PMA', 'status' => 'PROSES', 'priority' => 'MEDIUM', 'createdAt' => now(), 'updatedAt' => now()]);
            if ($signed) DB::table('signed_deeds')->insert(['job_type' => 'badan_hukum', 'job_id' => $job, 'signed_date' => $signed, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('job_employee_task')->insert(['id' => 'pf-task-'.$job, 'userId' => 'pf-user', 'taskType' => 'Drafting', 'badanHukumId' => $job, 'fee' => 400000, 'createdAt' => now(), 'updatedAt' => now()]);
        }
    }

    public function test_fee_of_signed_deeds_joins_payroll_and_paying_records_one_expense(): void
    {
        $this->seedFeeData();
        $this->withSession($this->admin())->post('/dashboard/payroll', ['period' => '2020-03', 'payment_date' => '2020-04-01'])->assertSessionHasNoErrors();
        $run = DB::table('payroll_periods')->where('period', '2020-03')->first();
        $item = DB::table('payroll_items')->where('payroll_period_id', $run->id)->first();

        $this->assertSame(400000, (int) $item->fee_total);   // hanya berkas yang aktanya sudah ditandatangani
        $this->assertSame(3400000, (int) $item->net_salary);
        $this->assertSame($item->id, (int) DB::table('job_employee_task')->where('id', 'pf-task-pf-job-1')->value('payroll_item_id'));
        $this->assertNull(DB::table('job_employee_task')->where('id', 'pf-task-pf-job-2')->value('payroll_item_id'));

        foreach (['REVIEWED', 'APPROVED', 'PAID'] as $status) {
            $this->withSession($this->admin())->patch('/dashboard/payroll/'.$run->id.'/status', ['status' => $status])->assertSessionHasNoErrors();
        }
        $expense = DB::table('expense')->where('payrollItemId', $item->id)->get();
        $this->assertCount(1, $expense);
        $this->assertSame('Gaji & Fee', $expense[0]->category);
        $this->assertSame(3400000, (int) $expense[0]->amount);
        $this->assertSame(1, (int) DB::table('job_employee_task')->where('id', 'pf-task-pf-job-1')->value('isPaid'));
        $this->assertSame(0, (int) DB::table('job_employee_task')->where('id', 'pf-task-pf-job-2')->value('isPaid'));
    }

    public function test_fee_is_not_counted_twice_and_deleting_draft_releases_tasks(): void
    {
        $this->seedFeeData();
        $this->withSession($this->admin())->post('/dashboard/payroll', ['period' => '2020-03'])->assertSessionHasNoErrors();
        $run = DB::table('payroll_periods')->where('period', '2020-03')->first();
        $this->withSession($this->admin())->post('/dashboard/payroll', ['period' => '2020-04'])->assertSessionHasNoErrors();
        $this->assertSame(0, (int) DB::table('payroll_items')->join('payroll_periods as p', 'p.id', '=', 'payroll_items.payroll_period_id')->where('p.period', '2020-04')->value('fee_total'));

        $this->withSession($this->admin())->delete('/dashboard/payroll/'.$run->id)->assertSessionHasNoErrors();
        $this->assertNull(DB::table('job_employee_task')->where('id', 'pf-task-pf-job-1')->value('payroll_item_id'));
    }

    public function test_task_page_payment_is_refused_for_payroll_employees_but_allowed_without_payroll(): void
    {
        $this->seedFeeData();
        $this->withSession($this->admin())->patch('/dashboard/tasks/pf-task-pf-job-1/payment', ['confirmed' => true])->assertStatus(422);
        DB::table('staff')->where('id', 'pf-staff')->update(['payroll_enabled' => false]);
        $this->withSession($this->admin())->patch('/dashboard/tasks/pf-task-pf-job-1/payment', ['confirmed' => true])->assertSessionHasNoErrors();
        $this->assertSame(1, (int) DB::table('job_employee_task')->where('id', 'pf-task-pf-job-1')->value('isPaid'));
    }
}
