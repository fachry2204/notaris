<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class InvoiceDiscountTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        DB::beginTransaction();
        DB::table('user')->insert(['id' => 'inv-disc-pic', 'username' => 'inv-disc-pic', 'email' => 'inv-disc-pic@example.invalid', 'fullName' => 'PIC Diskon', 'passwordHash' => 'unused', 'role' => 'STAFFADMIN', 'isActive' => 1, 'createdAt' => now(), 'updatedAt' => now()]);
        DB::table('quotation')->insert(['id' => 'inv-disc-q', 'quotationNumber' => 'INV/DISC/Q', 'picUserId' => 'inv-disc-pic', 'subject' => 'Akta Waris', 'quotationDate' => '2026-12-01', 'status' => 'Diterbitkan', 'subtotal' => 6000000, 'discount' => 1050000, 'taxPercent' => 10, 'taxAmount' => 495000, 'grandTotal' => 5445000]);
        DB::table('quotation_item')->insert(['id' => 'inv-disc-qi', 'quotationId' => 'inv-disc-q', 'description' => 'Akta Waris', 'quantity' => 1, 'unit' => 'item', 'unitPrice' => 6000000, 'total' => 6000000, 'sortOrder' => 1]);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    private function admin(): array
    {
        return ['auth_user' => ['id' => 'inv-disc-admin', 'role' => 'ADMINISTRATOR', 'source' => 'admin', 'fullName' => 'Admin Diskon']];
    }

    private function payload(array $extra = []): array
    {
        return ['quotationId' => 'inv-disc-q', 'date' => '2026-12-02', 'items' => [['description' => 'Akta Waris', 'quantity' => 1, 'unit' => 'item', 'unitPrice' => 6000000]], ...$extra];
    }

    public function test_invoice_form_from_quotation_carries_discount_and_tax(): void
    {
        $this->withSession($this->admin())->get('/dashboard/invoice/new?quotation=inv-disc-q')
            ->assertInertia(fn (Assert $page) => $page->where('sourceQuotation.discount', '1050000.00')->where('sourceQuotation.taxPercent', '10.0000'));
    }

    public function test_invoice_total_is_subtotal_minus_discount_plus_tax(): void
    {
        $this->withSession($this->admin())->post('/dashboard/invoice', $this->payload(['discount' => 1050000, 'taxPercent' => 10]))->assertSessionHasNoErrors();
        $invoice = DB::table('invoice')->where('quotationId', 'inv-disc-q')->first();
        $this->assertEquals(6000000, $invoice->subtotal);
        $this->assertEquals(1050000, $invoice->discount);
        $this->assertEquals(10, $invoice->taxPercent);
        $this->assertEquals(495000, $invoice->taxAmount);
        $this->assertEquals(5445000, $invoice->amount);
    }

    public function test_tax_can_be_entered_as_a_rupiah_amount_and_the_percent_is_derived(): void
    {
        $this->withSession($this->admin())->post('/dashboard/invoice', $this->payload(['discount' => 1000000, 'taxAmount' => 550000]))->assertSessionHasNoErrors();
        $invoice = DB::table('invoice')->where('quotationId', 'inv-disc-q')->first();
        $this->assertEquals(550000, $invoice->taxAmount);
        $this->assertEquals(11, $invoice->taxPercent);   // 550.000 dari 5.000.000
        $this->assertEquals(5550000, $invoice->amount);
    }

    public function test_discount_as_percent_and_tax_percent_with_four_decimals(): void
    {
        $this->withSession($this->admin())->post('/dashboard/invoice', $this->payload(['discountPercent' => 12.5, 'taxPercent' => 7.5555]))->assertSessionHasNoErrors();
        $invoice = DB::table('invoice')->where('quotationId', 'inv-disc-q')->first();
        $this->assertEquals(750000, $invoice->discount);          // 12,5% dari 6.000.000
        $this->assertEquals(7.5555, (float) $invoice->taxPercent); // 4 desimal tersimpan utuh
        $this->assertEquals(396663.75, (float) $invoice->taxAmount);
        $this->assertEquals(5646663.75, (float) $invoice->amount);
    }

    public function test_a_quotation_cannot_get_a_second_invoice(): void
    {
        $this->withSession($this->admin())->post('/dashboard/invoice', $this->payload())->assertSessionHasNoErrors();
        $this->withSession($this->admin())->post('/dashboard/invoice', $this->payload())->assertSessionHasErrors('quotationId');
        $this->assertSame(1, DB::table('invoice')->where('quotationId', 'inv-disc-q')->count());
    }

    public function test_rupiah_tax_cannot_exceed_the_taxable_amount(): void
    {
        $this->withSession($this->admin())->post('/dashboard/invoice', $this->payload(['taxAmount' => 99000000]))->assertSessionHasNoErrors();
        $invoice = DB::table('invoice')->where('quotationId', 'inv-disc-q')->first();
        $this->assertEquals(6000000, $invoice->taxAmount);
        $this->assertEquals(100, $invoice->taxPercent);
    }

    public function test_discount_cannot_exceed_subtotal_and_down_payment_is_checked_against_the_discounted_total(): void
    {
        $this->withSession($this->admin())->post('/dashboard/invoice', $this->payload(['discount' => 9000000]))->assertSessionHasNoErrors();
        $invoice = DB::table('invoice')->where('quotationId', 'inv-disc-q')->first();
        $this->assertEquals(6000000, $invoice->discount);
        $this->assertEquals(0, $invoice->amount);
    }

    public function test_dp_above_discounted_total_is_rejected(): void
    {
        $this->withSession($this->admin())->post('/dashboard/invoice', $this->payload(['discount' => 1050000, 'dpAmount' => 5000000, 'paymentMethod' => 'Cash']))->assertSessionHasErrors('dpAmount');
        $this->assertSame(0, DB::table('invoice')->where('quotationId', 'inv-disc-q')->count());
    }

    public function test_editing_an_invoice_recalculates_the_total_and_print_exposes_the_breakdown(): void
    {
        $this->withSession($this->admin())->post('/dashboard/invoice', $this->payload())->assertSessionHasNoErrors();
        $id = DB::table('invoice')->where('quotationId', 'inv-disc-q')->value('id');
        $this->assertEquals(6000000, DB::table('invoice')->where('id', $id)->value('amount'));

        $this->withSession($this->admin())->put('/dashboard/invoice/'.$id, ['editReason' => 'Tambah diskon', 'status' => 'Belum Bayar', 'date' => '2026-12-02', 'discount' => 1000000, 'taxPercent' => 0, 'items' => $this->payload()['items']])->assertSessionHasNoErrors();
        $this->assertEquals(5000000, DB::table('invoice')->where('id', $id)->value('amount'));
        $this->withSession($this->admin())->get('/print/invoice/'.$id)
            ->assertInertia(fn (Assert $page) => $page->where('invoice.discount', '1000000.00')->where('invoice.subtotal', '6000000.00')->where('invoice.amount', '5000000.00'));
    }
}
