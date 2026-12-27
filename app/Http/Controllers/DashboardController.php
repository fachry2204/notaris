<?php

namespace App\Http\Controllers;

use App\Support\JobDateRange;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $range = JobDateRange::fromRequest($request);
        $tables = ['badan_hukum', 'non_badan_hukum', 'ppat'];
        $stats = ['total' => 0, 'pending' => 0, 'processing' => 0, 'completed' => 0];
        $categoryCounts = [];
        $overdueCount = 0;
        $feeIncompleteCount = 0;
        $canViewFee = in_array(strtoupper((string) $request->session()->get('auth_user.role', '')), ['ADMINISTRATOR', 'PIMPINAN'], true);
        $months = collect($range->months())->map(function ($date) {

            return ['key' => $date->format('Y-m'), 'label' => $date->translatedFormat('M'), 'incoming' => 0, 'completed' => 0];
        })->keyBy('key');

        foreach ($tables as $table) {
            $foreignKey = $table === 'badan_hukum'
                ? 'badanHukumId'
                : ($table === 'non_badan_hukum' ? 'nonBadanHukumId' : 'ppatId');
            $counts = $range->apply(DB::table($table))->selectRaw(
                "COUNT(*) total,
                SUM(status='PENDING') pending,
                SUM(status IN ('PROSES','REVISI','REVISI_PROSES','VERIFIKASI')) processing,
                SUM(status='SELESAI') completed"
            )->first();
            $categoryCounts[$table] = (int) ($counts->total ?? 0);
            foreach ($stats as $key => $value) {
                $stats[$key] += (int) ($counts->{$key} ?? 0);
            }
            $overdueCount += $range->apply(DB::table($table))
                ->whereNotNull('deadline')
                ->whereDate('deadline', '<', today())
                ->whereNotIn('status', ['SELESAI', 'CANCELLED'])
                ->count();
            if ($canViewFee) {
            $feeIncompleteCount += $range->apply(DB::table($table.' as jobs'), 'jobs.createdAt')
                ->where('jobs.status', '<>', 'CANCELLED')
                ->where(function ($query) use ($foreignKey) {
                    $query->whereNotExists(fn ($subquery) => $subquery
                        ->selectRaw('1')
                        ->from('job_employee_task as all_tasks')
                        ->whereColumn("all_tasks.{$foreignKey}", 'jobs.id'))
                        ->orWhereExists(fn ($subquery) => $subquery
                            ->selectRaw('1')
                            ->from('job_employee_task as empty_fee_tasks')
                            ->whereColumn("empty_fee_tasks.{$foreignKey}", 'jobs.id')
                            ->where('empty_fee_tasks.fee', '<=', 0));
                })
                ->count();
            }

            foreach ($range->apply(DB::table($table))->select('createdAt', 'updatedAt', 'status')->get() as $job) {
                $createdKey = substr((string) $job->createdAt, 0, 7);
                if ($months->has($createdKey)) {
                    $row = $months->get($createdKey);
                    $row['incoming']++;
                    $months->put($createdKey, $row);
                }
                $completedKey = substr((string) $job->updatedAt, 0, 7);
                if ($job->status === 'SELESAI' && $months->has($completedKey)) {
                    $row = $months->get($completedKey);
                    $row['completed']++;
                    $months->put($completedKey, $row);
                }
            }
        }

        $categories = [
            'badan_hukum' => 'Badan Hukum/Usaha',
            'non_badan_hukum' => 'Non Badan Hukum',
            'ppat' => 'PPAT',
        ];
        $deadlineParts = collect($categories)->map(fn ($category, $table) => $range->apply(DB::table($table.' as j'), 'j.createdAt')
            ->leftJoin('client as c', 'c.id', '=', 'j.clientId')
            ->select(['j.id', 'j.trackingCode', 'j.title', 'j.priority', 'j.deadline', 'j.status', 'c.name as clientName'])
            ->selectRaw('? as category, ? as jobType', [$category, $table])
            ->whereNotNull('j.deadline')->whereNotIn('j.status', ['SELESAI', 'CANCELLED'])
            ->whereBetween('j.deadline', [today(), now()->addDays(7)->endOfDay()]));
        $deadlines = $deadlineParts->shift();
        foreach ($deadlineParts as $part) {
            $deadlines->unionAll($part);
        }

        $overdueParts = collect($categories)->map(fn ($category, $table) => $range->apply(DB::table($table.' as j'), 'j.createdAt')
            ->leftJoin('client as c', 'c.id', '=', 'j.clientId')
            ->select(['j.id', 'j.trackingCode', 'j.title', 'j.priority', 'j.deadline', 'j.status', 'c.name as clientName'])
            ->selectRaw('? as category, ? as jobType', [$category, $table])
            ->whereNotNull('j.deadline')->whereNotIn('j.status', ['SELESAI', 'CANCELLED'])
            ->whereDate('j.deadline', '<', today()));
        $overdueJobs = $overdueParts->shift();
        foreach ($overdueParts as $part) {
            $overdueJobs->unionAll($part);
        }

        $recentParts = collect($categories)->map(fn ($category, $table) => $range->apply(DB::table($table.' as j'), 'j.createdAt')
            ->leftJoin('client as c', 'c.id', '=', 'j.clientId')
            ->select(['j.id', 'j.trackingCode', 'j.title', 'j.status', 'j.deadline', 'j.createdAt', 'c.name as clientName'])
            ->selectRaw('? as category, ? as jobType', [$category, $table]));
        $recentJobs = $recentParts->shift();
        foreach ($recentParts as $part) {
            $recentJobs->unionAll($part);
        }

        $user = $request->session()->get('auth_user', []);
        $canViewFinance = in_array($user['role'] ?? '', ['ADMINISTRATOR', 'PIMPINAN'], true);
        $staffLanding = in_array($user['role'] ?? '', ['STAFFADMIN', 'SUPPORT_OFFICER'], true)
            && $request->query('view') !== 'overview';
        $todayAttendance = null;
        $attendanceState = 'checkin';
        $staffPhoto = null;
        $attendanceEnabled = false;
        $staffWork = null;
        if ($staffLanding) {
            $staff = DB::table('staff')->where('userId', $user['id'] ?? '')->first(['id', 'photoPath', 'attendance_enabled']);
            $staffId = $staff?->id;
            $staffPhoto = $staff?->photoPath;
            $attendanceEnabled = (bool) ($staff?->attendance_enabled ?? false);
            if ($staffId) {
                $todayAttendance = DB::table('attendance')->where('staffId', $staffId)->whereDate('date', today())->first();
            }
            // Status berikutnya dihitung dari data hari ini: masuk → pulang → lembur → pulang lembur → selesai.
            $activeOvertime = DB::table('overtime_requests')->where('user_id', $user['id'] ?? '')->where('status', 'ACTIVE')->exists();
            $finishedOvertimeToday = DB::table('overtime_requests')->where('user_id', $user['id'] ?? '')->whereDate('date', today())->whereNotNull('end_at')->exists();
            $attendanceState = match (true) {
                ! $todayAttendance || ! $todayAttendance->checkIn => 'checkin',
                ! $todayAttendance->checkOut => 'checkout',
                $activeOvertime => 'overtime-finish',
                $finishedOvertimeToday => 'done',
                default => 'overtime-start',
            };
            $userId = (string) ($user['id'] ?? '');
            $myJobs = collect();
            foreach ($tables as $table) {
                $foreignKey = match ($table) { 'badan_hukum' => 'badanHukumId', 'non_badan_hukum' => 'nonBadanHukumId', default => 'ppatId' };
                $myJobs = $myJobs->concat(DB::table($table.' as j')
                    ->whereExists(fn ($query) => $query->selectRaw('1')->from('job_employee_task as t')->whereColumn("t.{$foreignKey}", 'j.id')->where('t.userId', $userId))
                    ->select('j.id', 'j.trackingCode', 'j.title', 'j.status', 'j.deadline')
                    ->get()->map(fn ($job) => (object) [...(array) $job, 'jobType' => $table]));
            }
            $active = $myJobs->filter(fn ($job) => ! in_array($job->status, ['SELESAI', 'CANCELLED'], true));
            $overdue = $active->filter(fn ($job) => $job->deadline && substr((string) $job->deadline, 0, 10) < today()->toDateString());
            $staffWork = [
                'assigned' => $myJobs->count(),
                'active' => $active->count(),
                'completed' => $myJobs->where('status', 'SELESAI')->count(),
                'overdue' => $overdue->count(),
                'upcoming' => $active->sortBy(fn ($job) => $job->deadline ?: '9999-12-31')->take(5)->values(),
            ];
        }

        $attendanceNotifications = null;
        if ($canViewFinance) {
            $employees = DB::table('user as u')
                ->leftJoin('staff as s', 's.userId', '=', 'u.id')
                ->where('u.isActive', true)
                ->where('s.attendance_enabled', true)
                ->whereNotIn('u.role', ['ADMINISTRATOR', 'PIMPINAN'])
                ->select('u.id', 'u.fullName', 'u.username', 's.id as staffId')
                ->orderBy('u.fullName')->get();
            $records = DB::table('attendance')
                ->whereIn('staffId', $employees->pluck('staffId')->filter()->values())
                ->whereDate('date', today())
                ->select('staffId', 'checkIn', 'notes')
                ->orderBy('checkIn')->get()->groupBy('staffId');
            $attendanceNotifications = ['missing' => [], 'wfh' => [], 'wfc' => [], 'dinas' => []];
            // Hari libur nasional, cuti bersama, dan akhir pekan: tidak ada yang dianggap belum absen.
            $offDay = ! in_array(today()->dayOfWeekIso, app(\App\Services\AttendanceAlertService::class)->workdays(), true) || app(\App\Services\HolidayService::class)->isHoliday(today());
            foreach ($employees as $employee) {
                $name = $employee->fullName ?: $employee->username;
                if (! $employee->staffId) {
                    continue;
                }
                $record = $records->get($employee->staffId, collect())->first(fn ($row) => ! empty($row->checkIn));
                if (! $record) {
                    if (! $offDay) $attendanceNotifications['missing'][] = $name;
                    continue;
                }
                $notes = json_decode($record->notes ?: '{}', true);
                $locationType = is_array($notes) ? data_get($notes, 'checkIn.workLocationType') : null;
                $key = match ($locationType) {
                    'WFH' => 'wfh',
                    'WFC' => 'wfc',
                    'Dinas Luar' => 'dinas',
                    default => null,
                };
                if ($key) {
                    $attendanceNotifications[$key][] = $name;
                }
            }
        }

        // Admin dan pimpinan tidak dihitung dalam ringkasan kehadiran dashboard.
        $attendanceStaffIds = DB::table('staff as s')
            ->join('user as u', 'u.id', '=', 's.userId')
            ->where('s.attendance_enabled', true)
            ->whereNotIn('u.role', ['ADMINISTRATOR', 'PIMPINAN'])
            ->pluck('s.id');
        $attendanceToday = [
            'present' => DB::table('attendance')->whereIn('staffId', $attendanceStaffIds)->whereDate('date', today())->whereNotNull('checkIn')->count(),
            'late' => DB::table('attendance')->whereIn('staffId', $attendanceStaffIds)->whereDate('date', today())->whereRaw('TIME_TO_SEC(TIME(checkIn)) > ?', [app(\App\Services\AttendanceSettingsService::class)->lateThresholdSeconds()])->count(),
            'notCheckedOut' => DB::table('attendance')->whereIn('staffId', $attendanceStaffIds)->whereDate('date', today())->whereNotNull('checkIn')->whereNull('checkOut')->count(),
            'totalStaff' => $attendanceStaffIds->count(),
        ];

        $invoiceSummary = null;
        $recentPayments = collect();
        if ($canViewFinance) {
            $openInvoices = DB::table('invoice as i')
                ->leftJoin('financerecord as payment', function ($join) {
                    $join->on('payment.invoiceId', '=', 'i.id')->where('payment.type', 'INCOME');
                })
                ->where('i.status', '<>', 'Lunas')
                ->select('i.id', 'i.dueDate')
                ->selectRaw('GREATEST(i.amount - COALESCE(SUM(payment.amount), 0), 0) as remainingAmount')
                ->groupBy('i.id', 'i.amount', 'i.dueDate')
                ->get();
            $invoiceSummary = [
                'outstandingCount' => $openInvoices->where('remainingAmount', '>', 0)->count(),
                'outstandingAmount' => (float) $openInvoices->sum('remainingAmount'),
                'overdueCount' => $openInvoices
                    ->filter(fn ($invoice) => $invoice->remainingAmount > 0 && $invoice->dueDate && $invoice->dueDate < today()->toDateString())
                    ->count(),
                'paidThisMonth' => (float) DB::table('financerecord')
                    ->where('type', 'INCOME')
                    ->whereBetween('date', [now()->startOfMonth(), now()->endOfMonth()])
                    ->sum('amount'),
            ];
            $recentPayments = DB::table('financerecord as payment')
                ->leftJoin('invoice as invoice', 'invoice.id', '=', 'payment.invoiceId')
                ->where('payment.type', 'INCOME')
                ->select('payment.id', 'payment.amount', 'payment.date', 'payment.description', 'invoice.id as invoiceId', 'invoice.invoiceNumber')
                ->orderByDesc('payment.date')
                ->limit(5)
                ->get();
        }

        return Inertia::render('Dashboard', [
            'filters' => $range->filters(),
            'stats' => $stats,
            'categoryCounts' => $categoryCounts,
            'dueSoonCount' => DB::query()->fromSub(clone $deadlines, 'due_soon')->count(),
            'deadlines' => $deadlines->orderBy('deadline')->limit(8)->get(),
            'overdueJobs' => $overdueJobs->orderBy('deadline')->limit(6)->get(),
            'recentJobs' => $recentJobs->orderByDesc('createdAt')->limit(6)->get(),
            'alerts' => [
                'overdueJobs' => $overdueCount,
                ...($canViewFee ? ['incompleteFees' => $feeIncompleteCount] : []),
            ],
            'clientCount' => DB::table('client')->count(),
            'staffCount' => DB::table('user')->where('isActive', true)->count(),
            'months' => $months->values(),
            'attendanceToday' => $attendanceToday,
            'attendanceNotifications' => $attendanceNotifications,
            'pendingOvertimeCount' => $canViewFinance ? DB::table('overtime_requests')->where('status', 'PENDING')->count() : 0,
            'canViewFinance' => $canViewFinance,
            'invoiceSummary' => $invoiceSummary,
            'recentPayments' => $recentPayments,
            'staffLanding' => $staffLanding,
            'staffWork' => $staffWork,
            'staffPhoto' => $staffPhoto,
            'attendanceEnabled' => $attendanceEnabled,
            'todayAttendance' => $todayAttendance,
            'attendanceState' => $attendanceState,
            'user' => $user,
        ]);
    }
}
