<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class InvoiceWorkStatusTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        DB::beginTransaction();
        DB::table('invoice')->insert(['id' => 'ws-inv', 'invoiceNumber' => 'WS/INV/1', 'amount' => 1000, 'status' => 'Belum Bayar', 'date' => '2026-12-05', 'createdAt' => now(), 'updatedAt' => now()]);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    private function admin(): array
    {
        return ['auth_user' => ['id' => 'ws-admin', 'role' => 'ADMINISTRATOR', 'source' => 'admin', 'fullName' => 'Admin Status']];
    }

    public function test_new_invoices_default_to_on_progress(): void
    {
        $this->assertSame('On Progress', DB::table('invoice')->where('id', 'ws-inv')->value('workStatus'));
    }

    public function test_status_change_requires_a_reason_and_is_recorded(): void
    {
        $this->withSession($this->admin())->postJson('/dashboard/invoice/ws-inv/work-status', ['workStatus' => 'Hold'])->assertStatus(422)->assertJsonValidationErrors('reason');
        $this->assertSame('On Progress', DB::table('invoice')->where('id', 'ws-inv')->value('workStatus'));

        $this->withSession($this->admin())->postJson('/dashboard/invoice/ws-inv/work-status', ['workStatus' => 'Hold', 'reason' => 'Menunggu berkas dari BPN'])->assertSessionHasNoErrors();
        $this->assertSame('Hold', DB::table('invoice')->where('id', 'ws-inv')->value('workStatus'));
        $history = DB::table('document_edit_history')->where('document_type', 'invoice')->where('document_id', 'ws-inv')->first();
        $this->assertNotNull($history);
        $this->assertStringContainsString('Menunggu berkas dari BPN', (string) $history->changes);
        $this->assertStringContainsString('On Progress', (string) $history->changes);
    }

    public function test_only_known_statuses_are_accepted(): void
    {
        $this->withSession($this->admin())->postJson('/dashboard/invoice/ws-inv/work-status', ['workStatus' => 'Selesai', 'reason' => 'Uji'])->assertStatus(422)->assertJsonValidationErrors('workStatus');
        $this->withSession($this->admin())->postJson('/dashboard/invoice/ws-inv/work-status', ['workStatus' => 'On Proses', 'reason' => 'Uji'])->assertStatus(422)->assertJsonValidationErrors('workStatus');
    }
}
