<?php

namespace Tests\Feature;

use App\Services\AppNotifier;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class NotificationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        DB::beginTransaction();
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    private function manager(string $id = 'ntf-admin-a'): array
    {
        return ['auth_user' => ['id' => $id, 'role' => 'ADMINISTRATOR', 'source' => 'admin', 'fullName' => 'Admin Notif']];
    }

    private function staff(): array
    {
        return ['auth_user' => ['id' => 'ntf-staff', 'role' => 'STAFFADMIN', 'source' => 'user', 'fullName' => 'Staf Notif']];
    }

    public function test_managers_receive_notification_except_the_actor(): void
    {
        DB::table('admin')->insert([
            ['id' => 'ntf-admin-a', 'username' => 'ntf-a', 'email' => 'a@example.test', 'fullName' => 'A', 'role' => 'ADMINISTRATOR', 'isActive' => true, 'passwordHash' => 'x', 'createdAt' => now(), 'updatedAt' => now()],
            ['id' => 'ntf-admin-b', 'username' => 'ntf-b', 'email' => 'b@example.test', 'fullName' => 'B', 'role' => 'PIMPINAN', 'isActive' => true, 'passwordHash' => 'x', 'createdAt' => now(), 'updatedAt' => now()],
        ]);

        app(AppNotifier::class)->notify('quotation', 'Quotation baru dibuat', 'Tes', '/dashboard/quotation/x', 'admin:ntf-admin-a');

        $recipients = DB::table('app_notifications')->pluck('recipient')->all();
        $this->assertContains('admin:ntf-admin-b', $recipients);
        $this->assertNotContains('admin:ntf-admin-a', $recipients);
    }

    public function test_manager_sees_own_notifications_and_staff_sees_none(): void
    {
        DB::table('app_notifications')->insert([
            'id' => 'ntf-row-1', 'recipient' => 'admin:ntf-admin-a', 'type' => 'invoice', 'title' => 'Invoice baru dibuat',
            'body' => 'Tes', 'url' => null, 'readAt' => null, 'createdAt' => now(),
        ]);

        $this->withSession($this->manager())->getJson('/dashboard/notifications')
            ->assertOk()
            ->assertJsonFragment(['title' => 'Invoice baru dibuat']);

        $this->withSession($this->staff())->getJson('/dashboard/notifications')
            ->assertOk()
            ->assertJsonPath('unread', 0)
            ->assertJsonCount(0, 'items');
    }

    public function test_read_marks_only_own_notification(): void
    {
        DB::table('app_notifications')->insert([
            'id' => 'ntf-row-2', 'recipient' => 'admin:ntf-admin-a', 'type' => 'job', 'title' => 'Berkas', 'body' => null, 'url' => null, 'readAt' => null, 'createdAt' => now(),
        ]);

        $this->withSession($this->staff())->postJson('/dashboard/notifications/ntf-row-2/read')->assertOk();
        $this->assertNull(DB::table('app_notifications')->where('id', 'ntf-row-2')->value('readAt'));

        $this->withSession($this->manager())->postJson('/dashboard/notifications/read-all')->assertOk();
        $this->assertNotNull(DB::table('app_notifications')->where('id', 'ntf-row-2')->value('readAt'));
    }

    public function test_subscription_requires_manager_and_https_endpoint(): void
    {
        $payload = ['endpoint' => 'https://push.example.test/sub/abc', 'keys' => ['p256dh' => 'p', 'auth' => 'a']];

        $this->withSession($this->staff())->postJson('/dashboard/notifications/push-subscription', $payload)->assertForbidden();
        $this->withSession($this->manager())->postJson('/dashboard/notifications/push-subscription', ['endpoint' => 'http://insecure.test', 'keys' => ['p256dh' => 'p', 'auth' => 'a']])->assertStatus(422);
        $this->withSession($this->manager())->postJson('/dashboard/notifications/push-subscription', $payload)->assertOk();
        $this->assertSame(1, DB::table('push_subscriptions')->where('recipient', 'admin:ntf-admin-a')->count());
    }

    public function test_absent_report_runs_once_after_cutoff_and_skips_managers(): void
    {
        DB::table('admin')->insert(['id' => 'ntf-admin-c', 'username' => 'ntf-c', 'email' => 'c@example.test', 'fullName' => 'C', 'role' => 'PIMPINAN', 'isActive' => true, 'passwordHash' => 'x', 'createdAt' => now(), 'updatedAt' => now()]);
        DB::table('user')->insert([
            ['id' => 'ntf-user-x', 'username' => 'ntf-x', 'email' => 'x@example.test', 'fullName' => 'Pegawai Tidak Absen', 'role' => 'STAFFADMIN', 'isActive' => true, 'passwordHash' => 'x', 'createdAt' => now(), 'updatedAt' => now()],
            ['id' => 'ntf-user-y', 'username' => 'ntf-y', 'email' => 'y@example.test', 'fullName' => 'Pegawai Sudah Absen', 'role' => 'STAFFADMIN', 'isActive' => true, 'passwordHash' => 'x', 'createdAt' => now(), 'updatedAt' => now()],
        ]);
        DB::table('staff')->insert([
            ['id' => 'ntf-staff-x', 'userId' => 'ntf-user-x', 'attendance_enabled' => true, 'payroll_enabled' => false, 'createdAt' => now(), 'updatedAt' => now()],
            ['id' => 'ntf-staff-y', 'userId' => 'ntf-user-y', 'attendance_enabled' => true, 'payroll_enabled' => false, 'createdAt' => now(), 'updatedAt' => now()],
        ]);
        DB::table('attendance')->insert(['id' => 'ntf-att-y', 'staffId' => 'ntf-staff-y', 'date' => '2001-01-02 00:00:00', 'checkIn' => now(), 'status' => 'Hadir', 'createdAt' => now(), 'updatedAt' => now()]);

        $service = app(\App\Services\AttendanceAlertService::class);
        // Tanggal tetap (Selasa) agar tidak bergantung pada laporan yang sudah tercatat untuk hari ini.
        $before = now('Asia/Jakarta')->setDate(2001, 1, 2)->setTime(11, 0);
        $this->assertFalse($service->reportAbsentees($before)['notified']);

        $cutoff = now('Asia/Jakarta')->setDate(2001, 1, 2)->setTime(12, 5);
        $first = $service->reportAbsentees($cutoff);
        $this->assertTrue($first['notified']);
        $this->assertGreaterThanOrEqual(1, $first['absent']);
        $this->assertFalse($service->reportAbsentees($cutoff)['notified']);

        $notification = DB::table('app_notifications')->where('type', 'attendance-absent')->where('recipient', 'admin:ntf-admin-c')->first();
        $this->assertNotNull($notification);
        $this->assertStringContainsString('Pegawai Tidak Absen', (string) $notification->body);
        $this->assertStringNotContainsString('Pegawai Sudah Absen', (string) $notification->body);
        $this->assertSame(1, DB::table('app_notifications')->where('recipient', 'admin:ntf-admin-c')->where('type', 'attendance-absent')->count());
    }

    public function test_absent_report_cutoff_follows_attendance_settings(): void
    {
        DB::table('app_settings')->updateOrInsert(
            ['settings_key' => 'ATTENDANCE_SETTINGS'],
            ['id' => 'ntf-attendance-settings', 'settings_value' => json_encode(['absent_report_time' => '13:30']), 'created_at' => now(), 'updated_at' => now()],
        );

        $service = app(\App\Services\AttendanceAlertService::class);
        $this->assertSame('13:30', $service->cutoff());
        $this->assertFalse($service->reportAbsentees(now('Asia/Jakarta')->setTime(12, 45))['notified']);
    }

    public function test_absent_report_skips_non_workdays(): void
    {
        DB::table('app_settings')->updateOrInsert(
            ['settings_key' => 'ATTENDANCE_SETTINGS'],
            ['id' => 'ntf-workdays', 'settings_value' => json_encode(['absent_report_time' => '12:00', 'workdays' => [1, 2, 3, 4, 5]]), 'created_at' => now(), 'updated_at' => now()],
        );
        $service = app(\App\Services\AttendanceAlertService::class);

        $saturday = now('Asia/Jakarta')->next(\Carbon\CarbonInterface::SATURDAY)->setTime(13, 0);
        $this->assertFalse($service->reportAbsentees($saturday)['notified']);
        $this->assertSame([1, 2, 3, 4, 5], $service->workdays());
    }

    public function test_read_notifications_disappear_from_the_list(): void
    {
        DB::table('app_notifications')->insert([
            ['id' => 'ntf-new', 'recipient' => 'admin:ntf-admin-a', 'type' => 'job', 'title' => 'Belum dibaca', 'body' => null, 'url' => null, 'readAt' => null, 'createdAt' => now()],
            ['id' => 'ntf-old', 'recipient' => 'admin:ntf-admin-a', 'type' => 'job', 'title' => 'Sudah dibaca', 'body' => null, 'url' => null, 'readAt' => now(), 'createdAt' => now()->subMinute()],
        ]);

        $this->withSession($this->manager())->getJson('/dashboard/notifications')
            ->assertJsonFragment(['title' => 'Belum dibaca'])
            ->assertJsonMissing(['title' => 'Sudah dibaca']);

        $this->withSession($this->manager())->postJson('/dashboard/notifications/read-all')->assertOk();

        $this->withSession($this->manager())->getJson('/dashboard/notifications')
            ->assertJsonPath('unread', 0)
            ->assertJsonMissing(['title' => 'Belum dibaca']);
    }
}
