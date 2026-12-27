<?php

namespace App\Services;

use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Notifikasi absensi untuk admin dan pimpinan: keterlambatan saat absen masuk, dan daftar
 * pegawai yang belum absen pada jam cutoff harian (satu kali per hari).
 */
class AttendanceAlertService
{
    public const ABSENT_CUTOFF = '12:00';
    private const MARKER_KEY = 'ATTENDANCE_ABSENT_REPORT';

    public function __construct(private readonly AppNotifier $notifier) {}

    public static function thresholdLabel(int $seconds): string
    {
        return gmdate('H:i', $seconds);
    }

    /** @return array{notified: bool, absent: int} */
    public function reportAbsentees(CarbonInterface $now): array
    {
        if (! in_array($now->dayOfWeekIso, $this->workdays(), true)) return ['notified' => false, 'absent' => 0];
        if (app(HolidayService::class)->isHoliday($now)) return ['notified' => false, 'absent' => 0];
        if ($now->format('H:i') < $this->cutoff()) return ['notified' => false, 'absent' => 0];

        $day = $now->format('Y-m-d');
        if ($this->lastReportedDay() === $day) return ['notified' => false, 'absent' => 0];

        $absent = $this->absentEmployees($day);
        $this->markReported($day);
        if ($absent->isEmpty()) return ['notified' => false, 'absent' => 0];

        $names = $absent->take(15)->implode(', ');
        $more = $absent->count() > 15 ? ' dan '.($absent->count() - 15).' lainnya' : '';
        $this->notifier->notify(
            'attendance-absent',
            'Pegawai belum absen ('.$absent->count().')',
            $names.$more.' belum tercatat absen masuk hari ini.',
            route('attendance.index'),
        );

        return ['notified' => true, 'absent' => $absent->count()];
    }

    /** @return Collection<int, string> */
    private function absentEmployees(string $day): Collection
    {
        $checkedIn = DB::table('attendance')->whereDate('date', $day)->whereNotNull('checkIn')->pluck('staffId')->all();

        return DB::table('staff as s')
            ->join('user as u', 'u.id', '=', 's.userId')
            ->where('s.attendance_enabled', true)
            ->where('u.isActive', true)
            ->whereNotIn('u.role', ['ADMINISTRATOR', 'PIMPINAN'])
            ->whereNotIn('s.id', $checkedIn)
            ->orderBy('u.fullName')
            ->pluck('u.fullName');
    }

    /** Batas waktu laporan, diatur admin di Pengaturan Absensi. */
    public function cutoff(): string
    {
        return (string) (app(AttendanceSettingsService::class)->read()['absent_report_time'] ?? self::ABSENT_CUTOFF);
    }

    /** @return array<int, int> Hari kerja ISO (1 = Senin ... 7 = Minggu), diatur di Pengaturan Absensi. */
    public function workdays(): array
    {
        $days = app(AttendanceSettingsService::class)->read()['workdays'] ?? [1,2,3,4,5];
        return array_map('intval', is_array($days) ? $days : [1,2,3,4,5]);
    }

    private function lastReportedDay(): ?string
    {
        $row = DB::table('app_settings')->where('settings_key', self::MARKER_KEY)->value('settings_value');
        $stored = $row ? json_decode((string) $row, true) : null;

        return is_array($stored) ? ($stored['day'] ?? null) : null;
    }

    private function markReported(string $day): void
    {
        DB::table('app_settings')->updateOrInsert(
            ['settings_key' => self::MARKER_KEY],
            ['id' => 'setting-'.Str::lower(Str::random(16)), 'settings_value' => json_encode(['day' => $day]), 'created_at' => now(), 'updated_at' => now()],
        );
    }
}
