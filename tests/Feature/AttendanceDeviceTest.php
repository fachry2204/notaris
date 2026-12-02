<?php

namespace Tests\Feature;

use App\Http\Controllers\AttendanceController;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class AttendanceDeviceTest extends TestCase
{
    private function agentRequest(string $agent): Request
    {
        return Request::create('/', 'GET', [], [], [], ['HTTP_USER_AGENT' => $agent]);
    }

    public function test_device_type_is_read_from_the_user_agent(): void
    {
        $this->assertSame('Desktop', AttendanceController::deviceType($this->agentRequest('Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/120.0')));
        $this->assertSame('Desktop', AttendanceController::deviceType($this->agentRequest('Mozilla/5.0 (Macintosh; Intel Mac OS X 14_0) Safari/605.1')));
        $this->assertSame('Mobile', AttendanceController::deviceType($this->agentRequest('Mozilla/5.0 (iPhone; CPU iPhone OS 17_0) Mobile/15E148')));
        $this->assertSame('Mobile', AttendanceController::deviceType($this->agentRequest('Mozilla/5.0 (Linux; Android 14; Pixel 8) Chrome/120 Mobile Safari')));
        $this->assertSame('Tablet', AttendanceController::deviceType($this->agentRequest('Mozilla/5.0 (iPad; CPU OS 17_0 like Mac OS X)')));
        $this->assertSame('Desktop', AttendanceController::deviceType($this->agentRequest('')));
    }

    public function test_check_in_and_check_out_store_device_and_ip(): void
    {
        if (! DB::getSchemaBuilder()->hasColumn('attendance', 'checkInIp')) {
            $this->markTestSkipped('Kolom perangkat belum tersedia.');
        }
        DB::beginTransaction();
        try {
            config(['app.url' => 'http://localhost']);
            url()->forceRootUrl('http://localhost');
            $suffix = strtolower(Str::random(10));
            $userId = 'dev-'.$suffix;
            $staffId = 'staff-'.$userId;
            DB::table('user')->insert(['id' => $userId, 'username' => $userId, 'email' => $userId.'@example.com', 'fullName' => 'Uji Perangkat', 'passwordHash' => 'test', 'role' => 'STAFFADMIN', 'isActive' => true, 'createdAt' => now(), 'updatedAt' => now()]);
            DB::table('staff')->insert(['id' => $staffId, 'userId' => $userId, 'attendance_enabled' => true, 'createdAt' => now(), 'updatedAt' => now()]);
            $session = ['auth_user' => ['id' => $userId, 'role' => 'STAFFADMIN', 'source' => 'user']];
            Storage::fake('public_root');
            $submission = ['workLocationType' => 'WFH', 'locationLabel' => 'Rumah', 'locationSource' => 'manual', 'latitude' => -6.2, 'longitude' => 106.8, 'locationAccuracy' => 10, 'photo' => UploadedFile::fake()->image('foto.jpg')];
            $desktop = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/120.0';

            $this->withSession($session)->withHeaders(['User-Agent' => $desktop])->withServerVariables(['REMOTE_ADDR' => '10.1.2.3'])
                ->post('/dashboard/pegawai/absensi', [...$submission, 'attendanceAction' => 'checkin'])->assertSessionHasNoErrors();
            $record = DB::table('attendance')->where('staffId', $staffId)->first();
            $this->assertSame('Desktop', $record->checkInDevice);
            $this->assertSame('10.1.2.3', $record->checkInIp);

            $mobile = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0) Mobile/15E148';
            $this->withSession($session)->withHeaders(['User-Agent' => $mobile])->withServerVariables(['REMOTE_ADDR' => '10.9.9.9'])
                ->post('/dashboard/pegawai/absensi', [...$submission, 'attendanceAction' => 'checkout'])->assertSessionHasNoErrors();
            $record = DB::table('attendance')->where('id', $record->id)->first();
            $this->assertSame('Mobile', $record->checkOutDevice);
            $this->assertSame('10.9.9.9', $record->checkOutIp);
            $this->assertSame('Desktop', $record->checkInDevice);
        } finally {
            DB::rollBack();
        }
    }
}
