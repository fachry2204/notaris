<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PayrollTaskDetailTest extends TestCase
{
    use DatabaseTransactions;

    public function test_task_detail_for_payroll_modal_is_limited_to_admin_and_leadership(): void
    {
        DB::table('user')->insert(['id' => 'td-user', 'username' => 'td-user', 'email' => 'td@example.invalid', 'fullName' => 'Pegawai Tugas', 'passwordHash' => 'x', 'role' => 'STAFFADMIN', 'isActive' => true, 'updatedAt' => now()]);
        DB::table('client')->insert(['id' => 'td-client', 'name' => 'Klien Uji Tugas', 'createdAt' => now(), 'updatedAt' => now()]);
        DB::table('badan_hukum')->insert(['id' => 'td-job', 'trackingCode' => 'TD-0001', 'clientId' => 'td-client', 'title' => 'PT Uji - Pendirian', 'type' => 'PT', 'pengurusanUntuk' => 'PT Uji', 'status' => 'PROSES', 'createdAt' => now(), 'updatedAt' => now()]);
        DB::table('job_employee_task')->insert(['id' => 'td-task', 'userId' => 'td-user', 'taskType' => 'PIC', 'fee' => 100000, 'isPaid' => false, 'badanHukumId' => 'td-job', 'createdAt' => now(), 'updatedAt' => now()]);

        $admin = ['auth_user' => ['id' => 'local-test-admin', 'role' => 'ADMINISTRATOR', 'fullName' => 'Admin Test']];
        $this->withSession($admin)->getJson('/dashboard/payroll/tasks/td-task')->assertOk()->assertJson([
            'task' => 'PIC', 'employee' => 'Pegawai Tugas', 'fee' => 100000, 'is_paid' => false,
            'job' => ['type' => 'badan_hukum', 'id' => 'td-job', 'title' => 'PT Uji - Pendirian', 'tracking_code' => 'TD-0001', 'client' => 'Klien Uji Tugas'],
        ]);
        $this->withSession($admin)->getJson('/dashboard/payroll/tasks/tidak-ada')->assertNotFound();

        $staff = ['auth_user' => ['id' => 'td-user', 'role' => 'STAFFADMIN', 'fullName' => 'Pegawai Tugas']];
        $this->withSession($staff)->getJson('/dashboard/payroll/tasks/td-task')->assertForbidden();
    }
}
