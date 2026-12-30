<?php

namespace App\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class PayrollController extends Controller
{
    private const SETTINGS = 'PAYROLL_SETTINGS';

    private function authorizePayroll(Request $request): void
    {
        abort_unless(in_array($request->session()->get('auth_user.role'), ['ADMINISTRATOR', 'PIMPINAN'], true), 403);
    }

    private function settingsData(): array
    {
        $value = DB::table('app_settings')->where('settings_key', self::SETTINGS)->value('settings_value');
        $data = json_decode($value ?: '{}', true);
        return array_replace(['rules' => [], 'overtime_rate' => 0, 'absence_deduction' => 0], is_array($data) ? $data : [], array_intersect_key(app(\App\Services\AttendanceSettingsService::class)->read(), array_flip(['start_time','end_time','grace_minutes'])));
    }

    public function index(Request $request)
    {
        $this->authorizePayroll($request);
        $data = $request->validate(['period' => 'nullable|date_format:Y-m', 'search' => 'nullable|string|max:100', 'status' => 'nullable|in:DRAFT,REVIEWED,APPROVED,PAID']);
        $period = $data['period'] ?? now()->format('Y-m');
        $run = DB::table('payroll_periods')->where('period', $period)->first();
        $query = DB::table('payroll_items')->where('payroll_period_id', $run?->id ?? 0);
        $totals = (clone $query)->selectRaw('COUNT(*) as employees, COALESCE(SUM(base_salary + allowance + fee_total + overtime_pay),0) as gross, COALESCE(SUM(late_deduction + absent_deduction + other_deduction),0) as deductions, COALESCE(SUM(net_salary),0) as net')->first();
        $items = $query->when($data['search'] ?? null, fn ($q, $v) => $q->where('employee_name', 'like', '%'.$v.'%'))
            ->orderBy('employee_name')->orderBy('id')->paginate(20)->withQueryString();
        return Inertia::render('Payroll/Index', [
            'period' => $period, 'run' => $run, 'items' => $items, 'totals' => $totals,
            'search' => $data['search'] ?? '',
            'availablePeriods' => DB::table('payroll_periods')->orderByDesc('period')->pluck('period'),
        ]);
    }

    /** Rincian satu tugas pegawai (untuk modal cek fee di halaman payroll). */
    public function task(Request $request, string $id)
    {
        $this->authorizePayroll($request);
        $task = DB::table('job_employee_task as t')->join('user as u', 'u.id', '=', 't.userId')->where('t.id', $id)
            ->first(['t.*', 'u.fullName as employeeName']);
        abort_unless($task, 404);
        $type = $task->badanHukumId ? 'badan_hukum' : ($task->nonBadanHukumId ? 'non_badan_hukum' : 'ppat');
        $jobId = $task->badanHukumId ?? $task->nonBadanHukumId ?? $task->ppatId;
        $job = DB::table($type)->where('id', $jobId)->first();
        $deed = DB::table('signed_deeds')->where('job_type', $type)->where('job_id', $jobId)->first();
        $pic = $job?->staffId ? DB::table('staff as s')->join('user as u', 'u.id', '=', 's.userId')->where('s.id', $job->staffId)->value('u.fullName') : null;

        return response()->json([
            'task' => $task->customTask ?: $task->taskType, 'employee' => $task->employeeName, 'fee' => (int) round($task->fee),
            'is_paid' => (bool) $task->isPaid, 'paid_at' => $task->paidAt, 'work_status' => $task->workStatus, 'target_date' => $task->targetDate, 'completed_at' => $task->completedAt,
            'job' => $job ? ['type' => $type, 'id' => $job->id, 'title' => $job->title, 'tracking_code' => $job->trackingCode, 'status' => $job->status, 'deadline' => $job->deadline,
                'client' => $job->clientId ? DB::table('client')->where('id', $job->clientId)->value('name') : null, 'pic' => $pic] : null,
            'signed_date' => $deed?->signed_date, 'deed_number' => $deed?->deed_number,
        ]);
    }

    public function settings(Request $request)
    {
        $this->authorizePayroll($request);
        return Inertia::render('Payroll/Settings', ['settings' => $this->settingsData()]);
    }

