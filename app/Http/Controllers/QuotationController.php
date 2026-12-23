<?php

namespace App\Http\Controllers;

use App\Services\DocumentNumberService;
use App\Services\NotificationGateway;
use App\Services\QuotationPublisher;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use RuntimeException;

class QuotationController extends Controller
{
    /** Switch rekening per dokumen; pengaturan lama (satu switch) tetap dibaca bila switch baru belum pernah disimpan. */
    private function showAccountFor(array $settings, string $document): bool
    {
        $value = $settings['finance']['showAccount'.$document] ?? $settings['finance']['showAccount'] ?? true;

        return $value !== false;
    }

    use \App\Http\Controllers\Concerns\NotifiesManagers;

    private const STATUSES = ['Draft', 'Diterbitkan', 'Dikirim', 'Disetujui', 'Ditolak', 'Kedaluwarsa', 'Dibatalkan', 'Invoice Terbuat'];

    public function __construct(private readonly DocumentNumberService $numbers) {}

    public function index(Request $request)
    {
        $search = trim((string) $request->query('search'));
        $status = (string) $request->query('status');
        $group = in_array($request->query('group'), ['pending', 'approved'], true) ? $request->query('group') : '';
        $query = DB::table('quotation as q')
            ->leftJoin('client as c', 'c.id', '=', 'q.clientId')
            ->leftJoin('user as u', 'u.id', '=', 'q.picUserId')
            ->select('q.*', 'c.name as legacyClientName', 'u.fullName as picName')
            ->when($search, fn ($builder) => $builder->where(function ($filter) use ($search) {
                $filter->where('q.quotationNumber', 'like', "%{$search}%")
                    ->orWhere('q.subject', 'like', "%{$search}%")
                    ->orWhere('q.clientName', 'like', "%{$search}%")
                    ->orWhere('c.name', 'like', "%{$search}%")
                    ->orWhere('u.fullName', 'like', "%{$search}%");
            }))
            ->when(in_array($status, self::STATUSES, true), fn ($builder) => $builder->where('q.status', $status))
            ->when($group, fn ($builder) => $builder->whereIn('q.status', $group === 'pending' ? ['Draft', 'Diterbitkan', 'Dikirim'] : ['Disetujui', 'Invoice Terbuat']));

        return Inertia::render('Quotations/Index', [
            'quotations' => $query->orderByDesc('q.quotationDate')->orderByDesc('q.createdAt')->orderByDesc('q.id')->paginate(20)->withQueryString(),
            'search' => $search,
            'status' => $status,
            'group' => $group,
            'stats' => [
                'total' => DB::table('quotation')->count(),
                'pending' => DB::table('quotation')->whereIn('status', ['Draft', 'Diterbitkan', 'Dikirim'])->count(),
                'approved' => DB::table('quotation')->whereIn('status', ['Disetujui', 'Invoice Terbuat'])->count(),
                // Nilai uang hanya untuk Admin/Pimpinan; pegawai tidak menerimanya sama sekali.
                'value' => in_array(strtoupper((string) $request->session()->get('auth_user.role', '')), ['ADMINISTRATOR', 'PIMPINAN'], true) ? DB::table('quotation')->whereIn('status', ['Disetujui', 'Invoice Terbuat'])->sum('grandTotal') : null,
            ],
        ]);
    }

    public function create()
    {
        return Inertia::render('Quotations/Form', $this->formData());
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $data['status'] = 'Draft';
        $id = DB::transaction(function () use ($data, $request) {
            $id = 'quo-'.Str::lower(Str::random(16));
            $number = $this->numbers->next('quotation', $data['quotationDate']);
            $totals = $this->totals($data);
            DB::table('quotation')->insert([
                'id' => $id,
                'quotationNumber' => $number,
                ...$this->quotationPayload($data, $totals),
                'createdAt' => now(),
                'updatedAt' => now(),
            ]);
            $this->storeItems($id, $data['items']);
            app(\App\Services\DocumentEditHistory::class)->activity($request, 'quotation', $id, 'Quotation dibuat.', [['field' => 'quotationNumber', 'before' => null, 'after' => $number]]);

            return $id;
        });

        $this->notifyManagers($request, 'quotation', 'Quotation baru dibuat', $this->actorName($request).' membuat quotation '.DB::table('quotation')->where('id', $id)->value('quotationNumber'), route('quotations.show', $id));

        return redirect()->route('quotations.show', $id)->with('success', 'Quotation berhasil dibuat.');
    }

