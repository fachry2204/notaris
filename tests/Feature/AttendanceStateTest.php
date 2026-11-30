<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AttendanceStateTest extends TestCase
{
    use DatabaseTransactions;

    private string $userId = 'state-staff';
    private string $staffId = 'state-staff-profile';

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('user')->insert(['id' => $this->userId, 'username' => $this->userId, 'email' => 'state@example.invalid', 'passwordHash' => 'x', 'fullName' => 'Staff Status', 'role' => 'STAFFADMIN', 'isActive' => true, 'createdAt' => now(), 'updatedAt' => now()]);
        DB::table('staff')->insert(['id' => $this->staffId, 'userId' => $this->userId, 'attendance_enabled' => true, 'payroll_enabled' => false, 'createdAt' => now(), 'updatedAt' => now()]);
    }

    private function stateAfterVisit(): string
    {
        $session = ['auth_user' => ['id' => $this->userId, 'username' => $this->userId, 'fullName' => 'Staff Status', 'role' => 'STAFFADMIN', 'source' => 'user']];

        return $this->withSession($session)->get('/dashboard')->viewData('page')['props']['attendanceState'];
    }

    private function markAttendance(?string $checkOut = null): void
    {
        DB::table('attendance')->insert(['id' => 'att-'.uniqid(), 'staffId' => $this->staffId, 'date' => now(), 'checkIn' => now(), 'checkOut' => $checkOut, 'status' => 'Hadir', 'createdAt' => now(), 'updatedAt' => now()]);
    }

    public function test_status_starts_at_check_in_and_advances_through_overtime(): void
    {
        $this->assertSame('checkin', $this->stateAfterVisit());

        $this->markAttendance();
        $this->assertSame('checkout', $this->stateAfterVisit());

        DB::table('attendance')->where('staffId', $this->staffId)->update(['checkOut' => now()]);
        $this->assertSame('overtime-start', $this->stateAfterVisit());

        DB::table('overtime_requests')->insert(['user_id' => $this->userId, 'date' => today(), 'start_at' => now(), 'end_at' => null, 'minutes' => 0, 'reason' => 'Penyelesaian akta', 'status' => 'ACTIVE', 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame('overtime-finish', $this->stateAfterVisit());

        DB::table('overtime_requests')->where('user_id', $this->userId)->update(['status' => 'PENDING', 'end_at' => now(), 'minutes' => 30]);
        $this->assertSame('done', $this->stateAfterVisit());
    }

    public function test_staff_home_receives_attendance_state_as_prop(): void
    {
        $this->markAttendance();
        $session = ['auth_user' => ['id' => $this->userId, 'username' => $this->userId, 'fullName' => 'Staff Status', 'role' => 'STAFFADMIN', 'source' => 'user']];

        $this->withSession($session)->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Dashboard')->where('attendanceState', 'checkout'));
    }
}
