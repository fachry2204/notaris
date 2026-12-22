<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class JobStaleFormTest extends TestCase
{
    use DatabaseTransactions;

    private function admin(): array
    {
        return ['auth_user' => ['id' => 'stale-admin', 'role' => 'ADMINISTRATOR', 'source' => 'admin', 'fullName' => 'Admin Basi']];
    }

    private function seedJob(): array
    {
        DB::table('client')->insert(['id' => 'stale-client', 'name' => 'Klien Basi', 'type' => 'individual', 'updatedAt' => now()]);
        DB::table('user')->insert(['id' => 'stale-emp', 'username' => 'stale-emp', 'email' => 'se@example.invalid', 'fullName' => 'Pegawai Basi', 'passwordHash' => 'x', 'role' => 'STAFFADMIN', 'isActive' => true, 'updatedAt' => now()]);
        DB::table('badan_hukum')->insert(['id' => 'stale-job', 'trackingCode' => 'STALE/001', 'clientId' => 'stale-client', 'title' => 'Judul Awal', 'type' => 'PT', 'status' => 'PENDING', 'priority' => 'MEDIUM', 'updatedAt' => '2026-01-01 10:00:00']);
        DB::table('job_employee_task')->insert(['id' => 'stale-task', 'userId' => 'stale-emp', 'taskType' => 'Drafting', 'badanHukumId' => 'stale-job', 'fee' => 100000, 'createdAt' => now(), 'updatedAt' => now()]);

        return ['clientId' => 'stale-client', 'title' => 'Judul Dari Form Lama', 'type' => 'PT', 'status' => 'PENDING', 'priority' => 'MEDIUM', 'employeeTasks' => [], 'founders' => [], 'description' => 'Ubah judul'];
    }

    public function test_form_opened_before_a_newer_change_cannot_overwrite_it(): void
    {
        $payload = $this->seedJob();
        // Orang lain menyimpan setelah form ini dibuka (updatedAt berubah).
        DB::table('badan_hukum')->where('id', 'stale-job')->update(['title' => 'Judul Terbaru', 'updatedAt' => '2026-01-01 10:05:00']);

        $this->withSession($this->admin())->put('/dashboard/jobs/badan_hukum/stale-job', [...$payload, 'loadedAt' => '2026-01-01 10:00:00'])->assertSessionHasErrors('loadedAt');
        $this->assertSame('Judul Terbaru', DB::table('badan_hukum')->where('id', 'stale-job')->value('title'));
        $this->assertSame(1, DB::table('job_employee_task')->where('id', 'stale-task')->count()); // tugas pegawai tidak terhapus
    }

    public function test_missing_version_is_refused(): void
    {
        $payload = $this->seedJob();

        $this->withSession($this->admin())->call('PUT', '/dashboard/jobs/badan_hukum/stale-job', $payload)->assertSessionHasErrors('loadedAt');
        $this->assertSame('Judul Awal', DB::table('badan_hukum')->where('id', 'stale-job')->value('title'));
    }

    public function test_fresh_form_saves(): void
    {
        $payload = $this->seedJob();

        $loaded = (string) DB::table('badan_hukum')->where('id', 'stale-job')->value('updatedAt');
        $this->withSession($this->admin())->put('/dashboard/jobs/badan_hukum/stale-job', [...$payload, 'loadedAt' => $loaded])->assertSessionHasNoErrors();
        $this->assertSame('Judul Dari Form Lama', DB::table('badan_hukum')->where('id', 'stale-job')->value('title'));
    }

    public function test_changing_fees_marks_the_job_as_changed(): void
    {
        $this->seedJob();
        $this->withSession($this->admin())->patch('/dashboard/jobs/badan_hukum/stale-job/fees', ['employeeTasks' => [['id' => 'stale-task', 'fee' => 250000]]])->assertSessionHasNoErrors();
        $this->assertStringNotContainsString('2026-01-01 10:00:00', (string) DB::table('badan_hukum')->where('id', 'stale-job')->value('updatedAt'));
    }
}