    public function show(string $id, NotificationGateway $notifications)
    {
        $quotation = $this->findQuotation($id);

        return Inertia::render('Quotations/Show', [
            'editHistory' => app(\App\Services\DocumentEditHistory::class)->forDocument('quotation', $id),
            'verificationUrl' => DocumentVerificationController::url('quotation', $id),
            'quotation' => $quotation,
            'items' => DB::table('quotation_item')->where('quotationId', $id)->orderBy('sortOrder')->get(),
            'publication' => DB::table('quotation_publications')->where('quotationId', $id)->first(),
            'notificationChannels' => $notifications->enabledChannels(),
            'convertedInvoice' => DB::table('invoice')->where('quotationId', $id)->first(),
        ]);
    }

    public function edit(string $id)
    {
        $quotation = $this->findQuotation($id);
        if ($quotation->status === 'Dibatalkan' || DB::table('invoice')->where('quotationId', $id)->exists()) {
            return redirect()
                ->route('quotations.show', $id)
                ->withErrors([
                    'quotation' => 'Quotation terkunci dan tidak dapat diedit karena sudah dibatalkan atau sudah menjadi Invoice.',
                ]);
        }

        return Inertia::render('Quotations/Form', [
            ...$this->formData(),
            'quotation' => $quotation,
            'items' => DB::table('quotation_item')->where('quotationId', $id)->orderBy('sortOrder')->get(),
        ]);
    }

    public function update(Request $request, string $id)
    {
        $quotation = DB::table('quotation')->where('id', $id)->first();
        abort_unless($quotation, 404);
        if ($quotation->status === 'Dibatalkan' || DB::table('invoice')->where('quotationId', $id)->exists()) {
            return redirect()
                ->route('quotations.show', $id)
                ->withErrors([
                    'quotation' => 'Quotation terkunci dan tidak dapat diedit karena sudah dibatalkan atau sudah menjadi Invoice.',
                ]);
        }

        $reason = $request->validate(['editReason' => 'required|string|max:2000'])['editReason'];
        $data = $this->validated($request);
        DB::transaction(function () use ($id, $data, $request, $reason) {
            $before = DB::table('quotation')->where('id', $id)->lockForUpdate()->first();
            abort_unless($before, 404);
            $payload = $this->quotationPayload($data, $this->totals($data));
            $payload['status'] = $before->status;
            $oldItems = DB::table('quotation_item')->where('quotationId', $id)->orderBy('sortOrder')->get();
            app(\App\Services\DocumentEditHistory::class)->record($request, 'quotation', $id, $before, $payload, $oldItems, $data['items'], $reason);
            DB::table('quotation')->where('id', $id)->update([
                ...$payload,
                'updatedAt' => now(),
            ]);
            DB::table('quotation_item')->where('quotationId', $id)->delete();
            $this->storeItems($id, $data['items']);
        });

        $this->notifyManagers($request, 'quotation', 'Quotation diperbarui', $this->actorName($request).' memperbarui quotation '.DB::table('quotation')->where('id', $id)->value('quotationNumber'), route('quotations.show', $id));

        return redirect()->route('quotations.show', $id)->with('success', 'Quotation berhasil diperbarui.');
    }

