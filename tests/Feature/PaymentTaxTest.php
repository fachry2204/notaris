<?php

namespace Tests\Feature;

use App\Services\TrashService;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PaymentTaxTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        DB::beginTransaction();
        DB::table('user')->insert(['id' => 'tx-pic', 'username' => 'tx-pic', 'email' => 'tx-pic@example.invalid', 'fullName' => 'PIC Pajak', 'passwordHash' => 'unused', 'role' => 'STAFFADMIN', 'isActive' => 1, 'createdAt' => now(), 'updatedAt' => now()]);
        DB::table('quotation')->insert(['id' => 'tx-q', 'quotationNumber' => 'TX/Q/1', 'picUserId' => 'tx-pic', 'subject' => 'Pajak', 'quotationDate' => '2026-12-01', 'status' => 'Invoice Terbuat', 'grandTotal' => 5000000, 'createdAt' => now(), 'updatedAt' => now()]);
        DB::table('invoice')->insert(['id' => 'tx-inv', 'invoiceNumber' => 'TX/INV/1', 'quotationId' => 'tx-q', 'amount' => 5000000, 'status' => 'Belum Bayar', 'date' => '2026-12-01', 'createdAt' => now(), 'updatedAt' => now()]);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    private function pay(array $extra, int $amount = 1000000)
    {
        $admin = ['auth_user' => ['id' => 'tx-admin', 'role' => 'ADMINISTRATOR', 'source' => 'admin', 'fullName' => 'Admin Pajak']];

        return $this->withSession($admin)->post('/dashboard/invoice/tx-inv/payment', ['amount' => $amount, 'date' => '2026-12-05', 'paymentMethod' => 'Cash', ...$extra]);
    }

    public function test_tax_percent_or_rupiah_is_recorded_as_tax_expense_without_reducing_the_payment(): void
    {
        $this->pay(['taxType' => 'percent', 'taxValue' => 2.5])->assertSessionHasNoErrors();
        $this->pay(['taxType' => 'rupiah', 'taxValue' => 15000], 500000)->assertSessionHasNoErrors();
        $this->pay([], 200000)->assertSessionHasNoErrors();

        $this->assertEquals([25000, 15000], DB::table('expense')->where('category', 'Pajak')->pluck('amount')->map(fn ($v) => (float) $v)->sortDesc()->values()->all());
        $this->assertEquals(1700000, DB::table('financerecord')->where('invoiceId', 'tx-inv')->sum('amount'));
        $this->assertSame(3, DB::table('financerecord')->where('invoiceId', 'tx-inv')->count());
        $this->assertSame(2, DB::table('expense')->whereNotNull('paymentId')->count());
    }

    public function test_tax_must_be_smaller_than_the_payment(): void
    {
        $this->pay(['taxType' => 'rupiah', 'taxValue' => 1000000])->assertSessionHasErrors('taxValue');
        $this->assertSame(0, DB::table('financerecord')->where('invoiceId', 'tx-inv')->count());
    }

    public function test_tax_expense_travels_with_payment_when_quotation_is_trashed_and_restored(): void
    {
        $this->pay(['taxType' => 'percent', 'taxValue' => 10])->assertSessionHasNoErrors();
        $trash = app(TrashService::class)->move('quotation', 'tx-q');

        $this->assertSame(0, DB::table('expense')->where('category', 'Pajak')->count());
        $this->assertSame(0, DB::table('financerecord')->where('invoiceId', 'tx-inv')->count());

        app(TrashService::class)->restore($trash);
        $this->assertEquals(100000, DB::table('expense')->where('category', 'Pajak')->value('amount'));
        $this->assertSame(1, DB::table('financerecord')->where('invoiceId', 'tx-inv')->count());
    }
}
