<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DocumentLineBreaksTest extends TestCase
{
    use DatabaseTransactions;

    public function test_line_breaks_and_blank_lines_survive_save_edit_and_print_for_quotation_and_invoice(): void
    {
        config(['app.url' => 'http://localhost']);
        url()->forceRootUrl('http://localhost');
        DB::table('user')->insert(['id' => 'multiline-test-user', 'username' => 'multiline-test-user', 'email' => 'multiline@example.invalid', 'fullName' => 'Pengujian Baris Dokumen', 'passwordHash' => 'unused', 'role' => 'STAFFADMIN', 'isActive' => true, 'createdAt' => now(), 'updatedAt' => now()]);
        $actor = ['auth_user' => ['id' => 'multiline-test-user', 'role' => 'STAFFADMIN', 'source' => 'user', 'fullName' => 'Pengujian Baris Dokumen']];
        $terms = "Syarat pertama.\nSyarat kedua.\n\n  Syarat dengan indentasi.";
        $notes = "Catatan pertama.\n\nCatatan berikutnya.\nTeks <b>tetap teks biasa</b>.";
        $item = ['description' => 'Layanan uji', 'quantity' => 1, 'unit' => 'item', 'unitPrice' => 10000];
        $data = ['clientMode' => 'new', 'clientName' => 'Client Uji Baris', 'picUserId' => 'multiline-test-user', 'subject' => 'Uji baris baru dokumen', 'quotationDate' => '2026-11-27', 'status' => 'Draft', 'terms' => $terms, 'notes' => $notes, 'items' => [$item]];
        $this->withSession($actor)->post('/dashboard/quotation', $data)->assertSessionHasNoErrors();
        $id = DB::table('quotation')->where('subject', $data['subject'])->value('id');
        $this->assertDatabaseHas('quotation', ['id' => $id, 'terms' => $terms, 'notes' => $notes]);
        $data['terms'] = $terms."\nBaris syarat tambahan.";
        $data['notes'] = $notes."\n\nCatatan tambahan.";
        $this->withSession($actor)->put('/dashboard/quotation/'.$id, [...$data, 'editReason' => 'Pengujian pemisah baris'])->assertSessionHasNoErrors();
        foreach (['/dashboard/quotation/'.$id, '/dashboard/quotation/'.$id.'/edit', '/print/quotation/'.$id] as $path) {
            $this->withSession($actor)->get($path)->assertInertia(fn ($page) => $page->where('quotation.terms', $data['terms'])->where('quotation.notes', $data['notes']));
        }
        DB::table('invoice')->insert(['id' => 'multiline-test-invoice', 'invoiceNumber' => 'INV/UJI/MULTILINE', 'quotationId' => $id, 'amount' => 10000, 'description' => $terms, 'status' => 'Belum Bayar', 'date' => '2026-11-27', 'createdAt' => now(), 'updatedAt' => now()]);
        $invoiceText = "Syarat Invoice pertama.\nSyarat Invoice kedua.\n\nBaris setelah jeda.";
        $this->withSession($actor)->put('/dashboard/invoice/multiline-test-invoice', ['editReason' => 'Pengujian baris Invoice', 'status' => 'Belum Bayar', 'date' => '2026-11-27', 'description' => $invoiceText, 'items' => [$item]])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('invoice', ['id' => 'multiline-test-invoice', 'description' => $invoiceText]);
        foreach (['/dashboard/invoice/multiline-test-invoice', '/dashboard/invoice/multiline-test-invoice/edit'] as $path) {
            $this->withSession($actor)->get($path)->assertInertia(fn ($page) => $page
                ->where('invoice.description', $invoiceText)
                ->where(str_ends_with($path, '/edit') ? 'sourceQuotation.notes' : 'job.notes', $data['notes']));
        }
        $this->withSession($actor)->get('/print/invoice/multiline-test-invoice')->assertInertia(fn ($page) => $page->where('terms', $invoiceText)->where('job.notes', $data['notes']));
    }
}