    public function saveSettings(Request $request)
    {
        $this->authorizePayroll($request);
        $data = $request->validate([
            'rules' => 'present|array|max:100', 'rules.*.from' => 'required|integer|min:1|max:1440',
            'rules.*.to' => 'nullable|integer|min:1|max:1440', 'rules.*.amount' => 'required|integer|min:0|max:1000000000',
            'overtime_rate' => 'sometimes|integer|min:0|max:10000000',
            'absence_deduction' => 'sometimes|integer|min:0|max:100000000',
        ]);
        $rules = collect($data['rules'])->sortBy('from')->values();
        $previousEnd = 0;
        foreach ($rules as $rule) {
            $end = $rule['to'] ?? null;
            if ($rule['from'] <= $previousEnd || ($end !== null && $end < $rule['from'])) {
                throw ValidationException::withMessages(['rules' => 'Rentang keterlambatan tidak boleh bertumpang tindih atau berakhir sebelum dimulai.']);
            }
            $previousEnd = $end ?? PHP_INT_MAX;
        }
        DB::transaction(function () use ($rules, $data) {
            $stored = json_decode(DB::table('app_settings')->where('settings_key', self::SETTINGS)->value('settings_value') ?: '{}', true) ?: [];
            DB::table('app_settings')->updateOrInsert(['settings_key' => self::SETTINGS], [
                'id' => (string) (DB::table('app_settings')->where('settings_key', self::SETTINGS)->value('id') ?: Str::uuid()),
                'settings_value' => json_encode([...$stored, 'rules' => $rules->all(), 'overtime_rate' => (int) ($data['overtime_rate'] ?? $stored['overtime_rate'] ?? 0), 'absence_deduction' => (int) ($data['absence_deduction'] ?? $stored['absence_deduction'] ?? 0)]),
                'updated_at' => now(),
            ]);
        });
        return back()->with('success', 'Pengaturan payroll disimpan. Perubahan berlaku untuk payroll yang dibuat berikutnya.');
    }

    public function create(Request $request)
    {
        $this->authorizePayroll($request);
        $data = $request->validate(['period' => 'required|date_format:Y-m|unique:payroll_periods,period', 'payment_date' => 'nullable|date']);
        $items = $this->buildItems($data['period']);
        DB::transaction(function () use ($request, $data, $items) {
            $id = DB::table('payroll_periods')->insertGetId(['period' => $data['period'], 'payment_date' => $data['payment_date'] ?? null,
                'status' => 'DRAFT', 'created_by' => $request->session()->get('auth_user.id'), 'created_at' => now(), 'updated_at' => now()]);
            foreach ($items as $item) {
                $itemId = DB::table('payroll_items')->insertGetId(['payroll_period_id' => $id, ...$item]);
                $taskIds = array_column(json_decode($item['fee_details'], true), 'task_id');
                if ($taskIds) DB::table('job_employee_task')->whereIn('id', $taskIds)->update(['payroll_item_id' => $itemId]);
            }
        });
        return redirect()->route('payroll.index', ['period' => $data['period']])->with('success', 'Draf payroll berhasil dibuat.');
    }

