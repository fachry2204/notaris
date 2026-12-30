<?php

namespace App\Http\Controllers;

use App\Services\DocumentNumberService;
use App\Services\NotificationGateway;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Throwable;

class InvoiceController extends Controller
{
    use \App\Http\Controllers\Concerns\NotifiesManagers;

    private const TABLES = ['badan_hukum', 'non_badan_hukum', 'ppat'];

    public function __construct(private readonly DocumentNumberService $numbers) {}

    public function index(Request $r)
    {
        $search = trim((string) $r->query('search'));
        $status = (string) $r->query('status');
        $q = DB::table('invoice as i')->leftJoin('badan_hukum as bh', 'bh.id', '=', 'i.badanHukumId')->leftJoin('non_badan_hukum as nb', 'nb.id', '=', 'i.nonBadanHukumId')->leftJoin('ppat as pp', 'pp.id', '=', 'i.ppatId')->leftJoin('quotation as q', 'q.id', '=', 'i.quotationId')->leftJoin('client as cb', 'cb.id', '=', 'bh.clientId')->leftJoin('client as cn', 'cn.id', '=', 'nb.clientId')->leftJoin('client as cp', 'cp.id', '=', 'pp.clientId')->leftJoin('client as cq', 'cq.id', '=', 'q.clientId')->select('i.*')->selectRaw('COALESCE(q.subject,bh.title,nb.title,pp.title) as jobTitle, COALESCE(q.clientName,cq.name,cb.name,cn.name,cp.name) as clientName')->selectRaw("COALESCE((SELECT SUM(f.amount) FROM financerecord f WHERE f.invoiceId = i.id AND f.type = 'INCOME'), 0) as paidAmount")->when($search, fn ($x) => $x->where(fn ($x) => $x->where('i.invoiceNumber', 'like', "%{$search}%")->orWhereRaw('COALESCE(q.clientName,cq.name,cb.name,cn.name,cp.name) like ?', ["%{$search}%"])))->when($status, fn ($x) => $x->where('i.status', $status));

        return Inertia::render('Invoices/Index', ['invoices' => $q->orderByDesc('i.createdAt')->orderByDesc('i.id')->paginate(20)->withQueryString(), 'search' => $search, 'status' => $status, 'stats' => in_array(strtoupper((string) $r->session()->get('auth_user.role', '')), ['ADMINISTRATOR', 'PIMPINAN'], true) ? ['paid' => DB::table('invoice')->where('status', 'Lunas')->sum('amount'), 'dp' => DB::table('invoice')->where('status', 'DP Bayar')->sum('amount'), 'unpaid' => DB::table('invoice')->where('status', 'Belum Bayar')->sum('amount')] : null]);
    }

    public function create(Request $r)
    {
        $quotationId = (string) $r->query('quotation');
        if ($quotationId) {
            $quotation = DB::table('quotation as q')
                ->leftJoin('client as c', 'c.id', '=', 'q.clientId')
                ->select('q.*', 'c.id as registeredClientId', 'c.name as legacyClientName', 'c.phone as legacyClientPhone', 'c.email as legacyClientEmail')
                ->where('q.id', $quotationId)
                ->first();
            abort_unless($quotation, 404);
            if ($invoiceId = DB::table('invoice')->where('quotationId', $quotationId)->value('id')) {
                return redirect()->route('invoices.show', $invoiceId);
            }
            abort_unless(in_array($quotation->status, ['Diterbitkan', 'Dikirim', 'Disetujui'], true), 422, 'Quotation harus diterbitkan sebelum dijadikan Invoice.');
            $quotation->clientName = $quotation->clientName ?: $quotation->legacyClientName;
            $quotation->clientPhone = $quotation->clientPhone ?: $quotation->legacyClientPhone;
            $quotation->clientEmail = $quotation->clientEmail ?: $quotation->legacyClientEmail;

            return Inertia::render('Invoices/Form', [
                'invoice' => null,
                'jobId' => '',
                'jobType' => '',
                'job' => null,
                'jobs' => [],
                'sourceQuotation' => $quotation,
                'quotationItems' => DB::table('quotation_item')->where('quotationId', $quotationId)->orderBy('sortOrder')->get(),
                'invoiceItems' => [],
            ]);
        }

        $jobId = (string) $r->query('job');
        $jobType = (string) $r->query('type');
        if (! $jobId && ! $jobType) {
            $quotations = DB::table('quotation as q')
                ->leftJoin('client as c', 'c.id', '=', 'q.clientId')
                ->whereIn('q.status', ['Diterbitkan', 'Dikirim', 'Disetujui'])
                ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('invoice as i')->whereColumn('i.quotationId', 'q.id'))
                ->select('q.id', 'q.quotationNumber', 'q.subject', 'q.clientName', 'c.name as legacyClientName')
                ->orderByDesc('q.quotationDate')->orderByDesc('q.createdAt')->get();
            return Inertia::render('Invoices/Form', ['invoice' => null, 'jobId' => '', 'jobType' => '', 'job' => null, 'jobs' => [], 'quotations' => $quotations, 'sourceQuotation' => null, 'quotationItems' => [], 'invoiceItems' => []]);
        }
        $job = null;
        if (in_array($jobType, self::TABLES) && $jobId) {
            $job = DB::table($jobType.' as j')->leftJoin('client as c', 'c.id', '=', 'j.clientId')->select('j.id', 'j.title', 'j.trackingCode', 'c.name as clientName')->where('j.id', $jobId)->first();
        }$jobs = collect();
        foreach (self::TABLES as $table) {
            $fk = $this->fk($table);
            $jobs = $jobs->concat(DB::table($table.' as j')->leftJoin('client as c', 'c.id', '=', 'j.clientId')->leftJoin('invoice as i', 'i.'.$fk, '=', 'j.id')->whereNull('i.id')->whereNull('j.sourceInvoiceId')->select('j.id', 'j.title', 'j.trackingCode', 'c.name as clientName')->selectRaw('? as jobType', [$table])->orderByDesc('j.createdAt')->get());
        }

