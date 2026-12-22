<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;

class TaskController extends Controller
{
    private const JOB_TABLES = [
        'badanHukumId' => 'badan_hukum',
        'nonBadanHukumId' => 'non_badan_hukum',
        'ppatId' => 'ppat',
    ];

    public function index(Request $request)
    {
        $search = trim((string) $request->query('search'));
        $userId = trim((string) $request->query('userId'));
        $taskType = trim((string) $request->query('taskType'));
        $paymentStatus = trim((string) $request->query('paymentStatus'));
        $startDate = trim((string) $request->query('startDate'));
        $endDate = trim((string) $request->query('endDate'));
        $currentUserId = (string) $request->session()->get('auth_user.id', '');
        $canManageFee = $this->canManageFee($request);

        // Pegawai hanya boleh menerima data tugas dan fee miliknya sendiri.
        // Filter userId dari query string sengaja diabaikan untuk non-pengelola.
        if (! $canManageFee) {
            abort_if($currentUserId === '', 403, 'Sesi pengguna tidak valid.');
            $userId = $currentUserId;
        }

        $query = DB::table('job_employee_task as task')
            ->leftJoin('user as employee', 'employee.id', '=', 'task.userId')
            ->leftJoin('staff as s', 's.userId', '=', 'employee.id')
            ->leftJoin('badan_hukum as bh', 'bh.id', '=', 'task.badanHukumId')
            ->leftJoin('non_badan_hukum as nbh', 'nbh.id', '=', 'task.nonBadanHukumId')
            ->leftJoin('ppat as ppat', 'ppat.id', '=', 'task.ppatId')
            ->leftJoin('client as c', 'c.id', '=', DB::raw('COALESCE(bh.clientId, nbh.clientId, ppat.clientId)'))
            ->select(
                'task.id',
                'task.userId',
                'task.taskType',
                'task.workStatus',
                'task.targetDate',
                'task.completedAt',
                'task.customTask',
                'task.fee',
                'task.isPaid',
                'task.paidAt',
                'task.payroll_item_id',
                's.payroll_enabled as viaPayroll',
                'task.createdAt',
                'task.badanHukumId',
                'task.nonBadanHukumId',
                'task.ppatId',
                'employee.fullName as employeeName',
                'employee.username as employeeUsername',
                's.photoPath as employeePhoto',
                'employee.role as employeeRole',
                'c.name as clientName',
                DB::raw('COALESCE(bh.id, nbh.id, ppat.id) as jobId'),
                DB::raw("CASE WHEN bh.id IS NOT NULL THEN 'badan_hukum' WHEN nbh.id IS NOT NULL THEN 'non_badan_hukum' WHEN ppat.id IS NOT NULL THEN 'ppat' END as jobType"),
                DB::raw("CASE WHEN bh.id IS NOT NULL THEN 'Badan Hukum/Usaha' WHEN nbh.id IS NOT NULL THEN 'Non Badan Hukum' WHEN ppat.id IS NOT NULL THEN 'PPAT' END as jobCategory"),
                DB::raw('COALESCE(bh.title, nbh.title, ppat.title) as jobTitle'),
                DB::raw('COALESCE(bh.trackingCode, nbh.trackingCode, ppat.trackingCode) as trackingCode'),
                DB::raw('COALESCE(bh.status, nbh.status, ppat.status) as jobStatus')
                , DB::raw("(SELECT signed_date FROM signed_deeds WHERE job_id = COALESCE(bh.id, nbh.id, ppat.id) AND job_type = CASE WHEN bh.id IS NOT NULL THEN 'badan_hukum' WHEN nbh.id IS NOT NULL THEN 'non_badan_hukum' ELSE 'ppat' END LIMIT 1) as deedSignedDate")
            )
            ->when($userId, fn ($q) => $q->where('task.userId', $userId))
            ->when($taskType, fn ($q) => $q->where('task.taskType', $taskType))
            ->when($startDate, fn ($q) => $q->whereDate('task.createdAt', '>=', $startDate))
            ->when($endDate, fn ($q) => $q->whereDate('task.createdAt', '<=', $endDate))
            ->when($search, fn ($q) => $q->where(fn ($sub) => $sub->where('bh.title', 'like', "%{$search}%")
                ->orWhere('nbh.title', 'like', "%{$search}%")
                ->orWhere('ppat.title', 'like', "%{$search}%")
                ->orWhere('bh.trackingCode', 'like', "%{$search}%")
                ->orWhere('nbh.trackingCode', 'like', "%{$search}%")
                ->orWhere('ppat.trackingCode', 'like', "%{$search}%")
                ->orWhere('c.name', 'like', "%{$search}%")
                ->orWhere('task.customTask', 'like', "%{$search}%")
                ->orWhere('employee.fullName', 'like', "%{$search}%")
            ));

        $clonedQuery = clone $query;
        $totalTasks = (clone $query)->count();
        $totalFee = (float) (clone $clonedQuery)->sum('task.fee');
        $paidFee = (float) (clone $clonedQuery)->where('task.isPaid', true)->sum('task.fee');
        $unpaidFee = (float) (clone $clonedQuery)->where('task.isPaid', false)->sum('task.fee');

        $query->when($paymentStatus === 'paid', fn ($q) => $q->where('task.isPaid', true))
            ->when($paymentStatus === 'unpaid', fn ($q) => $q->where('task.isPaid', false));

        $staffList = $canManageFee
            ? DB::table('user')
                ->select('id', 'fullName', 'role')
                ->where('isActive', true)
                ->orderBy('fullName')
                ->get()
            : DB::table('user')
                ->select('id', 'fullName', 'role')
                ->where('id', $currentUserId)
                ->get();

        $tasks = $query->orderByDesc('task.createdAt')->orderByDesc('task.id')
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('Tasks/Index', [
            'tasks' => $tasks,
            'staff' => $staffList,
            'filters' => [
                'search' => $search,
                'userId' => $userId,
                'taskType' => $taskType,
                'paymentStatus' => $paymentStatus,
                'startDate' => $startDate,
                'endDate' => $endDate,
            ],
            'stats' => [
                'totalTasks' => $totalTasks,
                'totalFee' => $totalFee,
                'paidFee' => $paidFee,
                'unpaidFee' => $unpaidFee,
            ],
        ]);
    }

