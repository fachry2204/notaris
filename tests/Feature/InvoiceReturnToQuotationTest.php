<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class InvoiceReturnToQuotationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        DB::beginTransaction();
        DB::table('user')->insert(['id' => 'ret-pic', 'username' => 'ret-pic', 'email' => 'ret-pic@example.invalid', 'fullName' => 'PIC Retur', 'passwordHash' => 'unused', 'role' => 'STAFFADMIN', 'isActive' => 1, 'createdAt' => now(), 'updatedAt' => now()]);
        DB::table('quotation')->insert(['id' => 'ret-q', 'quotationNumber' => 'RET/Q/1', 'picUserId' => 'ret-pic', 'subject' => 'Retur', 'quotationDate' => '2026-12-01', 'status' => 'Invoice Terbuat']);
        DB::table('invoice')->insert(['id' => 'ret-inv', 'invoiceNumber' => 'RET/INV/1', 'quotationId' => 'ret-q', 'amount' => 1000, 'status' => 'Belum Bayar', 'date' => '2026-12-01', 'createdAt' => now(), 'updatedAt' => now()]);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    private function admin(): array
    {
        return ['auth_user' => ['id' => 'ret-admin', 'role' => 'ADMINISTRATOR', 'source' => 'admin', 'fullName' => 'Admin Retur']];
    }

    public function test_returning_an_unpaid_invoice_restores_the_quotation(): void
    {
        $this->withSession($this->admin())->deleteJson('/dashboard/invoice/ret-inv', ['reason' => 'Salah nominal'])->assertRedirect();
        $this->assertSame('Diterbitkan', DB::table('quotation')->where('id', 'ret-q')->value('status'));
        $this->assertSame(0, DB::table('invoice')->where('id', 'ret-inv')->count());
        $history = DB::table('document_edit_history')->where('document_type', 'invoice')->where('document_id', 'ret-inv')->first();
        $this->assertNotNull($history);
        $this->assertStringContainsString('Salah nominal', (string) $history->changes);
        $this->assertSame(1, DB::table('trash_items')->where('source_table', 'invoice')->where('source_id', 'ret-inv')->count());
    }

    public function test_return_without_reason_is_rejected(): void
    {
        $this->withSession($this->admin())->deleteJson('/dashboard/invoice/ret-inv', [])->assertStatus(422)->assertJsonValidationErrors('reason');
        $this->assertSame(1, DB::table('invoice')->where('id', 'ret-inv')->count());
        $this->assertSame('Invoice Terbuat', DB::table('quotation')->where('id', 'ret-q')->value('status'));
    }

    public function test_paid_invoice_with_a_second_payment_cannot_be_returned(): void
    {
        DB::table('invoice')->where('id', 'ret-inv')->update(['status' => 'Lunas']);
        DB::table('financerecord')->insert([
            ['id' => 'ret-fin-1', 'invoiceId' => 'ret-inv', 'type' => 'INCOME', 'amount' => 500, 'paymentMethod' => 'Cash', 'description' => 'DP', 'date' => '2026-12-01', 'createdAt' => now()],
            ['id' => 'ret-fin-2', 'invoiceId' => 'ret-inv', 'type' => 'INCOME', 'amount' => 500, 'paymentMethod' => 'Transfer', 'description' => 'Pelunasan', 'date' => '2026-12-02', 'createdAt' => now()],
        ]);
        $this->withSession($this->admin())->deleteJson('/dashboard/invoice/ret-inv', ['reason' => 'Uji lunas'])->assertStatus(422)->assertJsonValidationErrors('invoice');
        $this->assertSame(1, DB::table('invoice')->where('id', 'ret-inv')->count());
        $this->assertSame('Invoice Terbuat', DB::table('quotation')->where('id', 'ret-q')->value('status'));
    }

    public function test_invoice_with_only_a_down_payment_can_still_be_returned(): void
    {
        DB::table('financerecord')->insert(['id' => 'ret-dp', 'invoiceId' => 'ret-inv', 'type' => 'INCOME', 'amount' => 500, 'paymentMethod' => 'Cash', 'description' => 'DP', 'date' => '2026-12-01', 'createdAt' => now()]);
        $this->withSession($this->admin())->deleteJson('/dashboard/invoice/ret-inv', ['reason' => 'Uji DP'])->assertRedirect();
        $this->assertSame('Diterbitkan', DB::table('quotation')->where('id', 'ret-q')->value('status'));
    }
}
