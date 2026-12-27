<?php

namespace App\Services;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/** Kalender libur nasional dan cuti bersama; libur dianggap hari masuk untuk absensi dan payroll. */
class HolidayService
{
    private const SOURCE = 'https://api-harilibur.vercel.app/api';
    private const SYNC_KEY = 'holiday_last_sync';

    /** @return array<string, string> tanggal (Y-m-d) => nama libur */
    public function between(CarbonInterface $start, CarbonInterface $end): array
    {
        return DB::table('holidays')->whereBetween('date', [$start->toDateString(), $end->toDateString()])->orderBy('date')->pluck('name', 'date')->all();
    }

    public function isHoliday(CarbonInterface|string $day): bool
    {
        return DB::table('holidays')->where('date', Carbon::parse($day)->toDateString())->exists();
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

    /** Ambil libur tahun ini dan tahun depan dari data pemerintah. Input manual tidak ditimpa. @return int jumlah tanggal diproses, -1 bila sumber tidak terjangkau */
    public function sync(?array $years = null): int
    {
        $years ??= [now()->year, now()->year + 1];
        $count = 0;
        $reached = false;
        foreach ($years as $year) {
            try {
                $response = Http::timeout(15)->acceptJson()->get(self::SOURCE, ['year' => $year]);
            } catch (\Throwable) {
                continue;
            }
            $rows = $response->successful() ? $response->json() : null;
            if (! is_array($rows)) continue;
            $reached = true;
            foreach ($rows as $row) {
                $date = $row['holiday_date'] ?? $row['date'] ?? null;
                $name = trim((string) ($row['holiday_name'] ?? $row['name'] ?? ''));
                if (! $date || $name === '') continue;
                try { $day = Carbon::parse($date)->toDateString(); } catch (\Throwable) { continue; }
                if (DB::table('holidays')->where('date', $day)->where('source', 'manual')->exists()) continue;
                $joint = array_key_exists('is_national_holiday', $row) ? ! $row['is_national_holiday'] : stripos($name, 'cuti bersama') !== false;
                DB::table('holidays')->updateOrInsert(['date' => $day], ['name' => mb_substr($name, 0, 200), 'type' => $joint ? 'joint' : 'national', 'source' => 'auto', 'updated_at' => now(), 'created_at' => now()]);
                $count++;
            }
        }
        if (! $reached) return -1;
        DB::table('app_settings')->updateOrInsert(['settings_key' => self::SYNC_KEY], ['id' => 'setting-holiday-sync', 'settings_value' => now()->toDateTimeString(), 'created_at' => now(), 'updated_at' => now()]);

        return $count;
    }
}
