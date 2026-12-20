<?php

namespace Tests\Feature;

use App\Services\TrashService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ManualReceiptTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        DB::beginTransaction();
        foreach (['ADMINISTRATOR', 'STAFFADMIN', 'SUPPORT_OFFICER'] as $role) {
            DB::table($role === 'ADMINISTRATOR' ? 'admin' : 'user')->insert(['id' => 'mr-'.$role, 'username' => 'mr-'.$role, 'email' => 'mr-'.strtolower($role).'@example.test', 'fullName' => 'Uji '.$role, 'role' => $role, 'isActive' => true, 'passwordHash' => 'x', 'createdAt' => now(), 'updatedAt' => now()]);
        }
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    private function as(string $role): array
    {
        return ['auth_user' => ['id' => 'mr-'.$role, 'role' => $role, 'source' => $role === 'ADMINISTRATOR' ? 'admin' : 'user', 'fullName' => 'Uji '.$role]];
    }

    public function test_create_edit_print_and_trash_manual_receipt_with_optional_files(): void
    {
        $staff = $this->withSession($this->as('STAFFADMIN'));
        $staff->post('/dashboard/tanda-terima', [
            'receipt_date' => '2026-12-08', 'submitter' => 'Budi Santoso', 'receiver' => 'Rina', 'description' => 'Kelengkapan PT',
            'items' => [
                ['name' => 'KTP Direksi', 'file' => UploadedFile::fake()->create('ktp.pdf', 50, 'application/pdf')],
                ['name' => 'NPWP Perusahaan'],
            ],
        ])->assertSessionHasNoErrors();
        $receipt = DB::table('manual_receipts')->first();
        $this->assertSame('TTB/0001/XII/2026', $receipt->receipt_number);
        $this->assertSame('Uji STAFFADMIN', $receipt->created_by);
        $items = DB::table('manual_receipt_items')->where('manual_receipt_id', $receipt->id)->orderBy('sort')->get();
        $this->assertSame(['KTP Direksi', 'NPWP Perusahaan'], $items->pluck('name')->all());
        $this->assertNull($items[1]->file_path);
        Storage::disk('local')->assertExists($items[0]->file_path);
        $this->withSession($this->as('STAFFADMIN'))->get("/dashboard/tanda-terima/{$receipt->id}/dokumen/{$items[0]->id}")->assertOk();

        // Nomor berikutnya berurutan per tahun.
        $this->withSession($this->as('STAFFADMIN'))->post('/dashboard/tanda-terima', ['receipt_date' => '2026-12-09', 'submitter' => 'A', 'receiver' => 'B', 'items' => [['name' => 'Surat']]])->assertSessionHasNoErrors();
        $this->assertTrue(DB::table('manual_receipts')->where('receipt_number', 'TTB/0002/XII/2026')->exists());

        // Edit: baris 1 lepas lampiran, baris 2 dihapus, baris baru ditambah dengan file.
        $this->withSession($this->as('ADMINISTRATOR'))->post("/dashboard/tanda-terima/{$receipt->id}", [
            'receipt_date' => '2026-12-08', 'submitter' => 'Budi Santoso', 'receiver' => 'Rina',
            'items' => [
                ['id' => $items[0]->id, 'name' => 'KTP Direksi (asli)', 'remove_file' => 1],
                ['name' => 'Akta Pendirian', 'file' => UploadedFile::fake()->image('akta.jpg')],
            ],
        ])->assertSessionHasNoErrors();
        $after = DB::table('manual_receipt_items')->where('manual_receipt_id', $receipt->id)->orderBy('sort')->get();
        $this->assertSame(['KTP Direksi (asli)', 'Akta Pendirian'], $after->pluck('name')->all());
        $this->assertSame($items[0]->id, $after[0]->id);
        $this->assertNull($after[0]->file_path);
        Storage::disk('local')->assertMissing($items[0]->file_path);
        Storage::disk('local')->assertExists($after[1]->file_path);

        $this->withSession($this->as('STAFFADMIN'))->get('/dashboard/tanda-terima?q=Akta')
            ->assertInertia(fn ($page) => $page->component('ManualReceipts/Index')->has('receipts', 1)->where('receipts.0.items.1.name', 'Akta Pendirian'));
        $this->withSession($this->as("STAFFADMIN"))->get("/print/tanda-terima-manual/{$receipt->id}")
            ->assertInertia(fn ($page) => $page->component('Print/ManualReceipt')->where('receipt.receipt_number', 'TTB/0001/XII/2026')->has('items', 2));

        // Hapus ke Trash beserta baris dokumen, lalu bisa dipulihkan.
        $this->withDeletePin()->withSession($this->as('STAFFADMIN'))->delete("/dashboard/tanda-terima/{$receipt->id}")->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('manual_receipts', ['id' => $receipt->id]);
        $this->assertSame(0, DB::table('manual_receipt_items')->where('manual_receipt_id', $receipt->id)->count());
        $trash = DB::table('trash_items')->where('source_table', 'manual_receipts')->first();
        $this->assertSame('TTB/0001/XII/2026', $trash->label);
        // Nomor di Trash tidak dipakai ulang.
        $this->withSession($this->as('STAFFADMIN'))->delete('/dashboard/tanda-terima/'.DB::table('manual_receipts')->where('receipt_number', 'TTB/0002/XII/2026')->value('id'));
        $this->withSession($this->as('STAFFADMIN'))->post('/dashboard/tanda-terima', ['receipt_date' => '2026-12-10', 'submitter' => 'A', 'receiver' => 'B', 'items' => [['name' => 'Surat']]])->assertSessionHasNoErrors();
        $this->assertTrue(DB::table('manual_receipts')->where('receipt_number', 'TTB/0003/XII/2026')->exists());
        // Bulan mengikuti tanggal, urutan tetap per tahun; tahun baru mulai dari 0001.
        $this->withSession($this->as('STAFFADMIN'))->post('/dashboard/tanda-terima', ['receipt_date' => '2026-01-05', 'submitter' => 'A', 'receiver' => 'B', 'items' => [['name' => 'Surat']]]);
        $this->assertTrue(DB::table('manual_receipts')->where('receipt_number', 'TTB/0004/I/2026')->exists());
        $this->withSession($this->as('STAFFADMIN'))->post('/dashboard/tanda-terima', ['receipt_date' => '2027-02-01', 'submitter' => 'A', 'receiver' => 'B', 'items' => [['name' => 'Surat']]]);
        $this->assertTrue(DB::table('manual_receipts')->where('receipt_number', 'TTB/0001/II/2027')->exists());
        app(TrashService::class)->restore($trash->id);
        $this->assertSame(2, DB::table('manual_receipt_items')->where('manual_receipt_id', $receipt->id)->count());
    }

    public function test_validation_and_role_access(): void
    {
        $this->withSession($this->as('STAFFADMIN'))->post('/dashboard/tanda-terima', ['receipt_date' => '', 'submitter' => '', 'receiver' => 'B', 'items' => [['name' => '', 'file' => UploadedFile::fake()->create('x.exe', 5)]]])
            ->assertSessionHasErrors(['receipt_date', 'submitter', 'items.0.name', 'items.0.file']);
        $this->withSession($this->as('STAFFADMIN'))->post('/dashboard/tanda-terima', ['receipt_date' => '2026-12-08', 'submitter' => 'A', 'receiver' => 'B', 'items' => []])
            ->assertSessionHasErrors(['items']);
        $this->assertSame(0, DB::table('manual_receipts')->count());

        $this->withSession($this->as('SUPPORT_OFFICER'))->get('/dashboard/tanda-terima')->assertForbidden();
        $this->withSession($this->as('SUPPORT_OFFICER'))->post('/dashboard/tanda-terima', ['receipt_date' => '2026-12-08', 'submitter' => 'A', 'receiver' => 'B', 'items' => [['name' => 'X']]])->assertForbidden();
    }
}
