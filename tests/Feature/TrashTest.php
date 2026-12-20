<?php

namespace Tests\Feature;

use App\Services\TrashService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TrashTest extends TestCase
{
    use DatabaseTransactions;
    private string $actorId;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.url' => 'http://localhost']);
        url()->forceRootUrl('http://localhost');
        $this->assertSame('notaris_test', DB::connection()->getDatabaseName());
        $this->actorId = 'trash-admin-'.Str::random(10);
        DB::table('user')->insert(['id' => $this->actorId, 'username' => $this->actorId, 'email' => $this->actorId.'@example.test', 'fullName' => 'Admin Uji Trash', 'passwordHash' => bcrypt('test-password'), 'role' => 'ADMINISTRATOR', 'isActive' => true, 'createdAt' => now(), 'updatedAt' => now()]);
        $this->withSession(['auth_user' => ['id' => $this->actorId, 'fullName' => 'Admin Pengujian Trash', 'role' => 'ADMINISTRATOR', 'source' => 'user']]);
    }

    private function client(): string
    {
        $id = 'trash-client-'.Str::random(10);
        DB::table('client')->insert(['id' => $id, 'name' => 'Client Uji Trash', 'type' => 'individual', 'createdAt' => now(), 'updatedAt' => now()]);
        return $id;
    }

    private function quotation(?string $client = null): string
    {
        $id = 'trash-quo-'.Str::random(10);
        DB::table('quotation')->insert(['id' => $id, 'quotationNumber' => 'QUO/TRASH/'.Str::random(10), 'clientId' => $client, 'clientName' => 'Client Uji Trash', 'picUserId' => 'trash-test-admin', 'subject' => 'Quotation Uji Trash', 'quotationDate' => today(), 'status' => 'Draft', 'subtotal' => 100000, 'grandTotal' => 100000, 'createdAt' => now(), 'updatedAt' => now()]);
        DB::table('quotation_item')->insert(['id' => $id.'-item', 'quotationId' => $id, 'description' => 'Jasa pengujian', 'quantity' => 1, 'unit' => 'item', 'unitPrice' => 100000, 'total' => 100000, 'sortOrder' => 0]);
        return $id;
    }

    private function invoice(): array
    {
        $quotation = $this->quotation();
        DB::table('quotation')->where('id', $quotation)->update(['status' => 'Invoice Terbuat']);
        $id = 'trash-inv-'.Str::random(10);
        DB::table('invoice')->insert(['id' => $id, 'invoiceNumber' => 'INV/TRASH/'.Str::random(10), 'quotationId' => $quotation, 'amount' => 100000, 'status' => 'DP Bayar', 'date' => now(), 'createdAt' => now(), 'updatedAt' => now()]);
        DB::table('invoice_item')->insert(['id' => $id.'-item', 'invoiceId' => $id, 'description' => 'Jasa pengujian', 'quantity' => 1, 'unit' => 'item', 'unitPrice' => 100000, 'total' => 100000, 'sortOrder' => 0]);
        $payment = $id.'-pay';
        DB::table('financerecord')->insert(['id' => $payment, 'invoiceId' => $id, 'type' => 'INCOME', 'amount' => 25000, 'paymentMethod' => 'Cash', 'date' => now(), 'createdAt' => now()]);
        Storage::fake('local');
        $path = 'payment-proofs/'.$id.'.png';
        Storage::disk('local')->put($path, 'proof');
        DB::table('payment_proofs')->insert(['payment_id' => $payment, 'path' => $path, 'original_name' => 'uji.png', 'created_at' => now()]);
        return [$id, $quotation, $payment, $path];
    }

    private function trashId(string $id): string
    {
        return DB::table('trash_items')->where('source_id', $id)->value('id');
    }

    private function employee(): array
    {
        $id = 'trash-user-'.Str::random(10);
        DB::table('user')->insert(['id' => $id, 'username' => $id, 'email' => $id.'@example.test', 'fullName' => 'Pegawai Uji Trash', 'passwordHash' => bcrypt('test-password'), 'role' => 'STAFFADMIN', 'isActive' => true, 'createdAt' => now(), 'updatedAt' => now()]);
        $staff = $id.'-staff';
        DB::table('staff')->insert(['id' => $staff, 'userId' => $id, 'createdAt' => now(), 'updatedAt' => now()]);
        return [$id, $staff];
    }

    public function test_job_documents_tasks_and_existing_invoice_link_are_restored(): void
    {
        $client = $this->client();
        [$user] = $this->employee();
        $job = 'trash-job-'.Str::random(10);
        DB::table('badan_hukum')->insert(['id' => $job, 'trackingCode' => $job, 'clientId' => $client, 'staffId' => $user, 'title' => 'Berkas Uji Trash', 'type' => 'PT', 'status' => 'PROSES', 'updatedAt' => now()]);
        Storage::fake('public_root');
        Storage::fake('local');
        Storage::disk('public_root')->put('uploads/trash-test.pdf', 'attachment');
        Storage::disk('local')->put('job-progress/trash-test.png', 'progress');
        Storage::disk('local')->put('signed-deed/trash-test.png', 'deed');
        DB::table('attachment')->insert(['id' => $job.'-file', 'userId' => $user, 'badanHukumId' => $job, 'fileName' => 'Uji.pdf', 'filePath' => '/uploads/trash-test.pdf', 'fileType' => 'application/pdf']);
        DB::table('jobprogress')->insert(['id' => $job.'-progress', 'userId' => $user, 'badanHukumId' => $job, 'statusBefore' => 'PENDING', 'statusAfter' => 'PROSES', 'createdAt' => now()]);
        DB::table('job_progress_photos')->insert(['progress_id' => $job.'-progress', 'file_path' => 'job-progress/trash-test.png', 'file_name' => 'uji.png', 'created_at' => now()]);
        $deed = DB::table('signed_deeds')->insertGetId(['job_type' => 'badan_hukum', 'job_id' => $job, 'signed_date' => today(), 'deed_number' => 'Akta Uji', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('signed_deed_photos')->insert(['deed_id' => $deed, 'file_path' => 'signed-deed/trash-test.png', 'file_name' => 'uji.png', 'created_at' => now()]);
        DB::table('job_employee_task')->insert(['id' => $job.'-task', 'badanHukumId' => $job, 'userId' => $user, 'taskType' => 'Lainnya', 'workStatus' => 'PROSES']);
        $invoice = $job.'-inv';
        DB::table('invoice')->insert(['id' => $invoice, 'invoiceNumber' => $invoice, 'badanHukumId' => $job, 'amount' => 100000, 'status' => 'Belum Bayar', 'date' => now(), 'createdAt' => now(), 'updatedAt' => now()]);
        $this->delete('/dashboard/jobs/badan_hukum/'.$job)->assertSessionHasNoErrors();
        foreach (['badan_hukum' => $job, 'attachment' => $job.'-file', 'jobprogress' => $job.'-progress', 'job_employee_task' => $job.'-task', 'signed_deeds' => $deed] as $table => $id) $this->assertDatabaseMissing($table, ['id' => $id]);
        $this->assertDatabaseHas('invoice', ['id' => $invoice, 'badanHukumId' => null]);
        Storage::disk('public_root')->assertExists('uploads/trash-test.pdf');
        Storage::disk('local')->assertExists('signed-deed/trash-test.png');
        $this->post('/dashboard/trash/'.$this->trashId($job).'/restore')->assertSessionHasNoErrors();
        $this->assertDatabaseHas('badan_hukum', ['id' => $job, 'clientId' => $client, 'status' => 'PROSES']);
        $this->assertDatabaseHas('invoice', ['id' => $invoice, 'badanHukumId' => $job]);
        $this->assertDatabaseHas('attachment', ['id' => $job.'-file', 'badanHukumId' => $job]);
        $this->assertDatabaseHas('job_progress_photos', ['progress_id' => $job.'-progress']);
        $this->assertDatabaseHas('signed_deed_photos', ['deed_id' => $deed]);
        $this->assertDatabaseHas('job_employee_task', ['id' => $job.'-task', 'workStatus' => 'PROSES']);
    }

    public function test_other_delete_endpoints_use_trash_and_restore_to_original_tables(): void
    {
        [$user, $staff] = $this->employee();
        DB::table('attendance')->insert(['id' => $staff.'-attendance', 'staffId' => $staff, 'date' => today()]);
        DB::table('expense')->insert(['id' => $staff.'-expense', 'category' => 'Uji', 'amount' => 123000, 'expenseDate' => today()]);
        DB::table('financerecord')->insert(['id' => $staff.'-income', 'type' => 'INCOME', 'amount' => 456000, 'date' => now()]);
        $period = DB::table('payroll_periods')->insertGetId(['period' => '2099-11', 'status' => 'DRAFT', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('payroll_items')->insert(['payroll_period_id' => $period, 'user_id' => $user, 'employee_name' => 'Uji', 'base_salary' => 100, 'allowance' => 0, 'late_deduction' => 0, 'net_salary' => 100]);
        foreach ([
            ['attendance', $staff.'-attendance', '/dashboard/pegawai/absensi/'.$staff.'-attendance'],
            ['expense', $staff.'-expense', '/dashboard/finance/expense/'.$staff.'-expense'],
            ['financerecord', $staff.'-income', '/dashboard/finance/income/'.$staff.'-income'],
            ['payroll_periods', $period, '/dashboard/payroll/'.$period],
        ] as [$table, $id, $route]) {
            $this->delete($route)->assertSessionHasNoErrors();
            $this->assertDatabaseMissing($table, ['id' => $id]);
            $this->post('/dashboard/trash/'.$this->trashId((string) $id).'/restore')->assertSessionHasNoErrors();
            $this->assertDatabaseHas($table, ['id' => $id]);
        }
        $this->assertDatabaseHas('payroll_items', ['payroll_period_id' => $period, 'net_salary' => 100]);
        // Account deletion remains blocked while attendance history exists.
        $this->delete('/dashboard/pegawai/data/'.$user)->assertSessionHasErrors('account');
        DB::table('attendance')->where('staffId', $staff)->delete();
        $this->delete('/dashboard/pegawai/data/'.$user)->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('user', ['id' => $user]);
        $this->assertDatabaseMissing('staff', ['id' => $staff]);
        $this->post('/dashboard/trash/'.$this->trashId($user).'/restore')->assertSessionHasNoErrors();
        $this->assertDatabaseHas('staff', ['id' => $staff, 'userId' => $user]);
        $this->assertDatabaseHas('user', ['id' => $user, 'role' => 'STAFFADMIN']);
    }

    public function test_shared_files_are_not_removed_while_an_active_record_still_uses_them(): void
    {
        [$user] = $this->employee();
        Storage::fake('public_root');
        Storage::disk('public_root')->put('uploads/shared-trash.pdf', 'file');
        foreach (['first', 'second'] as $suffix) DB::table('attachment')->insert(['id' => $user.$suffix, 'userId' => $user, 'fileName' => 'shared.pdf', 'filePath' => '/uploads/shared-trash.pdf', 'fileType' => 'application/pdf']);
        $this->delete('/dashboard/attachments/'.$user.'first')->assertSessionHasNoErrors();
        $this->delete('/dashboard/trash/'.$this->trashId($user.'first'))->assertSessionHasNoErrors();
        Storage::disk('public_root')->assertExists('uploads/shared-trash.pdf');
        $this->assertDatabaseHas('attachment', ['id' => $user.'second']);
    }

    public function test_deleted_client_is_hidden_and_can_be_restored_with_the_same_id(): void
    {
        $id = $this->client();
        $before = (array) DB::table('client')->where('id', $id)->first();
        $this->from('/dashboard/clients/'.$id)->delete('/dashboard/clients/'.$id)->assertRedirect(route('clients.index'))->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('client', ['id' => $id]);
        $trash = DB::table('trash_items')->where('source_id', $id)->first();
        $this->assertNotNull($trash);
        $this->assertSame(30, (int) now()->startOfSecond()->diffInDays(\Carbon\Carbon::parse($trash->expires_at)));
        $this->assertStringNotContainsString('Client Uji Trash', $trash->payload);
        $this->post('/dashboard/trash/'.$trash->id.'/restore')->assertSessionHasNoErrors();
        $this->assertSame($before, (array) DB::table('client')->where('id', $id)->first());
        $this->assertDatabaseMissing('trash_items', ['id' => $trash->id]);
    }

    public function test_quotation_items_and_history_are_restored_and_payload_is_not_exposed(): void
    {
        $id = $this->quotation();
        DB::table('document_edit_history')->insert(['document_type' => 'quotation', 'document_id' => $id, 'actor_name' => 'Uji', 'reason' => 'Catatan rahasia', 'changes' => '[]', 'created_at' => now()]);
        $this->delete('/dashboard/quotation/'.$id)->assertRedirect(route('quotations.index'));
        $this->assertDatabaseMissing('quotation_item', ['quotationId' => $id]);
        $this->assertDatabaseMissing('document_edit_history', ['document_id' => $id]);
        $this->get('/dashboard/trash')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Trash/Index')->where('items.data', fn ($data) => collect($data)->every(fn ($row) => !isset($row['payload']))));
        $this->post('/dashboard/trash/'.$this->trashId($id).'/restore')->assertSessionHasNoErrors();
        $this->assertDatabaseHas('quotation_item', ['quotationId' => $id, 'total' => 100000]);
        $this->assertDatabaseHas('document_edit_history', ['document_id' => $id, 'reason' => 'Catatan rahasia']);
    }

    public function test_quotation_with_cancelled_invoice_is_one_trash_item_and_restored_together(): void
    {
        [$invoice, $quotation, $payment] = $this->invoice();
        DB::table('invoice')->where('id', $invoice)->update(['status' => 'Dibatalkan']);
        $this->delete('/dashboard/quotation/'.$quotation)->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('invoice', ['id' => $invoice]);
        $this->assertDatabaseMissing('trash_items', ['source_table' => 'invoice', 'source_id' => $invoice]);
        $this->post('/dashboard/trash/'.$this->trashId($quotation).'/restore')->assertSessionHasNoErrors();
        $this->assertDatabaseHas('invoice', ['id' => $invoice, 'quotationId' => $quotation]);
        $this->assertDatabaseHas('financerecord', ['id' => $payment]);
    }

    public function test_cancelled_quotation_can_be_reactivated_with_reason(): void
    {
        $id = $this->quotation();
        DB::table('quotation')->where('id', $id)->update(['status' => 'Dibatalkan', 'cancellationReason' => 'salah', 'cancelledAt' => now()]);
        $this->post('/dashboard/quotation/'.$id.'/reactivate', ['reactivationReason' => ''])->assertSessionHasErrors('reactivationReason');
        $this->post('/dashboard/quotation/'.$id.'/reactivate', ['reactivationReason' => 'Client jadi lanjut'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('quotation', ['id' => $id, 'status' => 'Draft', 'cancellationReason' => null]);
        $this->get('/dashboard/quotation/'.$id.'/edit')->assertOk();

        [, $viaInvoice] = $this->invoice();
        DB::table('quotation')->where('id', $viaInvoice)->update(['status' => 'Dibatalkan']);
        $this->post('/dashboard/quotation/'.$viaInvoice.'/reactivate', ['reactivationReason' => 'coba'])->assertSessionHasErrors('reactivationReason');
    }

    public function test_cancelled_invoice_cannot_be_edited(): void
    {
        [$invoice] = $this->invoice();
        DB::table('invoice')->where('id', $invoice)->update(['status' => 'Dibatalkan']);
        $this->get('/dashboard/invoice/'.$invoice.'/edit')->assertRedirect(route('invoices.show', $invoice));
        $this->put('/dashboard/invoice/'.$invoice, ['editReason' => 'x', 'status' => 'Lunas', 'date' => today()->toDateString(), 'items' => [['description' => 'a', 'quantity' => 1, 'unit' => 'item', 'unitPrice' => 1]]])
            ->assertSessionHasErrors('invoice');
        $this->assertDatabaseHas('invoice', ['id' => $invoice, 'status' => 'Dibatalkan']);
    }

    public function test_restoring_quotation_also_restores_invoice_trashed_separately(): void
    {
        [$invoice, $quotation] = $this->invoice();
        DB::table('invoice')->where('id', $invoice)->update(['status' => 'Dibatalkan']);
        $trash = app(TrashService::class);
        $trash->move('invoice', $invoice);
        $trash->move('quotation', $quotation);
        $this->post('/dashboard/trash/'.$this->trashId($quotation).'/restore')->assertSessionHasNoErrors();
        $this->assertDatabaseHas('invoice', ['id' => $invoice]);
        $this->assertDatabaseMissing('trash_items', ['source_table' => 'invoice', 'source_id' => $invoice]);
    }

    public function test_invoice_payments_proofs_and_quotation_status_are_restored_together(): void
    {
        [$id, $quotation, $payment, $path] = $this->invoice();
        $this->delete('/dashboard/invoice/'.$id, ['reason' => 'Uji pengembalian invoice'])->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('invoice', ['id' => $id]);
        $this->assertDatabaseMissing('financerecord', ['id' => $payment]);
        $this->assertDatabaseMissing('payment_proofs', ['payment_id' => $payment]);
        Storage::disk('local')->assertExists($path);
        $this->assertDatabaseHas('quotation', ['id' => $quotation, 'status' => 'Diterbitkan']);
        $this->post('/dashboard/trash/'.$this->trashId($id).'/restore')->assertSessionHasNoErrors();
        $this->assertDatabaseHas('quotation', ['id' => $quotation, 'status' => 'Invoice Terbuat']);
        $this->assertDatabaseHas('invoice_item', ['invoiceId' => $id]);
        $this->assertDatabaseHas('financerecord', ['id' => $payment, 'amount' => 25000]);
        $this->assertDatabaseHas('payment_proofs', ['payment_id' => $payment, 'path' => $path]);
        Storage::disk('local')->assertExists($path);
    }

    public function test_existing_deletion_guards_still_apply(): void
    {
        [$invoice, $quotation] = $this->invoice();
        $this->delete('/dashboard/quotation/'.$quotation)->assertSessionHasErrors('delete');
        $this->assertDatabaseHas('quotation', ['id' => $quotation]);
        $this->assertDatabaseMissing('trash_items', ['source_id' => $quotation]);
    }

    public function test_trash_is_restricted_to_admin_and_pimpinan_for_all_actions(): void
    {
        $id = $this->client();
        app(TrashService::class)->move('client', $id);
        $trash = $this->trashId($id);
        foreach (['STAFFADMIN', 'SUPPORT_OFFICER'] as $role) {
            $this->withSession(['auth_user' => ['id' => 'trash-staff', 'role' => $role]]);
            $this->get('/dashboard/trash')->assertForbidden();
            $this->post('/dashboard/trash/'.$trash.'/restore')->assertForbidden();
            $this->withDeletePin()->delete('/dashboard/trash/'.$trash)->assertForbidden();
        }
        $this->assertDatabaseHas('trash_items', ['id' => $trash]);
        DB::table('user')->where('id', $this->actorId)->update(['role' => 'PIMPINAN']);
        $this->withSession(['auth_user' => ['id' => $this->actorId, 'role' => 'PIMPINAN', 'source' => 'user']]);
        $this->get('/dashboard/trash')->assertOk();
        $this->post('/dashboard/trash/'.$trash.'/restore')->assertSessionHasNoErrors();
        $this->flushSession();
        $this->get('/dashboard/trash')->assertRedirect(route('login'));
    }

    public function test_expiry_boundary_and_hourly_purge_preserve_unexpired_data(): void
    {
        $this->travelTo(now()->startOfSecond());
        [$id, , , $path] = $this->invoice();
        $this->delete('/dashboard/invoice/'.$id, ['reason' => 'Uji pengembalian invoice'])->assertSessionHasNoErrors();
        $trash = $this->trashId($id);
        $this->travel(30)->days();
        $this->post('/dashboard/trash/'.$trash.'/restore')->assertSessionHasErrors('trash');
        $fresh = $this->client();
        app(TrashService::class)->move('client', $fresh);
        $this->artisan('trash:purge')->assertSuccessful();
        $this->assertDatabaseMissing('trash_items', ['id' => $trash]);
        $this->assertDatabaseHas('trash_items', ['source_id' => $fresh]);
        Storage::disk('local')->assertMissing($path);
        $this->assertDatabaseMissing('invoice', ['id' => $id]);
    }

    public function test_permanent_deletion_removes_files_and_cannot_be_restored(): void
    {
        [$id, , , $path] = $this->invoice();
        $this->delete('/dashboard/invoice/'.$id, ['reason' => 'Uji pengembalian invoice'])->assertSessionHasNoErrors();
        $trash = $this->trashId($id);
        $this->delete('/dashboard/trash/'.$trash)->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('trash_items', ['id' => $trash]);
        Storage::disk('local')->assertMissing($path);
        $this->post('/dashboard/trash/'.$trash.'/restore')->assertNotFound();
    }

    public function test_client_deletion_check_blocks_quotation_and_invoice_relationships(): void
    {
        $client = $this->client();
        $this->get('/dashboard/clients/'.$client.'/deletion-check')->assertOk()->assertJson(['canDelete' => true, 'counts' => ['berkas' => 0, 'quotation' => 0, 'invoice' => 0]]);
        $quotation = $this->quotation($client);
        $invoice = 'client-guard-inv-'.Str::random(10);
        DB::table('invoice')->insert(['id' => $invoice, 'invoiceNumber' => $invoice, 'quotationId' => $quotation, 'amount' => 100000, 'status' => 'Belum Bayar', 'date' => now(), 'createdAt' => now(), 'updatedAt' => now()]);
        $this->get('/dashboard/clients/'.$client.'/deletion-check')->assertOk()->assertJson(['canDelete' => false, 'counts' => ['berkas' => 0, 'quotation' => 1, 'invoice' => 1]]);
        $this->from('/dashboard/clients/'.$client)->delete('/dashboard/clients/'.$client)->assertRedirect('/dashboard/clients/'.$client)->assertSessionHasErrors('client');
        $this->assertDatabaseHas('client', ['id' => $client]);
        $this->assertDatabaseHas('quotation', ['id' => $quotation, 'clientId' => $client]);
        $this->assertDatabaseHas('invoice', ['id' => $invoice]);
        $this->assertDatabaseMissing('trash_items', ['source_id' => $client]);
    }

    public function test_client_deletion_check_includes_both_direct_and_shared_job_invoice_links(): void
    {
        $client = $this->client();
        $job = 'client-guard-job-'.Str::random(10);
        $direct = $job.'-direct';
        $shared = $job.'-shared';
        DB::table('badan_hukum')->insert(['id' => $job, 'trackingCode' => $job, 'clientId' => $client, 'title' => 'Berkas Uji', 'type' => 'PT', 'sourceInvoiceId' => $shared, 'updatedAt' => now()]);
        foreach ([$direct, $shared] as $invoice) DB::table('invoice')->insert(['id' => $invoice, 'invoiceNumber' => $invoice, 'badanHukumId' => $invoice === $direct ? $job : null, 'amount' => 100000, 'status' => 'Belum Bayar', 'date' => now(), 'createdAt' => now(), 'updatedAt' => now()]);
        $this->get('/dashboard/clients/'.$client.'/deletion-check')->assertOk()->assertJson(['canDelete' => false, 'counts' => ['berkas' => 1, 'quotation' => 0, 'invoice' => 2]]);
        $this->from('/dashboard/clients')->delete('/dashboard/clients/'.$client)->assertRedirect('/dashboard/clients')->assertSessionHasErrors('client');
        $this->assertDatabaseHas('client', ['id' => $client]);
        $this->assertDatabaseMissing('trash_items', ['source_id' => $client]);
    }

    public function test_client_already_deleted_shows_a_warning_or_returns_to_list_instead_of_404(): void
    {
        $id = 'missing-client-'.Str::random(10);
        $this->get('/dashboard/clients/'.$id.'/deletion-check')->assertOk()->assertJson(['canDelete' => false]);
        $this->from('/dashboard/clients/'.$id)->delete('/dashboard/clients/'.$id)->assertRedirect(route('clients.index'))->assertSessionHasErrors('client');
    }

    public function test_stale_privileged_session_cannot_access_trash_after_role_or_status_changes(): void
    {
        $id = $this->client();
        app(TrashService::class)->move('client', $id);
        $trash = $this->trashId($id);
        DB::table('user')->where('id', $this->actorId)->update(['role' => 'STAFFADMIN']);
        $this->get('/dashboard/trash')->assertForbidden();
        $this->post('/dashboard/trash/'.$trash.'/restore')->assertForbidden();
        $this->delete('/dashboard/trash/'.$trash)->assertForbidden();
        DB::table('user')->where('id', $this->actorId)->update(['role' => 'ADMINISTRATOR', 'isActive' => false]);
        $this->get('/dashboard/trash')->assertRedirect('/login');
        $this->assertDatabaseHas('trash_items', ['id' => $trash]);
    }

    public function test_failed_file_cleanup_cannot_restore_partially_purged_data_and_can_retry(): void
    {
        [$id, , , $path] = $this->invoice();
        $this->delete('/dashboard/invoice/'.$id, ['reason' => 'Uji pengembalian invoice'])->assertSessionHasNoErrors();
        $trash = $this->trashId($id);
        $realDisk = Storage::disk('local');
        $manager = Storage::getFacadeRoot();
        $failingDisk = \Mockery::mock(\Illuminate\Filesystem\FilesystemAdapter::class);
        $failingDisk->shouldReceive('exists')->with($path)->andReturnTrue();
        $failingDisk->shouldReceive('delete')->with($path)->andReturnFalse();
        Storage::shouldReceive('disk')->with('local')->andReturn($failingDisk);
        $this->delete('/dashboard/trash/'.$trash)->assertSessionHasErrors('trash');
        $this->assertNotNull(DB::table('trash_items')->where('id', $trash)->value('purging_at'));
        $this->post('/dashboard/trash/'.$trash.'/restore')->assertSessionHasErrors('trash');
        $this->assertDatabaseMissing('invoice', ['id' => $id]);
        Storage::swap($manager);
        $this->artisan('trash:purge')->assertSuccessful();
        $this->assertDatabaseMissing('trash_items', ['id' => $trash]);
        $realDisk->assertMissing($path);
    }

    public function test_restoration_does_not_overwrite_later_changes_or_create_orphans(): void
    {
        [$id, $quotation] = $this->invoice();
        $this->delete('/dashboard/invoice/'.$id, ['reason' => 'Uji pengembalian invoice'])->assertSessionHasNoErrors();
        $trash = $this->trashId($id);
        DB::table('quotation')->where('id', $quotation)->update(['status' => 'Disetujui']);
        $this->post('/dashboard/trash/'.$trash.'/restore')->assertSessionHasErrors('trash');
        $this->assertDatabaseMissing('invoice', ['id' => $id]);
        $this->assertDatabaseHas('trash_items', ['id' => $trash]);
        $this->assertDatabaseHas('quotation', ['id' => $quotation, 'status' => 'Disetujui']);
        $this->delete('/dashboard/quotation/'.$quotation)->assertSessionHasNoErrors();
        $this->post('/dashboard/trash/'.$trash.'/restore')->assertSessionHasErrors('trash');
        $this->assertDatabaseMissing('invoice', ['id' => $id]);
    }

    public function test_duplicate_restore_and_unique_conflicts_do_not_destroy_the_archive(): void
    {
        $id = $this->client();
        app(TrashService::class)->move('client', $id);
        $trash = $this->trashId($id);
        DB::table('client')->insert(['id' => $id, 'name' => 'Data lain', 'type' => 'individual', 'createdAt' => now(), 'updatedAt' => now()]);
        $this->post('/dashboard/trash/'.$trash.'/restore')->assertSessionHasErrors('trash');
        $this->assertDatabaseHas('client', ['id' => $id, 'name' => 'Data lain']);
        $this->assertDatabaseHas('trash_items', ['id' => $trash]);
        DB::table('client')->where('id', $id)->delete();
        $this->post('/dashboard/trash/'.$trash.'/restore')->assertSessionHasNoErrors();
        $this->post('/dashboard/trash/'.$trash.'/restore')->assertNotFound();
    }
}