    public function destroy(string $id)
    {
        abort_unless(DB::table('quotation')->where('id', $id)->exists(), 404);
        // Quotation yang invoice-nya masih aktif tidak bisa dihapus. Kalau invoice-nya sudah dibatalkan,
        // invoice itu ikut dipindahkan ke Trash bersama quotation (keduanya bisa dipulihkan selama 30 hari).
        $linked = DB::table('invoice')->where('quotationId', $id)->get();
        if ($linked->contains(fn ($invoice) => $invoice->status !== 'Dibatalkan')) {
            return back()->withErrors([
                'delete' => 'Quotation yang sudah menjadi Invoice aktif tidak dapat dihapus. Batalkan invoice terlebih dahulu.',
            ]);
        }
        app(\App\Services\TrashService::class)->move('quotation', $id);

        return redirect()->route('quotations.index')->with('success', 'Quotation dipindahkan ke Trash selama 30 hari.');
    }

    public function publish(Request $request, string $id, QuotationPublisher $publisher)
    {
        $quotation = $this->findQuotation($id);
        try {
            $message = $publisher->publish($quotation);
        } catch (RuntimeException $exception) {
            return back()->withErrors(['publish' => $exception->getMessage()]);
        }

        app(\App\Services\DocumentEditHistory::class)->activity($request, 'quotation', $id, 'Quotation diterbitkan. '.$message);

        return back()->with('success', $message);
    }

    public function notify(Request $request, string $id, QuotationPublisher $publisher)
    {
        $quotation = $this->findQuotation($id);
        try {
            $sent = $publisher->notify($quotation);
        } catch (\Illuminate\Validation\ValidationException $exception) {
            return back()->withErrors($exception->errors());
        } catch (\Throwable $exception) {
            report($exception);
            return back()->withErrors(['notification' => 'Pengiriman pesan gagal. Periksa konfigurasi notifikasi dan data kontak client.']);
        }
        app(\App\Services\DocumentEditHistory::class)->activity($request, 'quotation', $id, 'Pesan quotation dikirim melalui '.implode(' dan ', $sent).'.');
        return back()->with('success', 'Pesan quotation dikirim melalui '.implode(' dan ', $sent).'.');
    }

    public function cancel(Request $request, string $id)
    {
        $quotation = DB::table('quotation')->where('id', $id)->first();
        abort_unless($quotation, 404);
        $data = $request->validate([
            'cancellationReason' => 'required|string|min:3|max:2000',
        ], [
            'cancellationReason.required' => 'Alasan pembatalan wajib diisi.',
            'cancellationReason.min' => 'Alasan pembatalan minimal 3 karakter.',
            'cancellationReason.max' => 'Alasan pembatalan maksimal 2.000 karakter.',
        ]);
        $published = DB::table('quotation_publications')
            ->where('quotationId', $id)
            ->whereNotNull('publishedAt')
            ->exists();
        abort_unless($published || $quotation->status === 'Draft', 422, 'Quotation hanya dapat dibatalkan setelah diterbitkan.');

        if (DB::table('invoice')->where('quotationId', $id)->exists()) {
            return back()->withErrors([
                'cancelQuotation' => 'Quotation sudah dikonversi menjadi Invoice dan tidak dapat dibatalkan.',
            ]);
        }

        DB::transaction(function () use ($id, $data, $request, $quotation) {
        DB::table('quotation')->where('id', $id)->update([
            'status' => 'Dibatalkan',
            'cancellationReason' => trim($data['cancellationReason']),
            'cancelledAt' => now(),
            'updatedAt' => now(),
        ]);
        app(\App\Services\DocumentEditHistory::class)->activity($request, 'quotation', $id, 'Quotation dibatalkan. Alasan: '.trim($data['cancellationReason']), [['field' => 'status', 'before' => $quotation->status, 'after' => 'Dibatalkan']]);
        });

        return back()->with('success', 'Quotation berhasil dibatalkan.');
    }

