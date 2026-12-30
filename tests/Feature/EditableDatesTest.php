<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class EditableDatesTest extends TestCase
{
    use DatabaseTransactions;

    private function admin(): array
    {
        return ['auth_user' => ['id' => 'ed-admin', 'role' => 'ADMINISTRATOR', 'source' => 'admin', 'fullName' => 'Admin Tanggal']];
    }

    private function items(): array
    {
        return [['description' => 'Jasa', 'quantity' => 1, 'unit' => 'item', 'unitPrice' => 1000000]];
    }

    private function invoice(string $id = 'ed-inv'): void
    {
        DB::table('invoice')->insert(['id' => $id, 'invoiceNumber' => 'ED/'.$id, 'amount' => 1000000, 'subtotal' => 1000000, 'status' => 'DP Bayar', 'date' => '2026-12-01', 'dueDate' => '2026-12-10', 'createdAt' => now(), 'updatedAt' => now()]);
        DB::table('invoice_item')->insert(['id' => $id.'-i', 'invoiceId' => $id, 'description' => 'Jasa', 'quantity' => 1, 'unit' => 'item', 'unitPrice' => 1000000, 'total' => 1000000, 'sortOrder' => 1]);
    }

    public function test_invoice_date_and_due_date_can_be_edited(): void
    {
        $this->invoice();
        $this->withSession($this->admin())->put('/dashboard/invoice/ed-inv', ['editReason' => 'Salah tanggal', 'status' => 'DP Bayar', 'date' => '2026-11-05', 'dueDate' => '2026-11-20', 'items' => $this->items()])->assertSessionHasNoErrors();
        $row = DB::table('invoice')->where('id', 'ed-inv')->first();
        $this->assertSame('2026-11-05', substr((string) $row->date, 0, 10));
        $this->assertSame('2026-11-20', substr((string) $row->dueDate, 0, 10));
    }

    public function test_quotation_dates_can_be_edited(): void
    {
        DB::table('user')->insert(['id' => 'ed-pic', 'username' => 'ed-pic', 'email' => 'ed@example.invalid', 'fullName' => 'PIC', 'passwordHash' => 'x', 'role' => 'STAFFADMIN', 'isActive' => true, 'updatedAt' => now()]);
        DB::table('quotation')->insert(['id' => 'ed-q', 'quotationNumber' => 'ED/Q', 'clientName' => 'Klien', 'picUserId' => 'ed-pic', 'subject' => 'Akta', 'quotationDate' => '2026-12-01', 'validUntil' => '2026-12-15', 'status' => 'Draft', 'subtotal' => 1000000, 'grandTotal' => 1000000, 'createdAt' => now(), 'updatedAt' => now()]);
        DB::table('quotation_item')->insert(['id' => 'ed-qi', 'quotationId' => 'ed-q', 'description' => 'Jasa', 'quantity' => 1, 'unit' => 'item', 'unitPrice' => 1000000, 'total' => 1000000, 'sortOrder' => 1]);
        $this->withSession($this->admin())->put('/dashboard/quotation/ed-q', ['editReason' => 'Ubah tanggal', 'clientMode' => 'new', 'clientName' => 'Klien', 'picUserId' => 'ed-pic', 'subject' => 'Akta', 'quotationDate' => '2026-11-03', 'validUntil' => '2026-11-30', 'status' => 'Draft', 'items' => $this->items()])->assertSessionHasNoErrors();
        $row = DB::table('quotation')->where('id', 'ed-q')->first();
        $this->assertSame('2026-11-03', substr((string) $row->quotationDate, 0, 10));
        $this->assertSame('2026-11-30', substr((string) $row->validUntil, 0, 10));
    }

    public function test_job_entry_date_can_be_edited_and_keeps_the_time(): void
    {
        DB::table('client')->insert(['id' => 'ed-client', 'name' => 'Klien', 'type' => 'individual', 'updatedAt' => now()]);
        DB::table('badan_hukum')->insert(['id' => 'ed-job', 'trackingCode' => 'ED/001', 'clientId' => 'ed-client', 'title' => 'Judul', 'type' => 'PT', 'pengurusanUntuk' => 'Pendirian', 'status' => 'PENDING', 'priority' => 'MEDIUM', 'createdAt' => '2026-12-01 09:30:00', 'updatedAt' => '2026-12-01 09:30:00']);
        $this->withSession($this->admin())->put('/dashboard/jobs/badan_hukum/ed-job', ['clientId' => 'ed-client', 'title' => 'Judul', 'type' => 'PT', 'pengurusanUntuk' => 'Pendirian', 'status' => 'PENDING', 'priority' => 'MEDIUM', 'tanggalMasuk' => '2026-11-10', 'employeeTasks' => [], 'founders' => [], 'description' => 'Ubah tanggal', 'loadedAt' => (string) DB::table('badan_hukum')->where('id', 'ed-job')->value('updatedAt')])->assertSessionHasNoErrors();
        $this->assertSame('2026-11-10 09:30:00', substr((string) DB::table('badan_hukum')->where('id', 'ed-job')->value('createdAt'), 0, 19));
    }

    public function test_payment_and_dp_date_can_be_edited_with_its_tax_expense(): void
    {
        $this->invoice('ed-pay');
        DB::table('financerecord')->insert(['id' => 'ed-fin', 'invoiceId' => 'ed-pay', 'type' => 'INCOME', 'amount' => 300000, 'paymentMethod' => 'Transfer', 'description' => 'Pembayaran DP', 'date' => '2026-12-01', 'createdAt' => now()]);
        DB::table('expense')->insert(['id' => 'ed-exp', 'category' => 'Pajak', 'amount' => 3000, 'description' => 'Pajak', 'expenseDate' => '2026-12-01', 'createdAt' => now(), 'paymentId' => 'ed-fin']);

        $this->withSession($this->admin())->post('/dashboard/invoice/ed-pay/payment/ed-fin', ['date' => '2026-11-28', 'reason' => 'Salah input'])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame('2026-11-28', substr((string) DB::table('financerecord')->where('id', 'ed-fin')->value('date'), 0, 10));
        $this->assertSame('2026-11-28', substr((string) DB::table('expense')->where('id', 'ed-exp')->value('expenseDate'), 0, 10));
        $this->assertSame(300000, (int) DB::table('financerecord')->where('id', 'ed-fin')->value('amount')); // nominal tidak berubah

        $this->withSession($this->admin())->post('/dashboard/invoice/ed-pay/payment/ed-fin', ['date' => 'bukan-tanggal', 'reason' => 'x'])->assertSessionHasErrors('date');
        $this->withSession(['auth_user' => ['id' => 'x', 'role' => 'SUPPORT_OFFICER', 'fullName' => 'S']])->post('/dashboard/invoice/ed-pay/payment/ed-fin', ['date' => '2026-11-01', 'reason' => 'x'])->assertForbidden();
    }

    public function test_dp_date_can_differ_from_invoice_date_at_creation(): void
    {
        DB::table('client')->insert(['id' => 'ed-client2', 'name' => 'Klien', 'type' => 'individual', 'updatedAt' => now()]);
        DB::table('badan_hukum')->insert(['id' => 'ed-job2', 'trackingCode' => 'ED/002', 'clientId' => 'ed-client2', 'title' => 'Judul', 'type' => 'PT', 'pengurusanUntuk' => 'Pendirian', 'status' => 'PENDING', 'priority' => 'MEDIUM', 'createdAt' => now(), 'updatedAt' => now()]);
        $this->withSession($this->admin())->post('/dashboard/invoice', ['jobId' => 'ed-job2', 'jobType' => 'badan_hukum', 'date' => '2026-12-05', 'dpAmount' => 200000, 'dpDate' => '2026-12-03', 'paymentMethod' => 'Cash', 'items' => $this->items()])->assertSessionHasNoErrors();
        $invoice = DB::table('invoice')->where('badanHukumId', 'ed-job2')->first();
        $this->assertSame('2026-12-03', substr((string) DB::table('financerecord')->where('invoiceId', $invoice->id)->value('date'), 0, 10));
    }

    public function test_payment_date_change_needs_a_reason_and_staff_admin_needs_a_pin(): void
    {
        $this->invoice('ed-pin');
        DB::table('financerecord')->insert(['id' => 'ed-fin2', 'invoiceId' => 'ed-pin', 'type' => 'INCOME', 'amount' => 100000, 'paymentMethod' => 'Cash', 'description' => 'Pembayaran', 'date' => '2026-12-01', 'createdAt' => now()]);
        DB::table('user')->insert(['id' => 'ed-pimp', 'username' => 'ed-pimp', 'email' => 'pimp@example.invalid', 'fullName' => 'Pimpinan', 'passwordHash' => 'x', 'role' => 'PIMPINAN', 'isActive' => true, 'deletePinHash' => \Illuminate\Support\Facades\Hash::make('123456'), 'updatedAt' => now()]);
        $staff = ['auth_user' => ['id' => 'ed-staff', 'source' => 'user', 'role' => 'STAFFADMIN', 'fullName' => 'Staf']];
        $url = '/dashboard/invoice/ed-pin/payment/ed-fin2';

        $this->withSession($this->admin())->post($url, ['date' => '2026-11-20'])->assertSessionHasErrors('reason'); // alasan wajib untuk semua
        $this->withSession($staff)->post($url, ['date' => '2026-11-20', 'reason' => 'Salah tanggal'])->assertSessionHasErrors('delete_pin');
        $this->withSession($staff)->withHeaders(['X-Delete-Pin' => '000000'])->post($url, ['date' => '2026-11-20', 'reason' => 'Salah tanggal'])->assertSessionHasErrors('delete_pin');
        $this->assertSame('2026-12-01', substr((string) DB::table('financerecord')->where('id', 'ed-fin2')->value('date'), 0, 10));

        $this->withSession($staff)->withHeaders(['X-Delete-Pin' => '123456'])->post($url, ['date' => '2026-11-20', 'reason' => 'Salah tanggal'])->assertSessionHasNoErrors();
        $this->assertSame('2026-11-20', substr((string) DB::table('financerecord')->where('id', 'ed-fin2')->value('date'), 0, 10));
        $this->assertStringContainsString('Salah tanggal', (string) DB::table('document_edit_history')->where('document_id', 'ed-pin')->orderByDesc('id')->value('reason'));
    }

    public function test_manual_finance_entries_can_be_edited_with_reason_but_auto_ones_cannot(): void
    {
        DB::table('financerecord')->insert(['id' => 'ed-inc', 'type' => 'INCOME', 'amount' => 500000, 'description' => 'Manual', 'date' => '2026-12-01', 'createdAt' => now()]);
        DB::table('expense')->insert(['id' => 'ed-ex', 'category' => 'ATK', 'amount' => 20000, 'description' => 'Kertas', 'expenseDate' => '2026-12-01', 'createdAt' => now()]);
        $this->invoice('ed-fi');
        DB::table('financerecord')->insert(['id' => 'ed-auto', 'invoiceId' => 'ed-fi', 'type' => 'INCOME', 'amount' => 1000, 'date' => '2026-12-01', 'createdAt' => now()]);

        $this->withSession($this->admin())->put('/dashboard/finance/income/ed-inc', ['amount' => 550000, 'date' => '2026-11-15', 'description' => 'Manual koreksi'])->assertSessionHasErrors('reason');
        $this->withSession($this->admin())->put('/dashboard/finance/income/ed-inc', ['amount' => 550000, 'date' => '2026-11-15', 'description' => 'Manual koreksi', 'reason' => 'Salah nominal'])->assertSessionHasNoErrors();
        $row = DB::table('financerecord')->where('id', 'ed-inc')->first();
        $this->assertSame(550000, (int) $row->amount);
        $this->assertSame('2026-11-15', substr((string) $row->date, 0, 10));

        $this->withSession($this->admin())->put('/dashboard/finance/expense/ed-ex', ['category' => 'ATK', 'amount' => 25000, 'expenseDate' => '2026-11-16', 'description' => 'Kertas', 'reason' => 'Salah tanggal'])->assertSessionHasNoErrors();
        $this->assertSame('2026-11-16', substr((string) DB::table('expense')->where('id', 'ed-ex')->value('expenseDate'), 0, 10));
        $this->assertStringContainsString('Salah tanggal', (string) DB::table('document_edit_history')->where('document_id', 'ed-ex')->value('reason'));

        $this->withSession($this->admin())->put('/dashboard/finance/income/ed-auto', ['amount' => 1, 'date' => '2026-11-01', 'reason' => 'x'])->assertStatus(422);
        $this->withSession(['auth_user' => ['id' => 's', 'role' => 'STAFFADMIN', 'fullName' => 'S']])->put('/dashboard/finance/income/ed-inc', ['amount' => 1, 'date' => '2026-11-01', 'reason' => 'x'])->assertForbidden();
    }

    public function test_invoice_without_a_source_document_still_opens_with_its_payments(): void
    {
        DB::table('invoice')->insert(['id' => 'ed-orphan', 'invoiceNumber' => 'ED/ORPHAN', 'amount' => 14000000, 'subtotal' => 14000000, 'status' => 'DP Bayar', 'date' => '2026-06-22', 'createdAt' => now(), 'updatedAt' => now()]);
        DB::table('financerecord')->insert(['id' => 'ed-orphan-pay', 'invoiceId' => 'ed-orphan', 'type' => 'INCOME', 'amount' => 7000000, 'paymentMethod' => 'Transfer', 'description' => 'DP', 'date' => '2026-06-22', 'createdAt' => now()]);

        $this->withSession($this->admin())->get('/dashboard/invoice/ed-orphan')->assertOk()
            ->assertInertia(fn ($page) => $page->where('sourceMissing', true)->where('job', null)->has('payments', 1));
    }

    public function test_payment_proofs_can_be_added_with_reason_and_removed_only_with_pin(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        $this->invoice('ed-prf');
        DB::table('financerecord')->insert(['id' => 'ed-prf-pay', 'invoiceId' => 'ed-prf', 'type' => 'INCOME', 'amount' => 100000, 'paymentMethod' => 'Transfer', 'description' => 'DP', 'date' => '2026-12-01', 'createdAt' => now()]);
        \Illuminate\Support\Facades\Storage::disk('local')->put('payment-proofs/salah.png', 'x');
        $wrong = DB::table('payment_proofs')->insertGetId(['payment_id' => 'ed-prf-pay', 'path' => 'payment-proofs/salah.png', 'original_name' => 'salah.png', 'created_at' => now()]);
        DB::table('user')->insert(['id' => 'ed-pimp2', 'username' => 'ed-pimp2', 'email' => 'pimp2@example.invalid', 'fullName' => 'Pimpinan', 'passwordHash' => 'x', 'role' => 'PIMPINAN', 'isActive' => true, 'deletePinHash' => \Illuminate\Support\Facades\Hash::make('123456'), 'createdAt' => now(), 'updatedAt' => now()]);
        $staff = ['auth_user' => ['id' => 'ed-staff2', 'source' => 'user', 'role' => 'STAFFADMIN', 'fullName' => 'Staf']];
        $url = '/dashboard/invoice/ed-prf/payment/ed-prf-pay';
        $img = fn ($n) => \Illuminate\Http\UploadedFile::fake()->image($n, 40, 40);

        $this->withSession($staff)->post($url, ['proofs' => [$img('benar.png')]])->assertSessionHasErrors('reason'); // alasan wajib
        $this->withSession($staff)->post($url, ['reason' => 'x'])->assertSessionHasErrors('reason'); // tanpa perubahan

        // Tambah gambar: cukup alasan, tanpa PIN.
        $this->withSession($staff)->post($url, ['reason' => 'Lupa upload', 'proofs' => [$img('benar.png')]])->assertSessionHasNoErrors();
        $this->assertSame(2, DB::table('payment_proofs')->where('payment_id', 'ed-prf-pay')->count());

        // Hapus: staf wajib PIN; PIN salah ditolak, berkas tetap ada.
        $this->withSession($staff)->post($url, ['reason' => 'Salah upload', 'remove' => [$wrong]])->assertSessionHasErrors('delete_pin');
        $this->withSession($staff)->withHeaders(['X-Delete-Pin' => '000000'])->post($url, ['reason' => 'Salah upload', 'remove' => [$wrong]])->assertSessionHasErrors('delete_pin');
        $this->assertTrue(DB::table('payment_proofs')->where('id', $wrong)->exists());

        $this->withSession($staff)->withHeaders(['X-Delete-Pin' => '123456'])->post($url, ['reason' => 'Salah upload', 'remove' => [$wrong]])->assertSessionHasNoErrors();
        $this->assertFalse(DB::table('payment_proofs')->where('id', $wrong)->exists());
        \Illuminate\Support\Facades\Storage::disk('local')->assertMissing('payment-proofs/salah.png');
        $this->assertSame(1, DB::table('payment_proofs')->where('payment_id', 'ed-prf-pay')->count());
        $this->assertStringContainsString('Salah upload', (string) DB::table('document_edit_history')->where('document_id', 'ed-prf')->orderByDesc('id')->value('reason'));

        // Bukti milik pembayaran lain tidak bisa dihapus lewat pembayaran ini.
        $other = DB::table('payment_proofs')->insertGetId(['payment_id' => 'tidak-ada', 'path' => 'payment-proofs/lain.png', 'original_name' => 'lain.png', 'created_at' => now()]);
        $this->withSession($this->admin())->post($url, ['reason' => 'Coba', 'remove' => [$other]])->assertStatus(422);
    }

    public function test_payment_amount_can_be_edited_with_reason_pin_and_recalculates_status_and_tax(): void
    {
        $this->invoice('ed-amt'); // tagihan Rp 1.000.000, status DP Bayar
        DB::table('financerecord')->insert(['id' => 'ed-amt-a', 'invoiceId' => 'ed-amt', 'type' => 'INCOME', 'amount' => 400000, 'paymentMethod' => 'Cash', 'description' => 'A', 'date' => '2026-12-01', 'createdAt' => now()]);
        DB::table('financerecord')->insert(['id' => 'ed-amt-b', 'invoiceId' => 'ed-amt', 'type' => 'INCOME', 'amount' => 100000, 'paymentMethod' => 'Cash', 'description' => 'B', 'date' => '2026-12-02', 'createdAt' => now()]);
        DB::table('expense')->insert(['id' => 'ed-amt-tax', 'category' => 'Pajak', 'amount' => 10000, 'description' => 'Pajak', 'expenseDate' => '2026-12-02', 'paymentId' => 'ed-amt-b', 'createdAt' => now()]);
        DB::table('user')->insert(['id' => 'ed-pimp3', 'username' => 'ed-pimp3', 'email' => 'pimp3@example.invalid', 'fullName' => 'Pimpinan', 'passwordHash' => 'x', 'role' => 'PIMPINAN', 'isActive' => true, 'deletePinHash' => \Illuminate\Support\Facades\Hash::make('123456'), 'createdAt' => now(), 'updatedAt' => now()]);
        $staff = ['auth_user' => ['id' => 'ed-staff3', 'source' => 'user', 'role' => 'STAFFADMIN', 'fullName' => 'Staf']];
        $url = '/dashboard/invoice/ed-amt/payment/ed-amt-b';

        $this->withSession($this->admin())->post($url, ['amount' => 200000])->assertSessionHasErrors('reason'); // alasan wajib
        $this->withSession($this->admin())->post($url, ['reason' => 'x'])->assertSessionHasErrors('reason'); // tidak ada perubahan
        $this->withSession($this->admin())->post($url, ['amount' => 700000, 'reason' => 'Salah ketik'])->assertSessionHasErrors('amount'); // 400rb + 700rb > 1jt
        $this->withSession($staff)->post($url, ['amount' => 200000, 'reason' => 'Salah ketik'])->assertSessionHasErrors('delete_pin');
        $this->assertSame(100000, (int) DB::table('financerecord')->where('id', 'ed-amt-b')->value('amount'));

        $this->withSession($staff)->withHeaders(['X-Delete-Pin' => '123456'])->post($url, ['amount' => 200000, 'reason' => 'Salah ketik'])->assertSessionHasNoErrors();
        $this->assertSame(200000, (int) DB::table('financerecord')->where('id', 'ed-amt-b')->value('amount'));
        $this->assertSame(20000, (int) DB::table('expense')->where('id', 'ed-amt-tax')->value('amount')); // pajak ikut proporsional
        $this->assertSame('DP Bayar', DB::table('invoice')->where('id', 'ed-amt')->value('status'));

        $this->withSession($this->admin())->post($url, ['amount' => 600000, 'reason' => 'Pelunasan'])->assertSessionHasNoErrors(); // 400rb + 600rb = lunas
        $this->assertSame('Lunas', DB::table('invoice')->where('id', 'ed-amt')->value('status'));
        $this->withSession($this->admin())->post($url, ['amount' => 100000, 'reason' => 'Koreksi turun'])->assertSessionHasNoErrors();
        $this->assertSame('DP Bayar', DB::table('invoice')->where('id', 'ed-amt')->value('status')); // status dihitung ulang
        $this->assertStringContainsString('Koreksi turun', (string) DB::table('document_edit_history')->where('document_id', 'ed-amt')->orderByDesc('id')->value('reason'));
    }
}
