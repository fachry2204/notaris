<?php

namespace Tests\Feature;

use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Memastikan aksi nyata (bukan hanya layanan) menghasilkan notifikasi untuk admin dan pimpinan lain. */
class NotificationFlowTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        DB::beginTransaction();
        config(['app.url' => 'http://localhost']);
        url()->forceRootUrl('http://localhost');
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    private function seedManagers(): array
    {
        DB::table('admin')->insert([
            ['id' => 'flow-admin', 'username' => 'flow-admin', 'email' => 'fa@example.test', 'fullName' => 'Admin Flow', 'role' => 'ADMINISTRATOR', 'isActive' => true, 'passwordHash' => 'x', 'createdAt' => now(), 'updatedAt' => now()],
            ['id' => 'flow-pimpinan', 'username' => 'flow-pimpinan', 'email' => 'fp@example.test', 'fullName' => 'Pimpinan Flow', 'role' => 'PIMPINAN', 'isActive' => true, 'passwordHash' => 'x', 'createdAt' => now(), 'updatedAt' => now()],
        ]);

        return ['auth_user' => ['id' => 'flow-admin', 'username' => 'flow-admin', 'fullName' => 'Admin Flow', 'role' => 'ADMINISTRATOR', 'source' => 'admin']];
    }

    private function quotationPayload(string $subject): array
    {
        return [
            'clientMode' => 'new', 'clientId' => null, 'clientName' => 'PT Flow', 'clientPhone' => '081234567890', 'clientEmail' => '', 'clientAddress' => '',
            'picUserId' => DB::table('user')->where('isActive', true)->value('id'), 'subject' => $subject,
            'quotationDate' => today()->toDateString(), 'validUntil' => today()->addDays(14)->toDateString(), 'status' => 'Draft',
            'discount' => 0, 'taxPercent' => 0, 'notes' => '', 'terms' => '',
            'items' => [['description' => 'Jasa', 'quantity' => 1, 'unit' => 'item', 'unitPrice' => 1000000]],
        ];
    }

    public function test_creating_and_updating_a_quotation_notifies_other_managers_but_not_the_actor(): void
    {
        $session = $this->seedManagers();
        $subject = 'Flow quotation '.uniqid();

        $this->withSession($session)->post('/dashboard/quotation', $this->quotationPayload($subject))->assertSessionHasNoErrors();
        $quotation = DB::table('quotation')->where('subject', $subject)->first();
        $this->assertNotNull($quotation);

        $created = DB::table('app_notifications')->where('type', 'quotation')->where('title', 'Quotation baru dibuat')->get();
        $this->assertContains('admin:flow-pimpinan', $created->pluck('recipient')->all());
        $this->assertNotContains('admin:flow-admin', $created->pluck('recipient')->all());
        $this->assertStringContainsString($quotation->quotationNumber, (string) $created->firstWhere('recipient', 'admin:flow-pimpinan')->body);
        $this->assertStringContainsString('Admin Flow', (string) $created->firstWhere('recipient', 'admin:flow-pimpinan')->body);

        $this->withSession($session)->put('/dashboard/quotation/'.$quotation->id, [...$this->quotationPayload($subject), 'clientMode' => 'new', 'editReason' => 'Uji'])->assertSessionHasNoErrors();
        $this->assertTrue(DB::table('app_notifications')->where('recipient', 'admin:flow-pimpinan')->where('title', 'Quotation diperbarui')->exists());
    }

    public function test_creating_a_job_notifies_other_managers(): void
    {
        $session = $this->seedManagers();
        $clientId = DB::table('client')->value('id');
        $this->assertNotNull($clientId);
        $title = 'Flow berkas '.uniqid();

        $this->withSession($session)->post('/dashboard/jobs', [
            'jobType' => 'badan_hukum', 'clientId' => $clientId, 'title' => $title, 'type' => 'PT / PMA', 'status' => 'PENDING',
            'priority' => 'MEDIUM', 'tanggalMasuk' => today()->toDateString(), 'invoiceAction' => 'none',
        ])->assertSessionHasNoErrors();

        $this->assertNotNull(DB::table('badan_hukum')->where('title', $title)->first());
        $this->assertTrue(DB::table('app_notifications')->where('recipient', 'admin:flow-pimpinan')->where('title', 'Berkas baru didaftarkan')->exists());
        $this->assertFalse(DB::table('app_notifications')->where('recipient', 'admin:flow-admin')->where('title', 'Berkas baru didaftarkan')->exists());
    }

    private function checkInAt(string $when): void
    {
        Storage::fake('public_root');
        $this->seedManagers();
        DB::table('app_settings')->updateOrInsert(
            ['settings_key' => 'ATTENDANCE_SETTINGS'],
            ['id' => 'flow-attendance-settings', 'settings_value' => json_encode(['start_time' => '08:00', 'grace_minutes' => 0, 'workdays' => [1, 2, 3, 4, 5]]), 'created_at' => now(), 'updated_at' => now()],
        );
        DB::table('user')->insert(['id' => 'flow-staff-user', 'username' => 'flow-staff', 'email' => 'fs@example.test', 'fullName' => 'Pegawai Flow', 'passwordHash' => 'x', 'role' => 'STAFFADMIN', 'isActive' => true, 'createdAt' => now(), 'updatedAt' => now()]);
        DB::table('staff')->insert(['id' => 'flow-staff', 'userId' => 'flow-staff-user', 'attendance_enabled' => true, 'createdAt' => now(), 'updatedAt' => now()]);
        Carbon::setTestNow(Carbon::parse($when));

        $this->withSession(['auth_user' => ['id' => 'flow-staff-user', 'role' => 'STAFFADMIN', 'source' => 'user', 'fullName' => 'Pegawai Flow']])
            ->post('/dashboard/pegawai/absensi', [
                'attendanceAction' => 'checkin', 'workLocationType' => 'WFH', 'locationLabel' => 'Rumah', 'locationSource' => 'manual',
                'latitude' => 1, 'longitude' => 0, 'locationAccuracy' => 3, 'photo' => UploadedFile::fake()->image('selfie.jpg'),
            ])->assertSessionHasNoErrors();
        Carbon::setTestNow();
    }

    public function test_late_check_in_on_a_workday_sends_a_late_notification(): void
    {
        $this->checkInAt('2026-12-02 09:30:00'); // Rabu, batas 08:00

        $late = DB::table('app_notifications')->where('recipient', 'admin:flow-pimpinan')->where('type', 'attendance-late')->first();
        $this->assertNotNull($late);
        $this->assertStringContainsString('Pegawai Flow', (string) $late->body);
        $this->assertStringContainsString('09:30', (string) $late->body);
        $this->assertStringContainsString('08:00', (string) $late->body);
    }

    public function test_on_time_check_in_sends_the_normal_attendance_notification(): void
    {
        $this->checkInAt('2026-12-02 07:45:00');

        $this->assertFalse(DB::table('app_notifications')->where('recipient', 'admin:flow-pimpinan')->where('type', 'attendance-late')->exists());
        $this->assertTrue(DB::table('app_notifications')->where('recipient', 'admin:flow-pimpinan')->where('type', 'attendance')->exists());
    }

    public function test_check_in_on_a_non_workday_is_never_reported_as_late(): void
    {
        $this->checkInAt('2026-12-05 09:30:00'); // Sabtu, bukan hari kerja

        $this->assertFalse(DB::table('app_notifications')->where('recipient', 'admin:flow-pimpinan')->where('type', 'attendance-late')->exists());
        $this->assertTrue(DB::table('app_notifications')->where('recipient', 'admin:flow-pimpinan')->where('type', 'attendance')->exists());
    }

    public function test_push_attempt_is_not_aborted_by_the_missing_gmp_bcmath_notice(): void
    {
        // Pustaka Web Push memicu E_USER_NOTICE bila GMP/BCMath tidak ada; Laravel mengubahnya menjadi exception.
        // Push harus tetap dicoba (bukan dibatalkan diam-diam), jadi tidak boleh ada peringatan "notification failed".
        $this->seedManagers();
        $device = \Minishlink\WebPush\VAPID::createVapidKeys();
        DB::table('push_subscriptions')->insert([
            'id' => 'flow-push', 'recipient' => 'admin:flow-pimpinan', 'endpointHash' => hash('sha256', 'http://127.0.0.1:9/unreachable'),
            'endpoint' => 'http://127.0.0.1:9/unreachable', 'p256dh' => $device['publicKey'],
            'auth' => rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '='), 'createdAt' => now(),
        ]);
        Log::spy();

        app(\App\Services\AppNotifier::class)->notify('quotation', 'Uji', 'Isi', '/dashboard', 'admin:flow-admin');

        Log::shouldNotHaveReceived('warning');
        $this->assertTrue(DB::table('app_notifications')->where('recipient', 'admin:flow-pimpinan')->exists());
    }
}
