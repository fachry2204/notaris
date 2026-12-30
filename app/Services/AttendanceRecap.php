<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Rekap absensi per pegawai untuk rentang tanggal: hadir, terlambat, tidak masuk, izin, belum check out. */
class AttendanceRecap
{
    /**
     * @param  Collection<int, object>  $staff  baris staff + fullName (id, userId, fullName, join_date, leave_date, createdAt)
     * @return array<string, array>  staffId => ['present' => [...], 'late' => [...], 'absent' => [...], 'leave' => [...], 'notCheckedOut' => int, 'workSeconds' => int]
     */
    public function build(Collection $staff, Carbon $start, Carbon $end): array
    {
        $threshold = app(AttendanceSettingsService::class)->lateThresholdSeconds();
        $workdays = app(AttendanceAlertService::class)->workdays();
        $holidaySvc = app(HolidayService::class);
        $yesterday = today()->subDay()->endOfDay(); // hari berjalan belum dihitung tidak masuk
        $lastAbsent = $end->copy()->min($yesterday);
        $holidays = $holidaySvc->between($start->copy()->startOfDay(), $end);
        $forced = $holidaySvc->forcedWork($start->copy()->startOfDay(), $end);
        $rows = DB::table('attendance')->whereIn('staffId', $staff->pluck('id'))->whereBetween('date', [$start->copy()->startOfDay(), $end->copy()->endOfDay()])
            ->orderBy('date')->get()->groupBy('staffId');

        $out = [];
        foreach ($staff as $s) {
            $present = $late = $leave = [];
            $known = [];
            $notOut = 0;
            $seconds = 0;
            foreach ($rows[$s->id] ?? [] as $row) {
                $day = substr((string) $row->date, 0, 10);
                $isLeave = in_array(mb_strtolower(trim((string) $row->status)), ['izin', 'sakit'], true);
                if ($isLeave) { $leave[] = ['date' => $day, 'status' => $row->status, 'note' => null]; $known[$day] = true; }
                if (! $row->checkIn) continue;
                $known[$day] = true;
                $notes = json_decode((string) $row->notes, true) ?: [];
                $in = $notes['checkIn'] ?? [];
                $secIn = (int) substr((string) $row->checkIn, 11, 2) * 3600 + (int) substr((string) $row->checkIn, 14, 2) * 60 + (int) substr((string) $row->checkIn, 17, 2);
                $worked = $row->checkOut ? max(0, Carbon::parse($row->checkIn)->diffInSeconds(Carbon::parse($row->checkOut))) : 0;
                $item = [
                    'date' => $day, 'checkIn' => substr((string) $row->checkIn, 11, 5), 'checkOut' => $row->checkOut ? substr((string) $row->checkOut, 11, 5) : null,
                    'location' => trim(($in['workLocationType'] ?? '').(! empty($in['locationLabel']) ? ' · '.$in['locationLabel'] : ''), ' ·') ?: '-',
                    'workSeconds' => $worked, 'lateMinutes' => $secIn > $threshold ? intdiv($secIn - $threshold, 60) : 0,
                ];
                $present[] = $item;
                if ($item['lateMinutes'] > 0) $late[] = $item;
                if (! $row->checkOut) $notOut++;
                $seconds += $worked;
            }

            $absent = [];
            $from = $start->copy()->startOfDay();
            $joined = $s->join_date ?? ($s->createdAt ? substr((string) $s->createdAt, 0, 10) : null);
            if ($joined && Carbon::parse($joined)->startOfDay()->gt($from)) $from = Carbon::parse($joined)->startOfDay();
            $until = $s->leave_date ? $lastAbsent->copy()->min(Carbon::parse($s->leave_date)->endOfDay()) : $lastAbsent;
            for ($day = $from->copy(); $day->lte($until); $day->addDay()) {
                $key = $day->toDateString();
                if ((in_array($day->dayOfWeekIso, $workdays, true) || isset($forced[$key])) && ! isset($holidays[$key]) && ! isset($known[$key])) $absent[] = ['date' => $key];
            }
            $out[$s->id] = ['present' => $present, 'late' => $late, 'absent' => $absent, 'leave' => $leave, 'notCheckedOut' => $notOut, 'workSeconds' => $seconds];
        }

        return $out;
    }
}
