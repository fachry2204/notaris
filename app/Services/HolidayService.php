<?php

namespace App\Services;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/** Kalender libur nasional dan cuti bersama; libur dianggap hari masuk untuk absensi dan payroll. */
class HolidayService
{
    private const SOURCE = 'https://app.opica.id/api-libur/api';
    private const GOOGLE_ICS = 'https://calendar.google.com/calendar/ical/id.indonesian%23holiday%40group.v.calendar.google.com/public/basic.ics';
    private const SYNC_KEY = 'holiday_last_sync';

    /** @return array<string, string> tanggal (Y-m-d) => nama libur */
    public function between(CarbonInterface $start, CarbonInterface $end): array
    {
        return DB::table('holidays')->where('type', '!=', 'work')->whereBetween('date', [$start->toDateString(), $end->toDateString()])->orderBy('date')->pluck('name', 'date')->all();
    }

    /** Tanggal yang ditetapkan admin sebagai hari Masuk walau tanggal merah atau akhir pekan. @return array<string, true> */
    public function forcedWork(CarbonInterface $start, CarbonInterface $end): array
    {
        return DB::table('holidays')->where('type', 'work')->whereBetween('date', [$start->toDateString(), $end->toDateString()])->pluck('date')->mapWithKeys(fn ($d) => [substr((string) $d, 0, 10) => true])->all();
    }

    /** Hari kerja: tanggal yang ditetapkan Masuk selalu kerja; selain itu hari kerja biasa yang bukan libur. */
    public function isWorkingDay(CarbonInterface $day, array $workdays): bool
    {
        if (DB::table('holidays')->where('type', 'work')->where('date', $day->toDateString())->exists()) return true;

        return in_array($day->dayOfWeekIso, $workdays, true) && ! $this->isHoliday($day);
    }

    public function isHoliday(CarbonInterface|string $day): bool
    {
        return DB::table('holidays')->where('type', '!=', 'work')->where('date', Carbon::parse($day)->toDateString())->exists();
    }

    /** Isi kalender otomatis tanpa menunggu jadwal: dipanggil saat kalender dibuka. Tahun kosong atau data lebih dari 7 hari dicoba lagi, paling sering sekali per 30 menit. */
    public function ensureFresh(int $year): void
    {
        $empty = ! DB::table('holidays')->whereYear('date', $year)->where('source', 'auto')->exists();
        $last = $this->lastSync();
        $stale = ! $last || Carbon::parse($last)->lt(now()->subDays(7));
        if (! ($empty || $stale) || ! \Illuminate\Support\Facades\Cache::add('holiday-auto-sync-'.$year, 1, now()->addMinutes(30))) return;
        $this->sync(array_values(array_unique([$year, now()->year, now()->year + 1])));
    }

    public function lastSync(): ?string
    {
        return DB::table('app_settings')->where('settings_key', self::SYNC_KEY)->value('settings_value');
    }

    private function fromApi(int $year): ?array
    {
        try {
            $response = Http::timeout(15)->acceptJson()->get(self::SOURCE, ['year' => $year]);
        } catch (\Throwable) {
            return null;
        }
        $json = $response->successful() ? $response->json() : null;
        $rows = is_array($json) && isset($json['data']) ? $json['data'] : $json; // {status, count, data: [...]} atau daftar langsung

        return is_array($rows) ? $rows : null;
    }

    /** Cadangan: kalender resmi hari libur Indonesia (Google Calendar, format iCal). Cuti bersama dikenali dari namanya. @return list<array>|null */
    private function fromGoogleCalendar(int $year): ?array
    {
        try {
            $response = Http::timeout(20)->get(self::GOOGLE_ICS);
        } catch (\Throwable) {
            return null;
        }
        if (! $response->successful() || ! str_contains($response->body(), 'BEGIN:VCALENDAR')) return null;
        $text = preg_replace("/\r?\n[ \t]/", '', $response->body()); // sambung baris lipatan iCal
        $rows = [];
        foreach (preg_split('/BEGIN:VEVENT/', $text) as $event) {
            if (! preg_match('/DTSTART[^:\r\n]*:(\d{4})(\d{2})(\d{2})/', $event, $d) || (int) $d[1] !== $year || ! preg_match('/SUMMARY[^:\r\n]*:([^\r\n]+)/', $event, $n)) continue;
            $name = trim(str_replace(['\\,', '\\;', '\\n'], [',', ';', ' '], $n[1]));
            $rows[$d[1].'-'.$d[2].'-'.$d[3]] = ['holiday_date' => $d[1].'-'.$d[2].'-'.$d[3], 'holiday_name' => $name, 'is_national_holiday' => stripos($name, 'cuti bersama') === false];
        }

        return array_values($rows);
    }

    /** Ambil libur tahun ini dan tahun depan dari data pemerintah. Input manual tidak ditimpa. @return int jumlah tanggal diproses, -1 bila sumber tidak terjangkau */
    public function sync(?array $years = null): int
    {
        $years ??= [now()->year, now()->year + 1];
        $count = 0;
        $reached = false;
        foreach ($years as $year) {
            $rows = $this->fromApi($year);
            if (is_array($rows) && ! $rows) $rows = $this->fromGoogleCalendar($year) ?? $rows; // sumber utama belum memuat tahun ini
            if (! is_array($rows)) $rows = $this->fromGoogleCalendar($year);
            if (! is_array($rows)) continue;
            $reached = true;
            foreach ($rows as $row) {
                $date = $row['holiday_date'] ?? $row['date'] ?? null;
                $name = trim((string) ($row['description'] ?? $row['holiday_name'] ?? $row['name'] ?? ''));
                if (! $date || $name === '') continue;
                try { $day = Carbon::parse($date)->toDateString(); } catch (\Throwable) { continue; }
                if (DB::table('holidays')->where('date', $day)->where('source', 'manual')->exists()) continue;
                $joint = isset($row['holiday_type']) ? $row['holiday_type'] === 'cuti_bersama' : (array_key_exists('is_national_holiday', $row) ? ! $row['is_national_holiday'] : stripos($name, 'cuti') !== false);
                DB::table('holidays')->updateOrInsert(['date' => $day], ['name' => mb_substr($name, 0, 200), 'type' => $joint ? 'joint' : 'national', 'source' => 'auto', 'updated_at' => now(), 'created_at' => now()]);
                $count++;
            }
        }
        if (! $reached) return -1;
        DB::table('app_settings')->updateOrInsert(['settings_key' => self::SYNC_KEY], ['id' => 'setting-holiday-sync', 'settings_value' => now()->toDateTimeString(), 'created_at' => now(), 'updated_at' => now()]);

        return $count;
    }
}