    public function updateWorkStatus(Request $request, string $id)
    {
        $data = $request->validate([
            'status' => 'required|in:PENDING,PROSES,SELESAI,CANCELLED',
            'targetDate' => 'nullable|date_format:Y-m-d',
            'reason' => 'required|string|max:1000',
        ]);
        abort_if(trim($data['reason']) === '', 422, 'Alasan perubahan wajib diisi.');
        $actorId = (string) $request->session()->get('auth_user.id', '');
        $role = $request->session()->get('auth_user.role');
        $source = $request->session()->get('auth_user.source');
        DB::transaction(function () use ($id, $data, $actorId, $role, $source) {
            $task = DB::table('job_employee_task')->where('id', $id)->lockForUpdate()->first();
            abort_unless($task, 404);
            abort_unless(in_array($role, ['ADMINISTRATOR', 'PIMPINAN'], true) || ($source === 'user' && $actorId !== '' && $task->userId === $actorId), 403);
            $target = $data['targetDate'] ?? null;
            if ($task->workStatus === $data['status'] && $task->targetDate === $target) return;
            DB::table('task_status_history')->insert([
                'taskId' => $task->id, 'userId' => $task->userId,
                'taskLabel' => $task->customTask ?: $task->taskType,
                'oldStatus' => $task->workStatus, 'newStatus' => $data['status'],
                'targetDate' => $target, 'actorId' => $actorId ?: null,
                'reason' => trim($data['reason']), 'createdAt' => now(),
            ]);
            DB::table('job_employee_task')->where('id', $id)->update([
                'workStatus' => $data['status'], 'targetDate' => $target,
                'completedAt' => $data['status'] === 'SELESAI' ? ($task->workStatus === 'SELESAI' ? $task->completedAt : now()) : null,
                'updatedAt' => now(),
            ]);
        });
        return back()->with('success', 'Status tugas berhasil diperbarui.');
    }

    public function paymentPreview(Request $request, string $id)
    {
        $this->authorizePaymentManagement($request);
        $task = $this->paymentTask($id);
        abort_unless((bool) $task, 404);

        [$jobForeignKey, $jobTable, $jobId] = $this->taskJobReference($task);
        $invoices = collect();

        if ($jobForeignKey && $jobTable && $jobId) {
            $sourceInvoiceId = DB::table($jobTable)->where('id', $jobId)->value('sourceInvoiceId');
            $invoiceQuery = DB::table('invoice')->where($jobForeignKey, $jobId);
            if ($sourceInvoiceId) {
                $invoiceQuery->orWhere('id', $sourceInvoiceId);
            }
            $invoices = $invoiceQuery
                ->select('id', 'invoiceNumber', 'amount', 'status', 'date')
                ->orderByDesc('date')
                ->get();
        }

        $paidByInvoice = $invoices->isEmpty()
            ? collect()
            : DB::table('financerecord')
                ->whereIn('invoiceId', $invoices->pluck('id'))
                ->where('type', 'INCOME')
                ->select('invoiceId', DB::raw('SUM(amount) as paidAmount'))
                ->groupBy('invoiceId')
                ->pluck('paidAmount', 'invoiceId');

        $invoiceDetails = $invoices->map(function (object $invoice) use ($paidByInvoice) {
            $amount = (float) $invoice->amount;
            $paidAmount = (float) ($paidByInvoice->get($invoice->id) ?? 0);

            return [
                'id' => $invoice->id,
                'invoiceNumber' => $invoice->invoiceNumber,
                'status' => $invoice->status,
                'amount' => $amount,
                'paidAmount' => $paidAmount,
                'remainingAmount' => max(0, $amount - $paidAmount),
            ];
        })->values();

        $totalInvoiceAmount = (float) $invoiceDetails->sum('amount');
        $totalPaidAmount = (float) $invoiceDetails->sum('paidAmount');

        return response()->json([
            'task' => [
                'id' => $task->id,
                'employeeName' => $task->employeeName,
                'taskType' => $task->taskType,
                'customTask' => $task->customTask,
                'fee' => (float) ($task->fee ?? 0),
                'isPaid' => (bool) $task->isPaid,
                'jobTitle' => $task->jobTitle,
                'trackingCode' => $task->trackingCode,
                'clientName' => $task->clientName,
            ],
            'billing' => [
                'hasInvoice' => $invoiceDetails->isNotEmpty(),
                'hasPayment' => $totalPaidAmount > 0,
                'invoiceCount' => $invoiceDetails->count(),
                'totalInvoiceAmount' => $totalInvoiceAmount,
                'totalPaidAmount' => $totalPaidAmount,
                'totalRemainingAmount' => max(0, $totalInvoiceAmount - $totalPaidAmount),
                'invoices' => $invoiceDetails,
            ],
        ]);
    }