        return Inertia::render('Invoices/Form', ['invoice' => null, 'jobId' => $jobId, 'jobType' => $jobType, 'job' => $job, 'jobs' => $jobs->values(), 'sourceQuotation' => null, 'quotationItems' => [], 'invoiceItems' => []]);
    }

    public function store(Request $r)
    {
        $d = $r->validate([
            'quotationId' => 'nullable|string|exists:quotation,id',
            'jobId' => 'required_without:quotationId|nullable|string',
            'jobType' => 'required_without:quotationId|nullable|in:badan_hukum,non_badan_hukum,ppat',
            'dpAmount' => 'nullable|numeric|min:0',
            'dpDate' => 'nullable|date',
            'paymentMethod' => 'nullable|in:Transfer,Cash',
            'description' => 'nullable|string',
            'date' => 'required|date',
            'dueDate' => 'nullable|date',
            'items' => 'required|array|min:1|max:100',
            'items.*.description' => 'required|string|max:1000',
            'items.*.quantity' => 'required|numeric|min:0.01',
            'items.*.unit' => 'required|string|max:50',
            'items.*.unitPrice' => 'required|numeric|min:0',
            'discount' => 'nullable|numeric|min:0',
            'discountPercent' => 'nullable|numeric|min:0|max:100',
            'taxPercent' => 'nullable|numeric|min:0|max:100',
            'taxAmount' => 'nullable|numeric|min:0',
        ]);
        $totals = $this->totals($d['items'], $d['discount'] ?? 0, $d['taxPercent'] ?? 0, $d['taxAmount'] ?? null, $d['discountPercent'] ?? null);
        $amount = $totals['grandTotal'];
        if ((float) ($d['dpAmount'] ?? 0) > 0 && empty($d['paymentMethod'])) {
            throw ValidationException::withMessages(['paymentMethod' => 'Pilih cara pembayaran DP.']);
        }
        if ((float) ($d['dpAmount'] ?? 0) > $amount) {
            throw ValidationException::withMessages(['dpAmount' => 'Pembayaran DP tidak boleh melebihi total Invoice.']);
        }
        if (! empty($d['quotationId'])) {
            $quotationStatus = DB::table('quotation')->where('id', $d['quotationId'])->value('status');
            if (! in_array($quotationStatus, ['Diterbitkan', 'Dikirim', 'Disetujui'], true)) {
                return back()->withErrors(['quotationId' => 'Quotation harus diterbitkan sebelum dijadikan Invoice.']);
            }
            if (DB::table('invoice')->where('quotationId', $d['quotationId'])->exists()) {
                return back()->withErrors(['quotationId' => 'Quotation ini sudah memiliki Invoice.']);
            }
        }
        $id = DB::transaction(function () use ($d, $amount, $totals, $r) {
            if (! empty($d['quotationId'])) {
                $quotation = DB::table('quotation')->where('id', $d['quotationId'])->lockForUpdate()->first();
                if (! $quotation || ! in_array($quotation->status, ['Diterbitkan', 'Dikirim', 'Disetujui'], true) || DB::table('invoice')->where('quotationId', $d['quotationId'])->exists()) {
                    throw ValidationException::withMessages(['quotationId' => 'Quotation tidak tersedia atau sudah memiliki invoice.']);
                }
            }
            if (empty($d['quotationId'])) {
                $job = DB::table($d['jobType'])->where('id', $d['jobId'])->lockForUpdate()->first();
                if (! $job) {
                    throw ValidationException::withMessages(['jobId' => 'Berkas tidak ditemukan.']);
                }
                if (($job->sourceInvoiceId ?? null) || DB::table('invoice')->where($this->fk($d['jobType']), $d['jobId'])->exists()) {
                    throw ValidationException::withMessages(['jobId' => 'Berkas sudah memiliki invoice.']);
                }
            }
            $number = $this->numbers->next('invoice', $d['date']);
            $id = 'inv-'.Str::random(12);
            $source = [];
            if (! empty($d['quotationId'])) {
                $source['quotationId'] = $d['quotationId'];
            } else {
                $source[$this->fk($d['jobType'])] = $d['jobId'];
            }
            DB::table('invoice')->insert(['id' => $id, 'invoiceNumber' => $number, 'amount' => $amount, 'subtotal' => $totals['subtotal'], 'discount' => $totals['discount'], 'taxPercent' => $totals['taxPercent'], 'taxAmount' => $totals['taxAmount'], 'status' => ($d['dpAmount'] ?? 0) > 0 ? 'DP Bayar' : 'Belum Bayar', 'description' => $d['description'] ?? null, 'date' => $d['date'], 'dueDate' => $d['dueDate'] ?? null, ...$source, 'createdAt' => now(), 'updatedAt' => now()]);
            $this->storeItems($id, $d['items']);
            $history = app(\App\Services\DocumentEditHistory::class);
            $history->activity($r, 'invoice', $id, 'Invoice dibuat.', [['field' => 'invoiceNumber', 'before' => null, 'after' => $number], ['field' => 'amount', 'before' => null, 'after' => $amount]]);
            if (($d['dpAmount'] ?? 0) > 0) {
                $paymentSource = empty($d['quotationId']) ? [$this->fk($d['jobType']) => $d['jobId']] : [];
                DB::table('financerecord')->insert(['id' => 'FIN-'.Str::random(10), 'invoiceId' => $id, ...$paymentSource, 'type' => 'INCOME', 'amount' => $d['dpAmount'], 'paymentMethod' => $d['paymentMethod'], 'description' => 'Pembayaran DP', 'date' => $d['dpDate'] ?? $d['date'], 'createdAt' => now()]);
                $history->activity($r, 'invoice', $id, 'Pembayaran DP dicatat.', [['field' => 'paymentAmount', 'before' => null, 'after' => $d['dpAmount']], ['field' => 'paymentMethod', 'before' => null, 'after' => $d['paymentMethod']], ['field' => 'paymentDate', 'before' => null, 'after' => $d['dpDate'] ?? $d['date']]]);
            }
            if (! empty($d['quotationId'])) {
                DB::table('quotation')->where('id', $d['quotationId'])->update(['status' => 'Invoice Terbuat', 'updatedAt' => now()]);
                $history->activity($r, 'quotation', $d['quotationId'], 'Invoice '.$number.' dibuat dari quotation.');
            } else {
                DB::table($d['jobType'])->where('id', $d['jobId'])->update(['invoiceStatus' => ($d['dpAmount'] ?? 0) > 0 ? 'DP' : 'PENDING']);
            }

            return $id;
        });

        $this->notifyManagers($r, 'invoice', 'Invoice baru dibuat', $this->actorName($r).' membuat invoice '.DB::table('invoice')->where('id', $id)->value('invoiceNumber'), route('invoices.show', $id));

        return redirect()->route('invoices.show', $id)->with('success', 'Invoice berhasil dibuat.');
    }

    public function show(string $id)
    {
        $invoice = DB::table('invoice')->where('id', $id)->first();
        abort_unless($invoice, 404);
        [$type,$jobId] = $this->invoiceJob($invoice);
        $job = $this->sourceDocument($type, $jobId); // null bila quotation/berkas sumbernya sudah terhapus: invoice tetap bisa dibuka untuk melihat pembayaran

        $masterClient = ($job->clientId ?? null)
            ? DB::table('client')->where('id', $job->clientId)->first()
            : null;

        $payments = DB::table('financerecord')->where('invoiceId', $id)->orderByDesc('date')->orderByDesc('createdAt')->orderByDesc('id')->get();
        $proofs = DB::table('payment_proofs')->whereIn('payment_id', $payments->pluck('id'))->get()->groupBy('payment_id');
        $payments->each(function ($payment) use ($proofs, $id) {
            $payment->proofs = ($proofs[$payment->id] ?? collect())->map(fn ($proof) => ['id' => $proof->id, 'name' => $proof->original_name, 'url' => route('invoices.payment-proof', [$id, $proof->id])])->values();
        });
        return Inertia::render('Invoices/Show', ['editHistory' => app(\App\Services\DocumentEditHistory::class)->forDocument('invoice', $id), 'invoice' => $invoice, 'items' => DB::table('invoice_item')->where('invoiceId', $id)->orderBy('sortOrder')->get(), 'payments' => $payments, 'job' => $job, 'sourceMissing' => ! $job, 'jobType' => $type, 'masterClient' => $masterClient]);
    }

    public function receipt(string $id)
    {
        $invoice = DB::table('invoice')->where('id', $id)->first();
        abort_unless($invoice, 404);
        abort_unless($invoice->status === 'Lunas', 403, 'Kwitansi tersedia setelah invoice lunas.');
        [$type, $jobId] = $this->invoiceJob($invoice);

        return Inertia::render('Print/PaymentReceipt', [
            'verificationUrl' => DocumentVerificationController::url('kwitansi', $id),
            'invoice' => $invoice,
            'job' => $this->sourceDocument($type, $jobId),
            'payments' => DB::table('financerecord')->where('invoiceId', $id)->where('type', 'INCOME')->orderBy('date')->orderBy('createdAt')->orderBy('id')->get(),
        ]);
    }

    public function edit(string $id)
    {
        $invoice = DB::table('invoice')->where('id', $id)->first();
        abort_unless($invoice, 404);
        if ($invoice->status === 'Dibatalkan') {
            return redirect()->route('invoices.show', $id)->withErrors(['invoice' => 'Invoice sudah dibatalkan dan terkunci. Data tidak dapat diedit.']);
        }
        [$type, $jobId] = $this->invoiceJob($invoice);
        $job = $this->sourceDocument($type, $jobId);
        abort_unless($job, 404, 'Sumber invoice ini tidak ditemukan. Hubungi administrator.');

        return Inertia::render('Invoices/Form', ['invoice' => $invoice, 'jobId' => $type === 'quotation' ? '' : $jobId, 'jobType' => $type === 'quotation' ? '' : $type, 'job' => $type === 'quotation' ? null : $job, 'jobs' => [], 'sourceQuotation' => $type === 'quotation' ? $job : null, 'quotationItems' => [], 'invoiceItems' => DB::table('invoice_item')->where('invoiceId', $id)->orderBy('sortOrder')->get()]);
    }

    public function update(Request $r, string $id)
    {
        $invoice = DB::table('invoice')->where('id', $id)->first();
        abort_unless($invoice, 404);
        if ($invoice->status === 'Dibatalkan') {
            return redirect()->route('invoices.show', $id)->withErrors(['invoice' => 'Invoice sudah dibatalkan dan terkunci. Data tidak dapat diedit.']);
        }
        $d = $r->validate([
            'editReason' => 'required|string|max:2000',
            'status' => 'required|in:Belum Bayar,DP Bayar,Lunas',
            'description' => 'nullable|string',
            'date' => 'required|date',
            'dueDate' => 'nullable|date',
            'items' => 'required|array|min:1|max:100',
            'items.*.description' => 'required|string|max:1000',
            'items.*.quantity' => 'required|numeric|min:0.01',
            'items.*.unit' => 'required|string|max:50',
            'items.*.unitPrice' => 'required|numeric|min:0',
            'discount' => 'nullable|numeric|min:0',
            'discountPercent' => 'nullable|numeric|min:0|max:100',
            'taxPercent' => 'nullable|numeric|min:0|max:100',
            'taxAmount' => 'nullable|numeric|min:0',
        ]);
        $totals = $this->totals($d['items'], $d['discount'] ?? 0, $d['taxPercent'] ?? 0, $d['taxAmount'] ?? null, $d['discountPercent'] ?? null);
        $amount = $totals['grandTotal'];
        $invoice = DB::table('invoice')->where('id', $id)->first();
        abort_unless($invoice, 404);
        DB::transaction(function () use ($id, $d, $amount, $totals, $invoice, $r) {
            $before = DB::table('invoice')->where('id', $id)->lockForUpdate()->first();
            abort_unless($before && $before->status !== 'Dibatalkan', 422, 'Invoice sudah dibatalkan dan terkunci.');
            $payload = ['amount' => $amount, 'subtotal' => $totals['subtotal'], 'discount' => $totals['discount'], 'taxPercent' => $totals['taxPercent'], 'taxAmount' => $totals['taxAmount'], 'status' => $d['status'], 'description' => $d['description'] ?? null, 'date' => $d['date'], 'dueDate' => $d['dueDate'] ?? null];
            $oldItems = DB::table('invoice_item')->where('invoiceId', $id)->orderBy('sortOrder')->get();
            app(\App\Services\DocumentEditHistory::class)->record($r, 'invoice', $id, $before, $payload, $oldItems, $d['items'], $d['editReason']);
            DB::table('invoice')->where('id', $id)->update([...$payload, 'updatedAt' => now()]);
            DB::table('invoice_item')->where('invoiceId', $id)->delete();
            $this->storeItems($id, $d['items']);
            $this->syncLinkedJobInvoiceStatus($invoice, $d['status']);
        });

        $this->notifyManagers($r, 'invoice', 'Invoice diperbarui', $this->actorName($r).' memperbarui invoice '.DB::table('invoice')->where('id', $id)->value('invoiceNumber'), route('invoices.show', $id));

        return redirect()->route('invoices.show', $id)->with('success', 'Invoice diperbarui.');
    }

    /**
     * Batalkan invoice dari quotation: quotation ikut batal, pinalti dicatat sebagai pemasukan,
     * sisa pembayaran dikembalikan ke client dan dicatat sebagai pengeluaran.
     */
    public function cancel(Request $r, string $id)
    {
        $invoice = DB::table('invoice')->where('id', $id)->first();
        abort_unless($invoice, 404);
        abort_if($invoice->status === 'Dibatalkan', 422, 'Invoice ini sudah dibatalkan.');
        abort_unless($invoice->quotationId, 422, 'Pembatalan hanya tersedia untuk invoice dari quotation.');

        $data = $r->validate([
            'cancelReason' => 'required|string|min:3|max:2000',
            'penaltyAmount' => 'required|integer|min:0',
        ], [
            'cancelReason.required' => 'Alasan pembatalan wajib diisi.',
            'cancelReason.min' => 'Alasan pembatalan minimal 3 karakter.',
            'penaltyAmount.required' => 'Isi jumlah pinalti (0 jika tidak ada pinalti).',
        ]);

        $paid = (float) DB::table('financerecord')->where('invoiceId', $id)->where('type', 'INCOME')->sum('amount');
        $penalty = (float) $data['penaltyAmount'];
        if ($penalty > $paid) {
            throw ValidationException::withMessages([
                'penaltyAmount' => 'Pinalti tidak boleh melebihi total yang sudah dibayar (Rp '.number_format($paid, 0, ',', '.').').',
            ]);
        }
        $refund = round($paid - $penalty, 2);
        $reason = trim($data['cancelReason']);
        $number = $invoice->invoiceNumber;
        $now = now();

        DB::transaction(function () use ($r, $id, $invoice, $number, $reason, $penalty, $refund, $paid, $now) {
            DB::table('invoice')->where('id', $id)->update([
                'status' => 'Dibatalkan',
                'cancelReason' => $reason,
                'cancelledAt' => $now,
                'penaltyAmount' => $penalty,
                'refundAmount' => $refund,
                'updatedAt' => $now,
            ]);
            DB::table('quotation')->where('id', $invoice->quotationId)->update([
                'status' => 'Dibatalkan',
                'cancellationReason' => 'Invoice '.$number.' dibatalkan: '.$reason,
                'cancelledAt' => $now,
                'updatedAt' => $now,
            ]);
            if ($refund > 0) {
                DB::table('expense')->insert([
                    'id' => 'EXP-'.Str::random(10),
                    'category' => 'Pengembalian Dana Client',
                    'amount' => $refund,
                    'description' => 'Pengembalian dana client - Invoice '.$number.' - Batal: '.$reason,
                    'expenseDate' => $now,
                    'createdAt' => $now,
                ]);
            }
            if ($penalty > 0) {
                DB::table('financerecord')->insert([
                    'id' => 'FIN-'.Str::random(10),
                    'invoiceId' => null,
                    'type' => 'INCOME',
                    'amount' => $penalty,
                    'description' => 'Biaya Pinalti - Invoice '.$number.' - Batal: '.$reason.' - Jumlah pinalti: Rp '.number_format($penalty, 0, ',', '.'),
                    'date' => $now->toDateString(),
                    'createdAt' => $now,
                ]);
            }
            app(\App\Services\DocumentEditHistory::class)->activity($r, 'invoice', $id, 'Invoice dibatalkan. Alasan: '.$reason, [
                ['field' => 'status', 'before' => $invoice->status, 'after' => 'Dibatalkan'],
                ['field' => 'pinalti', 'before' => null, 'after' => $penalty],
                ['field' => 'dikembalikan ke client', 'before' => null, 'after' => $refund],
            ]);
            app(\App\Services\DocumentEditHistory::class)->activity($r, 'quotation', $invoice->quotationId, 'Quotation dibatalkan karena invoice '.$number.' dibatalkan. Alasan: '.$reason);
        });

        return back()->with('success', 'Invoice dibatalkan. Pinalti Rp '.number_format($penalty, 0, ',', '.').', dikembalikan ke client Rp '.number_format($refund, 0, ',', '.').'.');
    }

    public function payment(Request $r, string $id)
    {
        $d = $r->validate(['amount' => 'required|numeric|min:1', 'date' => 'required|date', 'description' => 'nullable|string', 'paymentMethod' => 'required|in:Transfer,Cash', 'proofs' => 'nullable|array|max:10', 'proofs.*' => 'required|image|mimes:jpg,jpeg,png,webp|max:5120', 'taxType' => 'nullable|in:percent,rupiah', 'taxValue' => 'nullable|numeric|min:0']);
        $inv = DB::table('invoice')->where('id', $id)->first();
        abort_unless($inv, 404);
        abort_if($inv->status === 'Dibatalkan', 422, 'Invoice yang sudah dibatalkan tidak dapat menerima pembayaran.');
        $isPercent = ($d['taxType'] ?? 'percent') === 'percent';
        if ($isPercent && (float) ($d['taxValue'] ?? 0) > 100) {
            throw ValidationException::withMessages(['taxValue' => 'Persentase pajak maksimal 100.']);
        }
        $tax = $isPercent ? round((float) $d['amount'] * (float) ($d['taxValue'] ?? 0) / 100, 2) : round((float) ($d['taxValue'] ?? 0), 2);
        if ($tax >= (float) $d['amount']) {
            throw ValidationException::withMessages(['taxValue' => 'Pajak harus lebih kecil dari nominal pembayaran.']);
        }
        $alreadyPaid = (float) DB::table('financerecord')->where('invoiceId', $id)->where('type', 'INCOME')->sum('amount');
        abort_if($alreadyPaid + (float) $d['amount'] > (float) $inv->amount, 422, 'Nominal pembayaran melebihi sisa tagihan.');
        [$type,$jobId] = $this->invoiceJob($inv);
        $paths = [];
        try {
        DB::transaction(function () use ($d, $id, $inv, $alreadyPaid, $type, $jobId, &$paths, $r, $tax, $isPercent) {
            $paymentSource = $type === 'quotation' ? [] : [$this->fk($type) => $jobId];
            $paymentId = 'FIN-'.Str::random(10);
            DB::table('financerecord')->insert(['id' => $paymentId, 'invoiceId' => $id, ...$paymentSource, 'type' => 'INCOME', 'amount' => $d['amount'], 'paymentMethod' => $d['paymentMethod'], 'description' => $d['description'] ?? 'Pembayaran invoice', 'date' => $d['date'], 'createdAt' => now()]);
            if ($tax > 0) {
                $percentText = $isPercent ? ' ('.rtrim(rtrim(number_format((float) $d['taxValue'], 2, ',', ''), '0'), ',').'%)' : '';
                DB::table('expense')->insert(['id' => 'EXP-'.Str::lower(Str::random(12)), 'category' => 'Pajak', 'amount' => $tax, 'description' => 'Pajak pembayaran invoice '.$inv->invoiceNumber.$percentText, 'expenseDate' => $d['date'], 'paymentId' => $paymentId, 'createdAt' => now()]);
            }
            foreach ($d['proofs'] ?? [] as $file) {
                $path = $file->store('payment-proofs', 'local');
                if (! $path) { throw new \RuntimeException('Gagal menyimpan bukti pembayaran.'); }
                $paths[] = $path;
                DB::table('payment_proofs')->insert(['payment_id' => $paymentId, 'path' => $path, 'original_name' => Str::limit($file->getClientOriginalName(), 240, ''), 'created_at' => now()]);
            }
            $isPaid = $alreadyPaid + (float) $d['amount'] >= (float) $inv->amount;
            app(\App\Services\DocumentEditHistory::class)->activity($r, 'invoice', $id, 'Pembayaran dicatat.', [
                ['field' => 'paymentAmount', 'before' => null, 'after' => $d['amount']],
                ['field' => 'paymentMethod', 'before' => null, 'after' => $d['paymentMethod']],
                ['field' => 'paymentDate', 'before' => null, 'after' => $d['date']],
                ['field' => 'description', 'before' => null, 'after' => $d['description'] ?? null],
                ['field' => 'proofCount', 'before' => null, 'after' => count($d['proofs'] ?? [])],
                ...($tax > 0 ? [['field' => 'paymentTax', 'before' => null, 'after' => $tax]] : []),
                ['field' => 'status', 'before' => $inv->status, 'after' => $isPaid ? 'Lunas' : 'DP Bayar'],
            ]);
            DB::table('invoice')->where('id', $id)->update(['status' => $isPaid ? 'Lunas' : 'DP Bayar', 'updatedAt' => now()]);
            $this->syncLinkedJobInvoiceStatus($inv, $isPaid ? 'Lunas' : 'DP Bayar');
        });
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($paths);
            throw $exception;
        }

        return back()->with('success', 'Pembayaran dicatat.');
    }

    /**
     * Edit pembayaran dalam satu form: tanggal, nominal, dan bukti bayar (tambah/hapus gambar).
     * Alasan wajib. Staf admin wajib PIN Pimpinan/Admin bila mengubah tanggal, nominal, atau menghapus bukti; hanya menambah gambar cukup dengan alasan.
     */
    public function updatePayment(Request $r, string $id, string $paymentId)
    {
        abort_unless(in_array($r->session()->get('auth_user.role'), ['ADMINISTRATOR', 'PIMPINAN', 'STAFFADMIN'], true), 403);
        $d = $r->validate([
            'reason' => ['required', 'string', 'max:1000', fn ($a, $v, $fail) => trim((string) $v) === '' ? $fail('Alasan perubahan wajib diisi.') : null],
            'date' => 'sometimes|required|date', 'amount' => 'sometimes|required|numeric|min:1',
            'proofs' => 'nullable|array|max:10', 'proofs.*' => 'required|image|mimes:jpg,jpeg,png,webp|max:5120',
            'remove' => 'nullable|array', 'remove.*' => 'integer',
        ]);
        $invoice = DB::table('invoice')->where('id', $id)->first();
        abort_unless($invoice, 404);
        abort_if($invoice->status === 'Dibatalkan', 422, 'Invoice yang sudah dibatalkan terkunci. Pembayaran tidak dapat diubah.');
        $payment = DB::table('financerecord')->where('id', $paymentId)->where('invoiceId', $id)->where('type', 'INCOME')->first();
        abort_unless($payment, 404);

        $day = isset($d['date']) ? date('Y-m-d', strtotime($d['date'])) : substr((string) $payment->date, 0, 10);
        $amount = isset($d['amount']) ? round((float) $d['amount'], 2) : (float) $payment->amount;
        $dateChanged = $day !== substr((string) $payment->date, 0, 10);
        $amountChanged = abs($amount - (float) $payment->amount) > 0.001;
        $current = DB::table('payment_proofs')->where('payment_id', $paymentId)->get()->keyBy('id');
        $removed = collect($d['remove'] ?? [])->unique()->map(fn ($proofId) => $current[$proofId] ?? null);
        abort_if($removed->contains(null), 422, 'Bukti yang akan dihapus tidak ditemukan pada pembayaran ini.');
        $files = $d['proofs'] ?? [];
        if (! $dateChanged && ! $amountChanged && ! $files && $removed->isEmpty()) {
            throw ValidationException::withMessages(['reason' => 'Tidak ada yang diubah.']);
        }
        if ($dateChanged || $amountChanged || $removed->isNotEmpty()) {
            app(\App\Services\DeletePin::class)->authorize($r); // staf admin wajib PIN Pimpinan/Admin; pemegang PIN langsung lolos
        }
        if ($current->count() - $removed->count() + count($files) > 10) {
            throw ValidationException::withMessages(['proofs' => 'Maksimal 10 gambar bukti per pembayaran.']);
        }
        $paidOthers = (float) DB::table('financerecord')->where('invoiceId', $id)->where('type', 'INCOME')->where('id', '!=', $paymentId)->sum('amount');
        if ($paidOthers + $amount > (float) $invoice->amount) {
            throw ValidationException::withMessages(['amount' => 'Nominal melebihi sisa tagihan (maksimal Rp '.number_format((float) $invoice->amount - $paidOthers, 0, ',', '.').').']);
        }

        $stored = [];
        try {
            DB::transaction(function () use ($r, $id, $paymentId, $d, $invoice, $payment, $day, $amount, $dateChanged, $amountChanged, $files, $removed, $current, $paidOthers, &$stored) {
                $changes = [];
                $update = [];
                if ($dateChanged) { $update['date'] = $day; $changes[] = ['field' => 'paymentDate', 'before' => substr((string) $payment->date, 0, 10), 'after' => $day]; }
                if ($amountChanged) {
                    $update['amount'] = $amount;
                    $changes[] = ['field' => 'paymentAmount', 'before' => $payment->amount, 'after' => $amount];
                    // Pajak yang tercatat dari pembayaran ini ikut proporsional dengan nominal baru.
                    foreach (DB::table('expense')->where('paymentId', $paymentId)->get(['id', 'amount']) as $tax) {
                        DB::table('expense')->where('id', $tax->id)->update(['amount' => round((float) $tax->amount * $amount / max((float) $payment->amount, 1), 2)]);
                    }
                }
                if ($update) { DB::table('financerecord')->where('id', $paymentId)->update($update); }
                if ($dateChanged) { DB::table('expense')->where('paymentId', $paymentId)->update(['expenseDate' => $day]); }

                $added = [];
                foreach ($files as $file) {
                    $path = $file->store('payment-proofs', 'local');
                    if (! $path) { throw new \RuntimeException('Gagal menyimpan bukti pembayaran.'); }
                    $stored[] = $path;
                    $name = Str::limit($file->getClientOriginalName(), 240, '');
                    $added[] = $name;
                    DB::table('payment_proofs')->insert(['payment_id' => $paymentId, 'path' => $path, 'original_name' => $name, 'created_at' => now()]);
                }
                DB::table('payment_proofs')->whereIn('id', $removed->pluck('id'))->delete();
                $proofSummary = trim(($added ? ' Bukti tambah: '.implode(', ', $added).'.' : '').($removed->isNotEmpty() ? ' Bukti hapus: '.$removed->pluck('original_name')->implode(', ').'.' : ''));
                if ($added || $removed->isNotEmpty()) {
                    $changes[] = ['field' => 'proofCount', 'before' => $current->count(), 'after' => $current->count() - $removed->count() + count($added)];
                }

                $status = $paidOthers + $amount >= (float) $invoice->amount ? 'Lunas' : 'DP Bayar';
                if ($status !== $invoice->status) {
                    $changes[] = ['field' => 'status', 'before' => $invoice->status, 'after' => $status];
                    DB::table('invoice')->where('id', $id)->update(['status' => $status, 'updatedAt' => now()]);
                    $this->syncLinkedJobInvoiceStatus($invoice, $status);
                }
                app(\App\Services\DocumentEditHistory::class)->activity($r, 'invoice', $id, 'Pembayaran diedit.'.$proofSummary.' Alasan: '.trim($d['reason']), $changes);
            });
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($stored);
            throw $exception;
        }
        Storage::disk('local')->delete($removed->pluck('path')->all()); // berkas lama baru dibuang setelah perubahan tersimpan

        return back()->with('success', 'Pembayaran diperbarui.');
    }

    public function paymentProof(string $id, int $proof)
    {
        $file = DB::table('payment_proofs as p')->join('financerecord as f', 'f.id', '=', 'p.payment_id')->where('f.invoiceId', $id)->where('p.id', $proof)->select('p.path')->first();
        abort_unless($file && Storage::disk('local')->exists($file->path), 404);

        return Storage::disk('local')->response($file->path, null, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function notify(Request $request, string $id, NotificationGateway $notifications)
    {
        [$invoice, $job] = $this->notificationData($id);

        try {
            $sent = $notifications->notify('invoice', [
                'clientName' => $job->clientName,
                'clientEmail' => $job->clientEmail,
                'clientPhone' => $job->clientPhone,
                'number' => $invoice->invoiceNumber,
                'title' => $job->title,
                'total' => $invoice->amount,
                'dueDate' => $invoice->dueDate,
                'status' => $invoice->status,
                'url' => \Illuminate\Support\Facades\URL::signedRoute('print.invoice', ['id' => $invoice->id]),
            ]);
        } catch (ValidationException $exception) {
            return back()->withErrors($exception->errors());
        } catch (Throwable $exception) {
            return back()->withErrors(['notification' => $exception->getMessage()]);
        }

        app(\App\Services\DocumentEditHistory::class)->activity($request, 'invoice', $id, 'Invoice dikirim melalui '.implode(' dan ', $sent).'.');
        return back()->with('success', 'Invoice berhasil dikirim melalui '.implode(' dan ', $sent).'.');
    }

    /** Status pengerjaan invoice (terpisah dari status pembayaran). Wajib disertai alasan dan tercatat di riwayat. */
    public function changeWorkStatus(Request $r, string $id)
    {
        $invoice = DB::table('invoice')->where('id', $id)->first();
        abort_unless($invoice, 404);
        $data = $r->validate([
            'workStatus' => 'required|in:On Progress,Hold',
            'reason' => 'required|string|min:3|max:2000',
        ]);
        $before = $invoice->workStatus ?: 'On Progress';
        $reason = trim($data['reason']);
        if ($before === $data['workStatus']) {
            throw ValidationException::withMessages(['workStatus' => 'Status sudah '.$before.'.']);
        }
        DB::table('invoice')->where('id', $id)->update(['workStatus' => $data['workStatus'], 'updatedAt' => now()]);
        app(\App\Services\DocumentEditHistory::class)->activity($r, 'invoice', $id, 'Status pengerjaan diubah.', [
            ['field' => 'status pengerjaan', 'before' => $before, 'after' => $data['workStatus']],
            ['field' => 'alasan', 'before' => null, 'after' => $reason],
        ]);

        return back()->with('success', 'Status pengerjaan diubah menjadi '.$data['workStatus'].'.');
    }

    public function destroy(string $id)
    {
        $r = request();
        $invoice = DB::table('invoice')->where('id', $id)->first();
        abort_unless($invoice, 404);
        // Invoice dari quotation wajib disertai alasan pengembalian; alasannya disimpan di riwayat dokumen.
        // Alasan wajib hanya bila quotation akan dikembalikan ke Diterbitkan (invoice aktif). Invoice yang sudah dibatalkan cukup dihapus.
        $quotationStatus = $invoice->quotationId ? DB::table('quotation')->where('id', $invoice->quotationId)->value('status') : null;
        $returnsQuotation = $quotationStatus === 'Invoice Terbuat';
        $reason = $returnsQuotation ? trim((string) $r->validate(['reason' => 'required|string|min:3|max:2000'])['reason']) : null;
        // Invoice yang sudah lunas dan punya pembayaran kedua (atau lebih) tidak boleh dikembalikan ke quotation.
        if ($reason !== null && $invoice->status === 'Lunas' && DB::table('financerecord')->where('invoiceId', $id)->where('type', 'INCOME')->count() >= 2) {
            throw ValidationException::withMessages(['invoice' => 'Invoice sudah lunas dan memiliki pembayaran kedua. Invoice seperti ini tidak dapat dikembalikan ke quotation.']);
        }
        [$type,$jobId] = $this->invoiceJob($invoice);
        app(\App\Services\TrashService::class)->move('invoice', $id, function () use ($id, $type, $jobId, $invoice, $returnsQuotation) {
            foreach (self::TABLES as $table) {
                DB::table($table)->where('sourceInvoiceId', $id)->update(['sourceInvoiceId' => null, 'invoiceStatus' => 'PENDING', 'updatedAt' => now()]);
            }
            DB::table('invoice')->where('id', $id)->delete();
            if ($type === 'quotation') {
                if ($returnsQuotation) DB::table('quotation')->where('id', $jobId)->update(['status' => 'Diterbitkan', 'updatedAt' => now()]);
            } else {
                DB::table($type)->where('id', $jobId)->update(['invoiceStatus' => 'PENDING', 'updatedAt' => now()]);
            }
            $this->syncLinkedJobInvoiceStatus($invoice, 'Belum Bayar');
        });

        if ($reason !== null) {
            app(\App\Services\DocumentEditHistory::class)->activity($r, 'invoice', $id, 'Invoice dikembalikan ke quotation.', [['field' => 'alasan pengembalian', 'before' => null, 'after' => $reason]]);
        }
        $message = $returnsQuotation ? 'Invoice dikembalikan ke quotation. Invoice dipindahkan ke Trash selama 30 hari.' : 'Invoice dipindahkan ke Trash selama 30 hari.';

        return redirect()->route('invoices.index')->with('success', $message);
    }

    private function invoiceJob(object $invoice): array
    {
        if ($invoice->quotationId ?? null) {
            return ['quotation', $invoice->quotationId];
        }

        return $invoice->badanHukumId ? ['badan_hukum', $invoice->badanHukumId] : ($invoice->nonBadanHukumId ? ['non_badan_hukum', $invoice->nonBadanHukumId] : ['ppat', $invoice->ppatId]);
    }

    private function notificationData(string $id): array
    {
        $invoice = DB::table('invoice')->where('id', $id)->first();
        abort_unless($invoice, 404);
        [$type, $jobId] = $this->invoiceJob($invoice);
        $job = $this->sourceDocument($type, $jobId);
        abort_unless($job, 404);

        return [$invoice, $job];
    }

    private function sourceDocument(string $type, ?string $id): ?object
    {
        // Invoice lama tanpa sumber (quotation/berkas sudah terhapus) tidak punya id untuk dicari.
        if ($id === null || $id === '') {
            return null;
        }

        if ($type === 'quotation') {
            $quotation = DB::table('quotation as q')
                ->leftJoin('client as c', 'c.id', '=', 'q.clientId')
                ->select('q.id', 'q.clientId', 'q.subject as title', 'q.quotationNumber as trackingCode', 'q.clientName', 'q.clientPhone', 'q.clientEmail', 'q.clientAddress', 'q.notes', 'q.terms', 'c.name as legacyClientName', 'c.phone as legacyClientPhone', 'c.email as legacyClientEmail', 'c.address as legacyClientAddress')
                ->where('q.id', $id)
                ->first();
            if ($quotation) {
                $quotation->clientName = $quotation->clientName ?: $quotation->legacyClientName;
                $quotation->clientPhone = $quotation->clientPhone ?: $quotation->legacyClientPhone;
                $quotation->clientEmail = $quotation->clientEmail ?: $quotation->legacyClientEmail;
                $quotation->clientAddress = $quotation->clientAddress ?: $quotation->legacyClientAddress;
            }

            return $quotation;
        }

        return DB::table($type.' as j')
            ->leftJoin('client as c', 'c.id', '=', 'j.clientId')
            ->select('j.id', 'j.clientId', 'j.title', 'j.trackingCode', 'c.name as clientName', 'c.phone as clientPhone', 'c.email as clientEmail', 'c.address as clientAddress')
            ->where('j.id', $id)
            ->first();
    }

    private function fk(string $t): string
    {
        return $t === 'badan_hukum' ? 'badanHukumId' : ($t === 'non_badan_hukum' ? 'nonBadanHukumId' : 'ppatId');
    }

    /** Subtotal, diskon, pajak, dan total akhir; aturannya sama dengan quotation. */
    private function totals(array $items, mixed $discount, mixed $taxPercent, mixed $taxNominal = null, mixed $discountPercent = null): array
    {
        $subtotal = $this->itemsTotal($items);
        // Diskon boleh diisi sebagai persen; yang disimpan tetap nominalnya.
        $discount = $discountPercent !== null ? round($subtotal * (float) $discountPercent / 100, 2) : min((float) $discount, $subtotal);
        $taxable = max(0, $subtotal - $discount);
        // Pajak boleh diisi sebagai nominal Rp; persennya dihitung balik untuk ditampilkan.
        $taxAmount = $taxNominal !== null ? min(round((float) $taxNominal, 2), $taxable) : round($taxable * ((float) $taxPercent / 100), 2);
        $percent = $taxNominal !== null ? ($taxable > 0 ? round($taxAmount / $taxable * 100, 4) : 0.0) : (float) $taxPercent;

        return ['subtotal' => $subtotal, 'discount' => $discount, 'taxPercent' => $percent, 'taxAmount' => $taxAmount, 'grandTotal' => round($taxable + $taxAmount, 2)];
    }

    private function itemsTotal(array $items): float
    {
        return round(collect($items)->sum(
            fn (array $item) => (float) $item['quantity'] * (float) $item['unitPrice']
        ), 2);
    }

    private function storeItems(string $invoiceId, array $items): void
    {
        $now = now();
        DB::table('invoice_item')->insert(array_map(
            fn (array $item, int $index) => [
                'id' => 'invi-'.Str::random(12),
                'invoiceId' => $invoiceId,
                'description' => $item['description'],
                'quantity' => $item['quantity'],
                'unit' => $item['unit'],
                'unitPrice' => $item['unitPrice'],
                'total' => round((float) $item['quantity'] * (float) $item['unitPrice'], 2),
                'sortOrder' => $index,
                'createdAt' => $now,
                'updatedAt' => $now,
            ],
            $items,
            array_keys($items)
        ));
    }

    private function syncLinkedJobInvoiceStatus(object $invoice, string $status): void
    {
        $invoiceStatus = match ($status) {
            'Lunas' => 'LUNAS',
            'DP Bayar' => 'DP',
            default => 'PENDING',
        };

        foreach ([
            'badanHukumId' => 'badan_hukum',
            'nonBadanHukumId' => 'non_badan_hukum',
            'ppatId' => 'ppat',
        ] as $foreignKey => $table) {
            DB::table($table)->where(function ($query) use ($invoice, $foreignKey) {
                $query->where('sourceInvoiceId', $invoice->id);
                if ($invoice->{$foreignKey} ?? null) {
                    $query->orWhere('id', $invoice->{$foreignKey});
                }
            })->update(['invoiceStatus' => $invoiceStatus, 'updatedAt' => now()]);
        }
    }
}
