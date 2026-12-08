<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class InvoiceCancelTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        DB::beginTransaction();
        DB::table('user')->insert(['id' => 'cx-pic', 'username' => 'cx-pic', 'email' => 'cx-pic@example.invalid', 'fullName' => 'PIC Batal', 'passwordHash' => 'unused', 'role' => 'STAFFADMIN', 'isActive' => 1, 'createdAt' => now(), 'updatedAt' => now()]);
        DB::table('quotation')->insert(['id' => 'cx-q', 'quotationNumber' => 'CX/Q/1', 'picUserId' => 'cx-pic', 'subject' => 'Batal', 'quotationDate' => '2026-12-01', 'status' => 'Invoice Terbuat', 'grandTotal' => 2000000, 'createdAt' => now(), 'updatedAt' => now()]);
        DB::table('invoice')->insert(['id' => 'cx-inv', 'invoiceNumber' => 'CX/INV/1', 'quotationId' => 'cx-q', 'amount' => 2000000, 'status' => 'DP Bayar', 'date' => '2026-12-01', 'createdAt' => now(), 'updatedAt' => now()]);
        DB::table('financerecord')->insert([
            ['id' => 'cx-fin-1', 'invoiceId' => 'cx-inv', 'type' => 'INCOME', 'amount' => 1000000, 'paymentMethod' => 'Cash', 'description' => 'DP', 'date' => '2026-12-01', 'createdAt' => now()],
            ['id' => 'cx-fin-2', 'invoiceId' => 'cx-inv', 'type' => 'INCOME', 'amount' => 500000, 'paymentMethod' => 'Transfer', 'description' => 'Pembayaran kedua', 'date' => '2026-12-02', 'createdAt' => now()],
        ]);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    private function admin(): array
    {
        return ['auth_user' => ['id' => 'cx-admin', 'role' => 'ADMINISTRATOR', 'source' => 'admin', 'fullName' => 'Admin Batal']];
    }

    public function test_cancel_refunds_paid_minus_penalty_and_cancels_quotation(): void
    {
        $this->withSession($this->admin())->post('/dashboard/invoice/cx-inv/cancel', ['cancelReason' => 'Client membatalkan', 'penaltyAmount' => 300000])->assertSessionHasNoErrors();

        $invoice = DB::table('invoice')->where('id', 'cx-inv')->first();
        $this->assertSame('Dibatalkan', $invoice->status);
        $this->assertEquals(300000, $invoice->penaltyAmount);
        $this->assertEquals(1200000, $invoice->refundAmount);
        $this->assertSame('Dibatalkan', DB::table('quotation')->where('id', 'cx-q')->value('status'));

        $refund = DB::table('expense')->where('description', 'like', '%CX/INV/1%')->first();
        $this->assertNotNull($refund);
        $this->assertEquals(1200000, $refund->amount);
        $this->assertStringContainsString('Client membatalkan', $refund->description);

        $penalty = DB::table('financerecord')->where('type', 'INCOME')->whereNull('invoiceId')->where('description', 'like', '%CX/INV/1%')->first();
        $this->assertNotNull($penalty);
        $this->assertEquals(300000, $penalty->amount);
        $this->assertStringContainsString('Biaya Pinalti', $penalty->description);
        $this->assertStringContainsString('Rp 300.000', $penalty->description);

        $invoiceHistory = DB::table('document_edit_history')->where('document_type', 'invoice')->where('document_id', 'cx-inv')->first();
        $this->assertNotNull($invoiceHistory);
        $this->assertStringContainsString('Client membatalkan', $invoiceHistory->reason);
        $quotationHistory = DB::table('document_edit_history')->where('document_type', 'quotation')->where('document_id', 'cx-q')->first();
        $this->assertNotNull($quotationHistory);
        $this->assertStringContainsString('CX/INV/1', $quotationHistory->reason);
    }

    public function test_penalty_cannot_exceed_paid_amount(): void
    {
        $this->withSession($this->admin())->post('/dashboard/invoice/cx-inv/cancel', ['cancelReason' => 'Uji', 'penaltyAmount' => 2000000])->assertSessionHasErrors('penaltyAmount');
        $this->assertSame('DP Bayar', DB::table('invoice')->where('id', 'cx-inv')->value('status'));
    }

    public function test_quotation_with_invoice_cannot_be_cancelled_from_quotation(): void
    {
        DB::table('quotation_publications')->insert(['id' => 'cx-pub', 'quotationId' => 'cx-q', 'publishedAt' => now(), 'createdAt' => now(), 'updatedAt' => now()]);
        $this->withSession($this->admin())->post('/dashboard/quotation/cx-q/cancel', ['cancellationReason' => 'Uji batal'])->assertSessionHasErrors('cancelQuotation');
        $this->assertSame('Invoice Terbuat', DB::table('quotation')->where('id', 'cx-q')->value('status'));
    }

    public function test_cancelled_invoice_rejects_payments(): void
    {
        $this->withSession($this->admin())->post('/dashboard/invoice/cx-inv/cancel', ['cancelReason' => 'Uji', 'penaltyAmount' => 0])->assertSessionHasNoErrors();
        $this->withSession($this->admin())->post('/dashboard/invoice/cx-inv/payment', ['amount' => 1000, 'date' => '2026-12-07', 'paymentMethod' => 'Cash'])->assertStatus(422);
    }

    public function test_cancelled_quotation_can_be_deleted_together_with_its_cancelled_invoice(): void
    {
        DB::table('quotation_publications')->insert(['id' => 'cx-pub-del', 'quotationId' => 'cx-q', 'publishedAt' => now(), 'createdAt' => now(), 'updatedAt' => now()]);
        $this->withSession($this->admin())->post('/dashboard/invoice/cx-inv/cancel', ['cancelReason' => 'Uji hapus', 'penaltyAmount' => 0])->assertSessionHasNoErrors();
        $this->withSession($this->admin())->delete('/dashboard/quotation/cx-q')->assertRedirect();
        $this->assertSame(0, DB::table('quotation')->where('id', 'cx-q')->count());
        $this->assertSame(0, DB::table('invoice')->where('id', 'cx-inv')->count());
        $this->assertGreaterThan(0, DB::table('trash_items')->where('source_table', 'quotation')->where('source_id', 'cx-q')->count());
    }

    public function test_quotation_with_active_invoice_cannot_be_deleted(): void
    {
        $this->withSession($this->admin())->delete('/dashboard/quotation/cx-q')->assertSessionHasErrors('delete');
        $this->assertSame(1, DB::table('quotation')->where('id', 'cx-q')->count());
    }

    public function test_cancelled_invoice_can_be_deleted_without_reason_and_keeps_quotation_cancelled(): void
    {
        $this->withSession($this->admin())->post('/dashboard/invoice/cx-inv/cancel', ['cancelReason' => 'Uji', 'penaltyAmount' => 0])->assertSessionHasNoErrors();
        $this->withSession($this->admin())->deleteJson('/dashboard/invoice/cx-inv', [])->assertRedirect();
        $this->assertSame(0, DB::table('invoice')->where('id', 'cx-inv')->count());
        $this->assertSame('Dibatalkan', DB::table('quotation')->where('id', 'cx-q')->value('status'));
    }

    public function test_draft_quotation_can_be_cancelled_with_reason(): void
    {
        DB::table('quotation')->insert(['id' => 'cx-draft', 'quotationNumber' => 'CX/DRAFT', 'picUserId' => 'cx-pic', 'subject' => 'Draft', 'quotationDate' => '2026-12-08', 'status' => 'Draft', 'createdAt' => now(), 'updatedAt' => now()]);
        $this->withSession($this->admin())->post('/dashboard/quotation/cx-draft/cancel', ['cancellationReason' => 'Batal dari draft'])->assertSessionHasNoErrors();
        $this->assertSame('Dibatalkan', DB::table('quotation')->where('id', 'cx-draft')->value('status'));
    }
}
