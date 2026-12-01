<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class InvoiceOrphanTest extends TestCase
{
    public function test_invoice_without_source_document_returns_404_instead_of_server_error(): void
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

            $this->withSession(['auth_user' => ['id' => 'orphan-admin', 'role' => 'ADMINISTRATOR', 'source' => 'admin', 'fullName' => 'Admin']])
                ->get('/dashboard/invoice/'.$invoice->id)
                ->assertNotFound();
        } finally {
            DB::rollBack();
        }
    }
}
