<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AttendanceDateRangeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        DB::beginTransaction();
        DB::table('user')->insert(['id' => 'range-user', 'username' => 'range-user', 'email' => 'range@example.test', 'fullName' => 'Pegawai Rentang Uji', 'passwordHash' => 'x', 'role' => 'STAFFADMIN', 'isActive' => true, 'createdAt' => now(), 'updatedAt' => now()]);
        DB::table('staff')->insert(['id' => 'range-staff', 'userId' => 'range-user', 'attendance_enabled' => true, 'createdAt' => now(), 'updatedAt' => now()]);
        foreach (['2020-01-05', '2020-02-10', '2020-03-15'] as $i => $day) {
            DB::table('attendance')->insert(['id' => 'range-att-'.($i + 1), 'staffId' => 'range-staff', 'date' => $day.' 00:00:00', 'checkIn' => $day.' 08:00:00', 'status' => 'Hadir', 'createdAt' => now(), 'updatedAt' => now()]);
        }
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    private function manager(): array
    {
        return ['auth_user' => ['id' => 'range-admin', 'role' => 'ADMINISTRATOR', 'source' => 'admin', 'fullName' => 'Admin Rentang']];
    }

    public function test_recap_shows_only_records_inside_the_selected_range(): void
    {
        $this->withSession($this->manager())->get('/dashboard/pegawai/absensi?search=Rentang+Uji&start_date=2020-02-01&end_date=2020-02-28')
            ->assertInertia(fn (Assert $page) => $page
                ->has('records.data', 1)
                ->where('records.data.0.id', 'range-att-2')
                ->where('dateRange.start_date', '2020-02-01')
                ->where('dateRange.end_date', '2020-02-28'));

        $this->withSession($this->manager())->get('/dashboard/pegawai/absensi?search=Rentang+Uji&start_date=2020-01-01&end_date=2020-03-31')
            ->assertInertia(fn (Assert $page) => $page->has('records.data', 3));
    }

    public function test_range_includes_both_boundary_days(): void
    {
        $this->withSession($this->manager())->get('/dashboard/pegawai/absensi?search=Rentang+Uji&start_date=2020-01-05&end_date=2020-03-15')
            ->assertInertia(fn (Assert $page) => $page->has('records.data', 3));
    }

    public function test_without_a_range_the_last_thirty_days_including_today_are_listed(): void
    {
        $this->withSession($this->manager())->get('/dashboard/pegawai/absensi?search=Rentang+Uji')
            ->assertInertia(fn (Assert $page) => $page->has('records.data', 0)
                ->where('dateRange.start_date', today()->subDays(29)->toDateString())
                ->where('dateRange.end_date', today()->toDateString()));
    }

    public function test_invalid_ranges_are_rejected(): void
    {
        $this->withSession($this->manager())->get('/dashboard/pegawai/absensi?start_date=2020-03-01&end_date=2020-02-01')->assertSessionHasErrors('end_date');
        $this->withSession($this->manager())->get('/dashboard/pegawai/absensi?start_date=2020-03-01')->assertSessionHasErrors('end_date');
        $this->withSession($this->manager())->get('/dashboard/pegawai/absensi?start_date=2018-01-01&end_date=2020-03-01')->assertSessionHasErrors('end_date');
    }

    public function test_staff_range_only_covers_their_own_records(): void
    {
        $staff = ['auth_user' => ['id' => 'range-user', 'role' => 'STAFFADMIN', 'source' => 'user', 'fullName' => 'Pegawai Rentang Uji']];
        $this->withSession($staff)->get('/dashboard/pegawai/absensi?start_date=2020-01-01&end_date=2020-02-28')
            ->assertInertia(fn (Assert $page) => $page->has('records.data', 2));
    }

    public function test_stat_cards_follow_the_selected_range(): void
    {
        DB::table('staff')->where('id', '!=', 'range-staff')->update(['attendance_enabled' => false]);
        DB::table('staff')->where('id', 'range-staff')->update(['createdAt' => '2019-01-01 00:00:00']);
        DB::table('attendance')->insert(['id' => 'range-att-late', 'staffId' => 'range-staff', 'date' => '2020-02-11 00:00:00', 'checkIn' => '2020-02-11 09:30:00', 'status' => 'Hadir', 'createdAt' => now(), 'updatedAt' => now()]);

        // 10-14 Feb 2020 (Senin-Jumat): hadir 10 dan 11 (11 terlambat), 12-14 tanpa check-in.
        $this->withSession($this->manager())->get('/dashboard/pegawai/absensi?search=Rentang+Uji&start_date=2020-02-10&end_date=2020-02-14')
            ->assertInertia(fn (Assert $page) => $page
                ->where('stats.mode', 'range')
                ->where('stats.present', 2)
                ->where('stats.late', 1)
                ->where('stats.notCheckedOut', 2)
                ->where('stats.absent', 3));

        $this->withSession($this->manager())->get('/dashboard/pegawai/absensi?search=Rentang+Uji')
            ->assertInertia(fn (Assert $page) => $page->where('stats.mode', 'today'));
    }
}