    public function togglePaymentStatus(Request $request, string $id)
    {
        $this->authorizePaymentManagement($request);
        $request->validate(['confirmed' => ['accepted']]);
        $task = $this->paymentTask($id);
        abort_unless((bool) $task, 404);

        abort_if(DB::table('staff')->where('userId', $task->userId)->value('payroll_enabled') || $task->payroll_item_id, 422, 'Fee pegawai ini dibayar lewat Payroll, bukan dari halaman Tugas.');

        $newPaidState = ! $task->isPaid;
        $feeAmount = (float) ($task->fee ?? 0);

        DB::transaction(function () use ($id, $task, $newPaidState, $feeAmount) {
            DB::table('job_employee_task')->where('id', $id)->update([
                'isPaid' => $newPaidState,
                'paidAt' => $newPaidState ? now() : null,
                'updatedAt' => now(),
            ]);

            $expenseDescription = 'Pembayaran Fee Pegawai '.($task->employeeName ?? 'Pegawai').' (Tugas: '.$task->taskType.') - Berkas: '.($task->jobTitle ?? 'Berkas').' ['.($task->trackingCode ?? '-').']';

            if ($newPaidState && $feeAmount > 0) {
                DB::table('expense')->insert([
                    'id' => 'EXP-'.Str::lower(Str::random(12)),
                    'category' => 'Fee Pegawai',
                    'amount' => $feeAmount,
                    'description' => $expenseDescription,
                    'expenseDate' => now()->toDateString(),
                    'createdAt' => now(),
                ]);
            } elseif (! $newPaidState) {
                DB::table('expense')
                    ->where('category', 'Fee Pegawai')
                    ->where('description', $expenseDescription)
                    ->delete();
            }
        });

        $feeFormatted = 'Rp '.number_format($feeAmount, 0, ',', '.');

        return back()->with(
            'success',
            $newPaidState
                ? "Fee tugas {$feeFormatted} berhasil dibayar & dicatat ke Pengeluaran Uang."
                : 'Status fee tugas diubah menjadi BELUM TERBAYAR.'
        );
    }

    private function authorizePaymentManagement(Request $request): void
    {
        abort_unless($this->canManageFee($request), 403, 'Hanya Admin atau Pimpinan yang dapat merubah status pembayaran fee.');
    }

    private function canManageFee(Request $request): bool
    {
        $role = strtoupper((string) $request->session()->get('auth_user.role', ''));

        return in_array($role, ['ADMINISTRATOR', 'PIMPINAN'], true);
    }

    private function paymentTask(string $id): ?object
    {
        return DB::table('job_employee_task as task')
            ->leftJoin('user as employee', 'employee.id', '=', 'task.userId')
            ->leftJoin('badan_hukum as bh', 'bh.id', '=', 'task.badanHukumId')
            ->leftJoin('non_badan_hukum as nbh', 'nbh.id', '=', 'task.nonBadanHukumId')
            ->leftJoin('ppat as ppat', 'ppat.id', '=', 'task.ppatId')
            ->leftJoin('client as c', 'c.id', '=', DB::raw('COALESCE(bh.clientId, nbh.clientId, ppat.clientId)'))
            ->where('task.id', $id)
            ->select(
                'task.*',
                'employee.fullName as employeeName',
                'c.name as clientName',
                DB::raw('COALESCE(bh.title, nbh.title, ppat.title) as jobTitle'),
                DB::raw('COALESCE(bh.trackingCode, nbh.trackingCode, ppat.trackingCode) as trackingCode')
            )
            ->first();
    }

    private function taskJobReference(object $task): array
    {
        foreach (self::JOB_TABLES as $foreignKey => $table) {
            if (! empty($task->{$foreignKey})) {
                return [$foreignKey, $table, $task->{$foreignKey}];
            }
        }

        return [null, null, null];
    }
}