    public function reactivate(Request $request, string $id)
    {
        $data = $request->validate(['reactivationReason' => 'required|string|min:3|max:2000'], [
            'reactivationReason.required' => 'Alasan wajib diisi.',
            'reactivationReason.min' => 'Alasan minimal 3 karakter.',
        ]);
        $quotation = DB::table('quotation')->where('id', $id)->first();
        abort_unless($quotation, 404);
        if ($quotation->status !== 'Dibatalkan') {
            return back()->withErrors(['reactivationReason' => 'Hanya quotation berstatus Dibatalkan yang dapat diaktifkan kembali.']);
        }
        // Pembatalan lewat invoice: invoice batal tetap tertaut, jadi quotation tidak bisa dipakai ulang.
        if (DB::table('invoice')->where('quotationId', $id)->exists()) {
            return back()->withErrors(['reactivationReason' => 'Quotation ini dibatalkan melalui invoice, sehingga tidak dapat diaktifkan kembali. Buat quotation baru.']);
        }
        DB::transaction(function () use ($id, $data, $request) {
            DB::table('quotation')->where('id', $id)->update(['status' => 'Draft', 'cancellationReason' => null, 'cancelledAt' => null, 'updatedAt' => now()]);
            app(\App\Services\DocumentEditHistory::class)->activity($request, 'quotation', $id, 'Quotation diaktifkan kembali. Alasan: '.trim($data['reactivationReason']), [['field' => 'status', 'before' => 'Dibatalkan', 'after' => 'Draft']]);
        });

        return back()->with('success', 'Quotation diaktifkan kembali sebagai Draft dan dapat diedit.');
    }

    public function print(string $id)
    {
        $storedSettings = DB::table('app_settings')->where('settings_key', 'GLOBAL_APP_SETTINGS')->value('settings_value');
        $settings = $storedSettings ? json_decode($storedSettings, true) ?: [] : [];

        return Inertia::render('Print/Quotation', [
            'verificationUrl' => DocumentVerificationController::url('quotation', $id),
            'quotation' => $this->findQuotation($id),
            'items' => DB::table('quotation_item')->where('quotationId', $id)->orderBy('sortOrder')->get(),
            'finance' => [
                'bankName' => $settings['finance']['bankName'] ?? '',
                'accountNumber' => $settings['finance']['accountNumber'] ?? '',
                'accountName' => $settings['finance']['accountName'] ?? '',
                // Nomor rekening di quotation bisa disembunyikan dari Pengaturan; bawaannya tampil.
                'showAccount' => $this->showAccountFor($settings, 'Quotation'),
            ],
        ]);
    }

