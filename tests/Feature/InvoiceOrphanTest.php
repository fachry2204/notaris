<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class InvoiceOrphanTest extends TestCase
{
    public function test_invoice_without_source_document_opens_detail_and_edit_returns_404_not_server_error(): void
    {
        DB::beginTransaction();
        try {
            $invoice = DB::table('invoice')->first();
            if (! $invoice) {
                $this->markTestSkipped('Tidak ada data invoice uji.');
            }
            DB::table('invoice')->where('id', $invoice->id)->update([
                'quotationId' => null,
                'badanHukumId' => null,
                'nonBadanHukumId' => null,
                'ppatId' => null,
            ]);

            $session = ['auth_user' => ['id' => 'orphan-admin', 'role' => 'ADMINISTRATOR', 'source' => 'admin', 'fullName' => 'Admin']];
            $this->withSession($session)->get('/dashboard/invoice/'.$invoice->id)->assertOk(); // detail tetap terbuka untuk melihat pembayaran
            $this->withSession($session)->get('/dashboard/invoice/'.$invoice->id.'/edit')->assertNotFound(); // edit butuh sumber
        } finally {
            DB::rollBack();
        }
    }
}
