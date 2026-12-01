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
            ->assertJsonPath('unread', 1)
            ->assertJsonPath('items.0.title', 'Invoice baru dibuat');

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
}
