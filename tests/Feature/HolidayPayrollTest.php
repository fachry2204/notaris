<?php

namespace Tests\Feature;

use App\Services\HolidayService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class HolidayPayrollTest extends TestCase
{
    use DatabaseTransactions;

    private array $admin = ['auth_user' => ['id' => 'local-test-admin', 'role' => 'ADMINISTRATOR', 'fullName' => 'Admin Test']];

    public function test_sync_imports_national_and_joint_holidays_without_overwriting_manual(): void
    {
        DB::table('holidays')->insert(['date' => '2031-05-02', 'name' => 'Manual', 'type' => 'joint', 'source' => 'manual', 'created_at' => now(), 'updated_at' => now()]);
        Http::fake(['*' => Http::sequence()->push([
            ['holiday_date' => '2031-1-1', 'holiday_name' => 'Tahun Baru 2031 Masehi', 'is_national_holiday' => true],
            ['holiday_date' => '2031-05-02', 'holiday_name' => 'Dari API', 'is_national_holiday' => true],
            ['holiday_date' => '2031-12-26', 'holiday_name' => 'Cuti Bersama Natal', 'is_national_holiday' => false],
        ])->push('x', 500)]);
        $this->assertGreaterThan(0, app(HolidayService::class)->sync([2031]));
        $this->assertSame('national', DB::table('holidays')->where('date', '2031-01-01')->value('type'));
        $this->assertSame('joint', DB::table('holidays')->where('date', '2031-12-26')->value('type'));
        $this->assertSame('Manual', DB::table('holidays')->where('date', '2031-05-02')->value('name'));

        $this->assertSame(-1, app(HolidayService::class)->sync([2031]));
    }

    public function test_payroll_deducts_absent_workdays_but_not_holidays_or_attended_days(): void
    {
        DB::table('user')->insert(['id' => 'hp-u', 'username' => 'hp-u', 'email' => 'hp@example.invalid', 'fullName' => 'Pegawai Libur', 'passwordHash' => 'x', 'role' => 'STAFFADMIN', 'isActive' => true, 'updatedAt' => now()]);
        $cols = collect(DB::select("select column_name n from information_schema.columns where table_schema=schema() and table_name='staff' and is_nullable='NO' and column_default is null and extra not like '%auto%'"))->pluck('n');
        $staff = ['id' => 'hp-s', 'userId' => 'hp-u', 'attendance_enabled' => true, 'payroll_enabled' => true, 'createdAt' => '2020-01-01 00:00:00', 'updatedAt' => now()];
        foreach ($cols as $c) $staff[$c] ??= 'uji';
        DB::table('staff')->insert($staff);
        DB::table('payroll_profiles')->insert(['user_id' => 'hp-u', 'base_salary' => 5000000, 'allowance' => 0, 'other_allowances' => '[]', 'bpjs_health' => 0, 'bpjs_employment' => 0, 'absence_deduction' => 100000, 'created_at' => now(), 'updated_at' => now()]);
        // Maret 2020: 22 hari kerja (Sen-Jum). Libur 2 hari, hadir 1 hari -> tidak masuk 19 hari.
        DB::table('holidays')->insert([['date' => '2020-03-02', 'name' => 'Libur A', 'type' => 'national', 'source' => 'manual', 'created_at' => now(), 'updated_at' => now()], ['date' => '2020-03-03', 'name' => 'Cuti B', 'type' => 'joint', 'source' => 'manual', 'created_at' => now(), 'updated_at' => now()]]);
        DB::table('attendance')->insert(['id' => 'hp-a', 'staffId' => 'hp-s', 'date' => '2020-03-04', 'checkIn' => '2020-03-04 08:00:00', 'checkOut' => '2020-03-04 17:00:00', 'status' => 'Hadir', 'createdAt' => now(), 'updatedAt' => now()]);
        DB::table('user')->where('id', '!=', 'hp-u')->update(['isActive' => false]);
        DB::table('staff')->where('id', '!=', 'hp-s')->update(['payroll_enabled' => false]);

        $this->withSession($this->admin)->post('/dashboard/payroll', ['period' => '2020-03'])->assertSessionHasNoErrors();
        $item = DB::table('payroll_items')->where('user_id', 'hp-u')->first();
        $this->assertSame(19 * 100000, (int) $item->absent_deduction);
        $this->assertCount(19, json_decode($item->absent_details, true));
        $this->assertSame(5000000 - 1900000, (int) $item->net_salary);

        // Admin menetapkan: 2 Mar (tanggal merah) Masuk, Minggu 1 Mar Masuk, Kamis 5 Mar Libur -> 19 + 1 + 1 - 1 = 20 hari tidak masuk.
        $set = fn ($date, $status) => $this->withSession($this->admin)->post('/dashboard/kalender-libur/atur', ['date' => $date, 'status' => $status, 'reason' => 'Uji'])->assertSessionHasNoErrors();
        $set('2020-03-02', 'work'); $set('2020-03-01', 'work'); $set('2020-03-05', 'off');
        $this->withSession($this->admin)->post('/dashboard/payroll/'.DB::table('payroll_items')->where('user_id', 'hp-u')->value('payroll_period_id').'/refresh')->assertSessionHasNoErrors();
        $this->assertSame(20 * 100000, (int) DB::table('payroll_items')->where('user_id', 'hp-u')->value('absent_deduction'));
    }

    public function test_calendar_endpoint_is_readable_but_only_managers_edit(): void
    {
        Http::fake(['*' => Http::response([], 200)]); // buka kalender memicu sinkron otomatis; jangan menembak API asli
        DB::table('holidays')->insert(['date' => '2032-08-17', 'name' => 'Kemerdekaan', 'type' => 'national', 'source' => 'auto', 'created_at' => now(), 'updated_at' => now()]);
        $this->withSession(['auth_user' => ['id' => 'x', 'role' => 'STAFFADMIN', 'fullName' => 'S']])->getJson('/dashboard/kalender-libur?year=2032')->assertOk()->assertJsonPath('holidays.0.name', 'Kemerdekaan');
        $this->withSession(['auth_user' => ['id' => 'x', 'role' => 'STAFFADMIN', 'fullName' => 'S']])->post('/dashboard/kalender-libur', ['date' => '2032-01-01', 'name' => 'X', 'type' => 'national'])->assertForbidden();
        $this->withSession($this->admin)->post('/dashboard/kalender-libur', ['date' => '2032-01-01', 'name' => 'Tahun Baru', 'type' => 'national'])->assertSessionHas('success');
        $this->assertSame('manual', DB::table('holidays')->where('date', '2032-01-01')->value('source'));
    }

    public function test_opening_an_empty_year_syncs_automatically_once(): void
    {
        Http::fake(['*' => Http::response([['holiday_date' => '2033-01-01', 'holiday_name' => 'Tahun Baru 2033 Masehi', 'is_national_holiday' => true]], 200)]);
        $session = ['auth_user' => ['id' => 'x', 'role' => 'STAFFADMIN', 'fullName' => 'S']];
        $this->withSession($session)->getJson('/dashboard/kalender-libur?year=2033')->assertOk()->assertJsonPath('holidays.0.name', 'Tahun Baru 2033 Masehi');
        $this->withSession($session)->getJson('/dashboard/kalender-libur?year=2033')->assertOk();
        Http::assertSentCount(3); // satu kali sinkron (tahun yang dibuka, tahun ini, tahun depan); pembukaan kedua tidak mengulang
    }

    public function test_dashboard_lists_nobody_as_absent_on_a_holiday(): void
    {
        DB::table('user')->insert(['id' => 'hd-user', 'username' => 'hd-user', 'email' => 'hd@example.invalid', 'fullName' => 'Pegawai Libur', 'passwordHash' => 'x', 'role' => 'STAFFADMIN', 'isActive' => true, 'updatedAt' => now()]);
        DB::table('staff')->insert(['id' => 'hd-staff', 'userId' => 'hd-user', 'attendance_enabled' => true, 'createdAt' => now(), 'updatedAt' => now()]);
        $names = fn () => $this->withSession($this->admin)->get('/dashboard')->viewData('page')['props']['attendanceNotifications']['missing'] ?? [];
        DB::table('holidays')->where('date', today()->toDateString())->delete();
        if (in_array(today()->dayOfWeekIso, app(\App\Services\AttendanceAlertService::class)->workdays(), true)) {
            $this->assertContains('Pegawai Libur', $names());
        }
        DB::table('holidays')->insert(['date' => today()->toDateString(), 'name' => 'Libur Uji', 'type' => 'national', 'source' => 'manual', 'created_at' => now(), 'updated_at' => now()]);
        $this->assertNotContains('Pegawai Libur', $names());
    }

    public function test_year_missing_from_the_main_source_falls_back_to_the_google_calendar(): void
    {
        $ics = "BEGIN:VCALENDAR\r\nBEGIN:VEVENT\r\nDTSTART;VALUE=DATE:20340101\r\nSUMMARY:Tahun Baru Masehi\r\nEND:VEVENT\r\nBEGIN:VEVENT\r\nDTSTART;VALUE=DATE:20341224\r\nSUMMARY:Cuti Bersama Natal\r\nEND:VEVENT\r\nBEGIN:VEVENT\r\nDTSTART;VALUE=DATE:20330101\r\nSUMMARY:Tahun lain\r\nEND:VEVENT\r\nEND:VCALENDAR";
        Http::fake(['app.opica.id/*' => Http::response([], 200), 'calendar.google.com/*' => Http::response($ics, 200)]);
        $this->assertSame(2, app(HolidayService::class)->sync([2034]));
        $this->assertSame('national', DB::table('holidays')->where('date', '2034-01-01')->value('type'));
        $this->assertSame('joint', DB::table('holidays')->where('date', '2034-12-24')->value('type'));
        $this->assertSame(0, DB::table('holidays')->where('date', '2033-01-01')->count());
    }

    public function test_main_source_format_with_description_and_holiday_type_is_imported(): void
    {
        Http::fake(['app.opica.id/*' => Http::response(['status' => 'success', 'count' => 2, 'data' => [
            ['holiday_date' => '2035-03-09', 'description' => 'Cuti Hari Raya Idul Fitri', 'holiday_type' => 'cuti_bersama'],
            ['holiday_date' => '2035-03-10', 'description' => 'Hari Raya Idul Fitri', 'holiday_type' => 'libur_nasional'],
        ]], 200)]);
        $this->assertSame(2, app(HolidayService::class)->sync([2035]));
        $this->assertSame('joint', DB::table('holidays')->where('date', '2035-03-09')->value('type'));
        $this->assertSame('Hari Raya Idul Fitri', DB::table('holidays')->where('date', '2035-03-10')->value('name'));
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'calendar.google.com')); // sumber cadangan tidak dipakai bila sumber utama terisi
    }

    public function test_only_manual_holidays_can_be_edited_or_deleted_by_managers(): void
    {
        $now = ['created_at' => now(), 'updated_at' => now()];
        $manual = DB::table('holidays')->insertGetId(['date' => '2036-05-01', 'name' => 'Manual', 'type' => 'national', 'source' => 'manual'] + $now);
        $auto = DB::table('holidays')->insertGetId(['date' => '2036-08-17', 'name' => 'Otomatis', 'type' => 'national', 'source' => 'auto'] + $now);
        $staff = ['auth_user' => ['id' => 'x', 'role' => 'STAFFADMIN', 'fullName' => 'S']];

        $this->withSession($this->admin)->post("/dashboard/kalender-libur/{$manual}/ubah", ['date' => '2036-05-02', 'name' => 'Diubah', 'type' => 'joint'])->assertSessionHasNoErrors();
        $row = DB::table('holidays')->where('id', $manual)->first();
        $this->assertSame(['2036-05-02', 'Diubah', 'joint', 'manual'], [substr((string) $row->date, 0, 10), $row->name, $row->type, $row->source]);

        $this->withSession($this->admin)->post("/dashboard/kalender-libur/{$manual}/ubah", ['date' => '2036-08-17', 'name' => 'Tabrakan', 'type' => 'national'])->assertSessionHasErrors('date'); // tanggal sudah dipakai
        $this->withSession($this->admin)->post("/dashboard/kalender-libur/{$auto}/ubah", ['date' => '2036-08-18', 'name' => 'X', 'type' => 'national'])->assertForbidden();
        $this->withSession($this->admin)->post("/dashboard/kalender-libur/{$auto}/hapus")->assertForbidden();
        $this->withSession($staff)->post("/dashboard/kalender-libur/{$manual}/ubah", ['date' => '2036-05-03', 'name' => 'X', 'type' => 'national'])->assertForbidden();
        $this->withSession($staff)->post("/dashboard/kalender-libur/{$manual}/hapus")->assertForbidden();

        $this->withSession($this->admin)->post("/dashboard/kalender-libur/{$manual}/hapus")->assertSessionHas('success');
        $this->assertSame(0, DB::table('holidays')->where('id', $manual)->count());
        $this->assertSame(1, DB::table('holidays')->where('id', $auto)->count());
    }

    public function test_managers_set_a_day_to_work_or_off_with_a_reason_and_sync_keeps_it(): void
    {
        $now = ['created_at' => now(), 'updated_at' => now()];
        DB::table('holidays')->insert(['date' => '2037-08-17', 'name' => 'Kemerdekaan', 'type' => 'joint', 'source' => 'auto'] + $now);
        $set = fn ($session, $date, $status, $reason = 'Ada pekerjaan') => $this->withSession($session)->post('/dashboard/kalender-libur/atur', ['date' => $date, 'status' => $status, 'reason' => $reason]);
        $staff = ['auth_user' => ['id' => 'x', 'role' => 'STAFFADMIN', 'fullName' => 'S']];

        $set($staff, '2037-08-17', 'work')->assertForbidden();
        $set($this->admin, '2037-08-17', 'work', '  ')->assertSessionHasErrors('reason');
        $set($this->admin, '2037-08-17', 'off')->assertSessionHasErrors('reason'); // sudah libur

        $set($this->admin, '2037-08-17', 'work')->assertSessionHasNoErrors();
        $row = DB::table('holidays')->where('date', '2037-08-17')->first();
        $this->assertSame(['work', 'manual', 'Kemerdekaan', 'Ada pekerjaan', 'joint'], [$row->type, $row->source, $row->name, $row->reason, $row->original_type]);
        $this->assertFalse(app(\App\Services\HolidayService::class)->isHoliday('2037-08-17')); // masuk, bukan libur
        $set($this->admin, '2037-08-17', 'work')->assertSessionHasErrors('reason'); // sudah Masuk

        // Sinkron tidak menimpa penetapan admin.
        \Illuminate\Support\Facades\Http::fake(['*' => \Illuminate\Support\Facades\Http::response(['data' => [['holiday_date' => '2037-08-17', 'description' => 'Dari API', 'holiday_type' => 'libur_nasional']]])]);
        app(\App\Services\HolidayService::class)->sync([2037]);
        $this->assertSame('work', DB::table('holidays')->where('date', '2037-08-17')->value('type'));

        // Kembali ke Libur memulihkan jenis semula; hari biasa jadi Libur kantor.
        $set($this->admin, '2037-08-17', 'off', 'Dikembalikan')->assertSessionHasNoErrors();
        $this->assertSame('joint', DB::table('holidays')->where('date', '2037-08-17')->value('type'));
        $set($this->admin, '2037-08-18', 'off', 'Rapat luar')->assertSessionHasNoErrors();
        $this->assertSame(['office', 'Libur kantor'], [DB::table('holidays')->where('date', '2037-08-18')->value('type'), DB::table('holidays')->where('date', '2037-08-18')->value('name')]);
        $this->assertTrue(app(\App\Services\HolidayService::class)->isHoliday('2037-08-18'));
    }
}