    /** Hitung seluruh baris gaji pegawai untuk satu periode (YYYY-MM). Dipakai saat membuat dan memperbarui draf. */
    private function buildItems(string $period): array
    {
        $start = Carbon::createFromFormat('!Y-m', $period)->startOfMonth();
        $end = $start->copy()->endOfMonth();
        $employees = DB::table('user as u')->join('staff as s', 's.userId', '=', 'u.id')
            ->leftJoin('payroll_profiles as p', 'p.user_id', '=', 'u.id')->where('u.isActive', true)->where('s.payroll_enabled', true)
            ->select('u.id', 'u.fullName', 's.id as staff_id', 's.attendance_enabled', 'p.base_salary', 'p.allowance', 'p.other_allowances', 'p.bpjs_health', 'p.bpjs_employment', 'p.is_intern', 'p.meal_allowance', 'p.overtime_rate', 'p.absence_deduction', DB::raw('COALESCE(s.join_date, DATE(s.createdAt)) as joined_at'), 's.leave_date')->get();
        if ($employees->isEmpty()) throw ValidationException::withMessages(['period' => 'Tidak ada pegawai aktif yang memiliki data pegawai.']);
        if ($employees->contains(fn ($employee) => $employee->base_salary === null)) {
            throw ValidationException::withMessages(['period' => 'Lengkapi gaji pokok seluruh pegawai aktif di Data Gaji Karyawan terlebih dahulu.']);
        }
        $settings = $this->settingsData();
        $attendance = DB::table('attendance')->whereIn('staffId', $employees->pluck('staff_id'))
            ->whereDate('date', '>=', $start->toDateString())->whereDate('date', '<=', $end->toDateString())->whereNotNull('checkIn')
            ->orderBy('checkIn')->get(['staffId', 'date', 'checkIn', 'checkOut'])->groupBy('staffId');
        // Hari libur nasional dan cuti bersama dianggap masuk; tidak masuk = hari kerja tanpa catatan absensi (hari ini belum dihitung).
        $holidays = app(\App\Services\HolidayService::class)->between($start, $end);
        $forced = app(\App\Services\HolidayService::class)->forcedWork($start, $end);
        $workdays = app(\App\Services\AttendanceAlertService::class)->workdays();
        $lastCounted = $end->copy()->min(today()->subDay());
        $presentDays = DB::table('attendance')->whereIn('staffId', $employees->pluck('staff_id'))
            ->whereDate('date', '>=', $start->toDateString())->whereDate('date', '<=', $end->toDateString())->get(['staffId', 'date'])
            ->groupBy('staffId')->map(fn ($rows) => $rows->map(fn ($r) => substr((string) $r->date, 0, 10))->flip());
        $items = [];
        $acceptedOvertime = DB::table('overtime_requests')->whereIn('user_id', $employees->pluck('id'))
            ->where('status', 'APPROVED')->whereNotNull('end_at')
            ->whereDate('date', '>=', $start->toDateString())->whereDate('date', '<=', $end->toDateString())
            ->orderBy('date')->get(['id', 'user_id', 'date', 'start_at', 'end_at', 'minutes', 'reason'])->groupBy('user_id');
        // Fee tugas masuk payroll bulan akta ditandatangani (atau bulan berikutnya bila terlewat); sekali saja per tugas.
        $feeTasks = DB::table('job_employee_task as t')
            ->leftJoin('badan_hukum as bh', 'bh.id', '=', 't.badanHukumId')->leftJoin('non_badan_hukum as nbh', 'nbh.id', '=', 't.nonBadanHukumId')->leftJoin('ppat as pp', 'pp.id', '=', 't.ppatId')
            ->whereIn('t.userId', $employees->pluck('id'))->where('t.fee', '>', 0)->where('t.isPaid', false)->whereNull('t.payroll_item_id')
            ->where(function ($q) use ($end) {
                foreach (['badanHukumId' => 'badan_hukum', 'nonBadanHukumId' => 'non_badan_hukum', 'ppatId' => 'ppat'] as $column => $type) {
                    $q->orWhereExists(fn ($s) => $s->selectRaw('1')->from('signed_deeds as d')->whereColumn('d.job_id', "t.{$column}")->where('d.job_type', $type)->whereDate('d.signed_date', '<=', $end->toDateString()));
                }
            })
            ->get(['t.id', 't.userId', 't.taskType', 't.customTask', 't.fee', DB::raw('COALESCE(bh.title, nbh.title, pp.title) as jobTitle'), DB::raw('COALESCE(bh.trackingCode, nbh.trackingCode, pp.trackingCode) as trackingCode')])
            ->groupBy('userId');
        foreach ($employees as $employee) {
            $employeeFees = $feeTasks->get($employee->id) ?? collect();
            $feeTotal = (int) round($employeeFees->sum('fee'));
            // Magang: uang makan = hari hadir lengkap (masuk dan pulang) x nominal per hari; jam masuk bebas, tanpa potongan telat atau BPJS; lembur diterima tetap dicatat seperti pegawai lain.
            $intern = (bool) $employee->is_intern;
            $mealDays = $intern && $employee->attendance_enabled ? ($attendance->get($employee->staff_id) ?? collect())->filter(fn ($r) => $r->checkOut !== null)->unique(fn ($r) => substr((string) $r->date, 0, 10))->count() : 0;
            $mealTotal = $mealDays * (int) $employee->meal_allowance;
            $employeeOvertime = $employee->attendance_enabled ? ($acceptedOvertime->get($employee->id) ?? collect()) : collect();
            $details = [];
            foreach (($employee->attendance_enabled && ! $intern ? ($attendance->get($employee->staff_id) ?? collect()) : collect())->unique(fn ($row) => substr((string) $row->date, 0, 10)) as $record) {
                $actual = Carbon::parse($record->checkIn);
                $scheduled = $actual->copy()->startOfDay()->setTimeFromTimeString($settings['start_time']);
                $minutes = max(0, (int) floor($scheduled->diffInMinutes($actual, false)));
                if ($minutes <= (int) $settings['grace_minutes']) continue;
                foreach ($settings['rules'] as $rule) {
                    if ($minutes >= (int) $rule['from'] && (($rule['to'] ?? null) === null || $minutes <= (int) $rule['to'])) {
                        $details[] = ['date' => substr((string) $record->date, 0, 10), 'check_in' => $actual->format('H:i'), 'minutes' => $minutes, 'amount' => (int) $rule['amount']];
                        break;
                    }
                }
            }
            $deduction = array_sum(array_column($details, 'amount'));
            $absentDetails = [];
            $absentRate = (int) ($employee->absence_deduction ?? $settings['absence_deduction']);
            if ($employee->attendance_enabled && ! $intern && $absentRate > 0) {
                $from = $employee->joined_at ? Carbon::parse($employee->joined_at)->startOfDay()->max($start) : $start->copy();
                $had = $presentDays->get($employee->staff_id) ?? collect();
                $until = $employee->leave_date ? $lastCounted->copy()->min(Carbon::parse($employee->leave_date)->endOfDay()) : $lastCounted; // setelah tanggal keluar tidak dihitung tidak masuk
                for ($day = $from->copy(); $day->lte($until); $day->addDay()) {
                    $key = $day->toDateString();
                    if ((in_array($day->dayOfWeekIso, $workdays, true) || isset($forced[$key])) && ! isset($holidays[$key]) && ! $had->has($key)) $absentDetails[] = ['date' => $key, 'amount' => $absentRate];
                }
            }
            $absentDeduction = array_sum(array_column($absentDetails, 'amount'));
            $otherAllowances = json_decode($employee->other_allowances ?: '[]', true) ?: [];
            $totalAllowance = $intern ? $mealTotal : (int) $employee->allowance + array_sum(array_column($otherAllowances, 'amount'));
            $bpjs = $intern ? 0 : (int) $employee->bpjs_health + (int) $employee->bpjs_employment;
            // Uang lembur = menit lembur yang disetujui / 60 x tarif per jam (tarif pegawai, atau default Pengaturan Payroll).
            $overtimeRate = (int) ($employee->overtime_rate ?? $settings['overtime_rate']);
            $overtimePay = (int) floor((int) $employeeOvertime->sum('minutes') * $overtimeRate / 60);
            $gross = (int) $employee->base_salary + $totalAllowance + $feeTotal + $overtimePay;
            if ($deduction + $absentDeduction + $bpjs > $gross) throw ValidationException::withMessages(['period' => 'Total potongan melebihi gaji kotor '.$employee->fullName.'. Periksa pengaturan payroll.']);
            $items[] = ['user_id' => $employee->id, 'employee_name' => $employee->fullName, 'base_salary' => $employee->base_salary,
                'allowance' => $totalAllowance, 'late_deduction' => $deduction, 'absent_deduction' => $absentDeduction, 'absent_details' => json_encode($absentDetails), 'other_deduction' => $bpjs,
                'salary_details' => json_encode(['intern' => $intern ? ['days' => $mealDays, 'per_day' => (int) $employee->meal_allowance] : null, 'fixed_allowance' => (int) $employee->allowance, 'other_allowances' => $otherAllowances, 'bpjs_health' => (int) $employee->bpjs_health, 'bpjs_employment' => (int) $employee->bpjs_employment, 'overtime_rate' => $overtimeRate, 'accepted_overtime_minutes'=>(int)$employeeOvertime->sum('minutes'), 'accepted_overtime_details'=>$employeeOvertime->values()->all()]),
                'fee_total' => $feeTotal, 'overtime_pay' => $overtimePay, 'fee_details' => json_encode($employeeFees->map(fn ($f) => ['task_id' => $f->id, 'task' => $f->customTask ?: $f->taskType, 'job' => $f->jobTitle, 'tracking_code' => $f->trackingCode, 'fee' => (int) round($f->fee)])->values()),
                'net_salary' => $gross - $deduction - $absentDeduction - $bpjs, 'late_details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()];
        }
        return $items;
    }

    /** Hitung ulang draf dengan data terbaru (revisi gaji, absensi, lembur, fee) tanpa menghapus draf. */
    public function refreshDraft(Request $request, int $id)
    {
        $this->authorizePayroll($request);
        $draft = DB::table('payroll_periods')->where('id', $id)->first();
        abort_unless($draft, 404);
        if ($draft->status !== 'DRAFT') throw ValidationException::withMessages(['status' => 'Hanya payroll berstatus draf yang dapat diperbarui.']);
        $items = $this->buildItems($draft->period);
        DB::transaction(function () use ($id, $items) {
            $locked = DB::table('payroll_periods')->where('id', $id)->lockForUpdate()->first();
            if (! $locked || $locked->status !== 'DRAFT') throw ValidationException::withMessages(['status' => 'Hanya payroll berstatus draf yang dapat diperbarui.']);
            $oldIds = DB::table('payroll_items')->where('payroll_period_id', $id)->pluck('id');
            DB::table('job_employee_task')->whereIn('payroll_item_id', $oldIds)->update(['payroll_item_id' => null]);
            DB::table('payroll_items')->whereIn('id', $oldIds)->delete();
            foreach ($items as $item) {
                $itemId = DB::table('payroll_items')->insertGetId(['payroll_period_id' => $id, ...$item]);
                $taskIds = array_column(json_decode($item['fee_details'], true), 'task_id');
                if ($taskIds) DB::table('job_employee_task')->whereIn('id', $taskIds)->update(['payroll_item_id' => $itemId]);
            }
            DB::table('payroll_periods')->where('id', $id)->update(['updated_at' => now()]);
        });
        return redirect()->route('payroll.index', ['period' => $draft->period])->with('success', 'Draf payroll diperbarui dengan data terbaru.');
    }

    public function deleteDraft(Request $request, int $id)
    {
        $this->authorizePayroll($request);
        DB::transaction(function () use ($id) {
            $draft = DB::table('payroll_periods')->where('id', $id)->lockForUpdate()->first();
            if (!$draft || $draft->status !== 'DRAFT') throw ValidationException::withMessages(['status' => 'Hanya payroll berstatus draf yang dapat dihapus.']);
            DB::table('job_employee_task')->whereIn('payroll_item_id', DB::table('payroll_items')->where('payroll_period_id', $id)->pluck('id'))->update(['payroll_item_id' => null]);
            app(\App\Services\TrashService::class)->move('payroll_periods', $id);
        });
        return redirect()->route('payroll.index')->with('success', 'Draf payroll dipindahkan ke Trash selama 30 hari.');
    }

    public function transition(Request $request, int $id)
    {
        $this->authorizePayroll($request);
        $data = $request->validate(['status' => 'required|in:REVIEWED,APPROVED,PAID']);
        $previous = ['REVIEWED' => 'DRAFT', 'APPROVED' => 'REVIEWED', 'PAID' => 'APPROVED'][$data['status']];
        DB::transaction(function () use ($id, $data, $previous) {
            $changed = DB::table('payroll_periods')->where('id', $id)->where('status', $previous)->update(['status' => $data['status'], 'updated_at' => now()]);
            if (! $changed) throw ValidationException::withMessages(['status' => 'Status payroll berubah atau tahapan tidak sesuai. Muat ulang halaman.']);
            if ($data['status'] === 'PAID') $this->recordPaid($id);
        });
        return back()->with('success', 'Status payroll diperbarui. Status dibayar mencatat pembayaran yang telah dilakukan dan menulis pengeluaran Gaji & Fee ke Keuangan.');
    }

    /** Payroll dibayar: fee tugas ditandai terbayar dan satu pengeluaran per pegawai (Gaji & Fee) dicatat di Keuangan. */
    private function recordPaid(int $periodId): void
    {
        $run = DB::table('payroll_periods')->where('id', $periodId)->first();
        foreach (DB::table('payroll_items')->where('payroll_period_id', $periodId)->get() as $item) {
            $taskIds = array_column(json_decode($item->fee_details ?: '[]', true), 'task_id');
            if ($taskIds) {
                $conflict = DB::table('job_employee_task')->whereIn('id', $taskIds)->where(fn ($q) => $q->where('isPaid', true)->orWhere(fn ($q) => $q->whereNotNull('payroll_item_id')->where('payroll_item_id', '!=', $item->id)))->exists();
                if ($conflict) throw ValidationException::withMessages(['status' => 'Fee '.$item->employee_name.' sudah dibayar atau masuk payroll lain. Hapus draf dan buat ulang.']);
                DB::table('job_employee_task')->whereIn('id', $taskIds)->update(['isPaid' => true, 'paidAt' => now(), 'payroll_item_id' => $item->id, 'updatedAt' => now()]);
            }
            if ((int) $item->net_salary > 0) {
                DB::table('expense')->insert(['id' => 'EXP-'.Str::lower(Str::random(12)), 'category' => 'Gaji & Fee', 'amount' => $item->net_salary,
                    'description' => 'Gaji & Fee '.$item->employee_name.' periode '.$run->period, 'expenseDate' => $run->payment_date ?: now()->toDateString(), 'payrollItemId' => $item->id, 'createdAt' => now()]);
            }
        }
    }
}
