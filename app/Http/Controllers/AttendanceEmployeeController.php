<?php

namespace App\Http\Controllers;

use App\Services\AttendanceRecap;
use App\Support\JobDateRange;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

/** Tab "Absensi Perpegawai" (Admin/Pimpinan): ringkasan per pegawai dan halaman detail rekapnya. */
class AttendanceEmployeeController extends Controller
{
    private function range(Request $request): JobDateRange
    {
        $range = JobDateRange::fromRequest($request);

        return $range->start && $range->end ? $range : new JobDateRange(today()->startOfMonth(), today()->endOfDay()); // default bulan ini
    }

    private function staff()
    {
        return DB::table('staff as s')->join('user as u', 'u.id', '=', 's.userId')->where('s.attendance_enabled', true)
            ->select('s.id', 's.userId', 's.join_date', 's.leave_date', 's.createdAt', 'u.fullName', 'u.isActive');
    }

    public function index(Request $request)
    {
        $range = $this->range($request);
        $search = mb_substr(trim((string) $request->query('search')), 0, 200);
        $staff = $this->staff()->when($search !== '', fn ($q) => $q->where('u.fullName', 'like', '%'.$search.'%'))->orderBy('u.fullName')->get()
            ->filter(fn ($s) => (! $s->leave_date || $s->leave_date >= $range->start->toDateString()) && (! $s->join_date || $s->join_date <= $range->end->toDateString()))->values();
        $recap = app(AttendanceRecap::class)->build($staff, $range->start, $range->end);

        return Inertia::render('Attendance/Employees', [
            'employees' => $staff->map(function ($s) use ($recap) {
                $r = $recap[$s->id];
                $present = count($r['present']);
                $absent = count($r['absent']);
                $leave = count($r['leave']);

                return ['id' => $s->id, 'name' => $s->fullName, 'present' => $present, 'absent' => $absent, 'leave' => $leave, 'notCheckedOut' => $r['notCheckedOut'], 'total' => $present + $absent + $leave];
            }),
            'dateRange' => $range->filters(), 'search' => $search,
        ]);
    }

    public function show(Request $request, string $id)
    {
        $range = $this->range($request);
        $staff = $this->staff()->where('s.id', $id)->first();
        abort_unless($staff, 404);
        $r = app(AttendanceRecap::class)->build(collect([$staff]), $range->start, $range->end)[$staff->id];

        $overtime = DB::table('overtime_requests')->where('user_id', $staff->userId)->whereBetween('date', [$range->start->toDateString(), $range->end->toDateString()])->orderBy('date')->orderBy('start_at')->get()->map(function ($o) {
            $start = (json_decode((string) $o->attendance_notes, true) ?: [])['start'] ?? [];

            return ['date' => substr((string) $o->date, 0, 10), 'checkIn' => substr((string) $o->start_at, 11, 5), 'checkOut' => $o->end_at ? substr((string) $o->end_at, 11, 5) : null, 'minutes' => (int) $o->minutes, 'status' => $o->status,
                'location' => trim(($start['workLocationType'] ?? '').(! empty($start['locationLabel']) ? ' · '.$start['locationLabel'] : ''), ' ·') ?: '-'];
        })->values();

        return Inertia::render('Attendance/EmployeeDetail', [
            'employee' => ['id' => $staff->id, 'name' => $staff->fullName, 'joinDate' => $staff->join_date, 'leaveDate' => $staff->leave_date],
            'summary' => ['present' => count($r['present']), 'late' => count($r['late']), 'absent' => count($r['absent']), 'leave' => count($r['leave']), 'notCheckedOut' => $r['notCheckedOut'],
                'workSeconds' => $r['workSeconds'], 'lateMinutes' => array_sum(array_column($r['late'], 'lateMinutes')), 'total' => count($r['present']) + count($r['absent']) + count($r['leave'])],
            'overtime' => $overtime, 'overtimeMinutes' => $overtime->where('status', 'APPROVED')->sum('minutes'),
            'present' => $r['present'], 'late' => $r['late'], 'absent' => $r['absent'], 'leave' => $r['leave'],
            'dateRange' => $range->filters(),
        ]);
    }
}
