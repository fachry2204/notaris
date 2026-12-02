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
        $this->withSession($this->admin())->delete('/dashboard/invoice/ret-inv')->assertRedirect();
        $this->assertSame('Diterbitkan', DB::table('quotation')->where('id', 'ret-q')->value('status'));
        $this->assertSame(0, DB::table('invoice')->where('id', 'ret-inv')->count());
        $this->assertSame(1, DB::table('trash_items')->where('source_table', 'invoice')->where('source_id', 'ret-inv')->count());
    }
}