    private function formData(): array
    {
        return [
            'quotation' => null,
            'items' => [],
            'clients' => DB::table('client')->select('id', 'name', 'phone', 'email', 'address')->orderBy('name')->get(),
            'staff' => DB::table('user')->select('id', 'fullName', 'role')->where('isActive', true)->whereIn('role', ['ADMINISTRATOR', 'PIMPINAN', 'STAFFADMIN'])->orderBy('fullName')->get(),
        ];
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'clientMode' => 'required|in:existing,new',
            'clientId' => 'required_if:clientMode,existing|nullable|string|exists:client,id',
            'clientName' => 'required_if:clientMode,new|nullable|string|max:191',
            'clientPhone' => 'nullable|string|max:191',
            'clientEmail' => 'nullable|email|max:191',
            'clientAddress' => 'nullable|string|max:2000',
            'picUserId' => 'required|string|exists:user,id',
            'subject' => 'required|string|max:191',
            'quotationDate' => 'required|date',
            'validUntil' => 'nullable|date',
            'status' => 'required|in:'.implode(',', self::STATUSES),
            'discount' => 'nullable|numeric|min:0',
            'discountPercent' => 'nullable|numeric|min:0|max:100',
            'taxPercent' => 'nullable|numeric|min:0|max:100',
            'taxAmount' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string',
            'terms' => 'nullable|string',
            'items' => 'required|array|min:1|max:100',
            'items.*.description' => 'required|string|max:1000',
            'items.*.quantity' => 'required|numeric|min:0.01',
            'items.*.unit' => 'required|string|max:50',
            'items.*.unitPrice' => 'required|numeric|min:0',
        ]);
    }

    private function totals(array $data): array
    {
        $subtotal = collect($data['items'])->sum(fn ($item) => round((float) $item['quantity'] * (float) $item['unitPrice'], 2));
        // Diskon boleh diisi sebagai persen; yang disimpan tetap nominalnya.
        $discount = isset($data['discountPercent']) ? round($subtotal * (float) $data['discountPercent'] / 100, 2) : min((float) ($data['discount'] ?? 0), $subtotal);
        $taxable = max(0, $subtotal - $discount);
        // Pajak boleh diisi sebagai nominal Rp; persennya dihitung balik untuk ditampilkan.
        $nominal = $data['taxAmount'] ?? null;
        $taxAmount = $nominal !== null ? min(round((float) $nominal, 2), $taxable) : round($taxable * ((float) ($data['taxPercent'] ?? 0) / 100), 2);
        $taxPercent = $nominal !== null ? ($taxable > 0 ? round($taxAmount / $taxable * 100, 4) : 0.0) : (float) ($data['taxPercent'] ?? 0);

        return compact('subtotal', 'discount', 'taxAmount', 'taxPercent') + ['grandTotal' => $taxable + $taxAmount];
    }

    private function quotationPayload(array $data, array $totals): array
    {
        $client = $data['clientMode'] === 'existing'
            ? DB::table('client')->where('id', $data['clientId'])->first()
            : null;

        return [
            'clientId' => $client?->id,
            'clientName' => $client?->name ?? $data['clientName'],
            'clientPhone' => $client?->phone ?? ($data['clientPhone'] ?? null),
            'clientEmail' => $client?->email ?? ($data['clientEmail'] ?? null),
            'clientAddress' => $client?->address ?? ($data['clientAddress'] ?? null),
            'picUserId' => $data['picUserId'],
            'subject' => $data['subject'],
            'quotationDate' => $data['quotationDate'],
            'validUntil' => $data['validUntil'] ?? null,
            'status' => $data['status'],
            'subtotal' => $totals['subtotal'],
            'discount' => $totals['discount'],
            'taxPercent' => $totals['taxPercent'],
            'taxAmount' => $totals['taxAmount'],
            'grandTotal' => $totals['grandTotal'],
            'notes' => $data['notes'] ?? null,
            'terms' => $data['terms'] ?? null,
        ];
    }

    private function storeItems(string $quotationId, array $items): void
    {
        $now = now();
        DB::table('quotation_item')->insert(collect($items)->values()->map(fn ($item, $index) => [
            'id' => 'qitem-'.Str::lower(Str::random(16)),
            'quotationId' => $quotationId,
            'description' => $item['description'],
            'quantity' => $item['quantity'],
            'unit' => $item['unit'],
            'unitPrice' => $item['unitPrice'],
            'total' => round((float) $item['quantity'] * (float) $item['unitPrice'], 2),
            'sortOrder' => $index,
            'createdAt' => $now,
            'updatedAt' => $now,
        ])->all());
    }

    private function findQuotation(string $id): object
    {
        $quotation = DB::table('quotation as q')
            ->leftJoin('client as c', 'c.id', '=', 'q.clientId')
            ->leftJoin('user as u', 'u.id', '=', 'q.picUserId')
            ->select('q.*', 'c.name as legacyClientName', 'c.phone as legacyClientPhone', 'c.email as legacyClientEmail', 'c.address as legacyClientAddress', 'u.fullName as picName', 'u.phone as picPhone', 'u.email as picEmail')
            ->where('q.id', $id)->first();
        abort_unless($quotation, 404);

        $quotation->clientName = $quotation->clientName ?: $quotation->legacyClientName;
        $quotation->clientPhone = $quotation->clientPhone ?: $quotation->legacyClientPhone;
        $quotation->clientEmail = $quotation->clientEmail ?: $quotation->legacyClientEmail;
        $quotation->clientAddress = $quotation->clientAddress ?: $quotation->legacyClientAddress;

        return $quotation;
    }
}
