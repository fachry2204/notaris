<?php

namespace Tests\Feature;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FormFileTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        DB::beginTransaction();
        foreach (['ADMINISTRATOR', 'PIMPINAN', 'STAFFADMIN', 'SUPPORT_OFFICER'] as $role) {
            DB::table(in_array($role, ['ADMINISTRATOR', 'PIMPINAN'], true) ? 'admin' : 'user')->insert(['id' => 'ff-'.$role, 'username' => 'ff-'.$role, 'email' => 'ff-'.strtolower($role).'@example.test', 'fullName' => 'Uji '.$role, 'role' => $role, 'isActive' => true, 'passwordHash' => 'x', 'createdAt' => now(), 'updatedAt' => now()]);
        }
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    private function as(string $role): array
    {
        return ['auth_user' => ['id' => 'ff-'.$role, 'role' => $role, 'source' => in_array($role, ['ADMINISTRATOR', 'PIMPINAN'], true) ? 'admin' : 'user', 'fullName' => 'Uji '.$role]];
    }

    public function test_staff_can_add_edit_replace_and_trash_form_files_and_everyone_can_download(): void
    {
        $this->withSession($this->as('STAFFADMIN'))->post('/dashboard/formulir', [
            'name' => 'Formulir Pendirian PT', 'description' => 'Data pendiri',
            'file' => UploadedFile::fake()->create('pendirian.pdf', 120, 'application/pdf'),
        ])->assertSessionHasNoErrors();
        $file = DB::table('form_files')->where('name', 'Formulir Pendirian PT')->first();
        $this->assertNotNull($file);
        $this->assertSame('pendirian.pdf', $file->file_name);
        $this->assertSame('Uji STAFFADMIN', $file->uploaded_by);
        Storage::disk('local')->assertExists($file->file_path);

        // Semua role (termasuk Support Officer) bisa melihat dan mengunduh.
        $this->withSession($this->as('SUPPORT_OFFICER'))->get('/dashboard/formulir')
            ->assertInertia(fn ($page) => $page->component('FormFiles/Index')->where('canManage', false)->has('files', fn ($files) => $files->where('0.name', 'Formulir Pendirian PT')->etc()));
        $this->withSession($this->as('SUPPORT_OFFICER'))->get("/dashboard/formulir/{$file->id}/download")
            ->assertOk()->assertHeader('content-disposition', 'attachment; filename=pendirian.pdf');

        // Support Officer tidak boleh menambah, mengubah, atau menghapus.
        $this->withSession($this->as('SUPPORT_OFFICER'))->post('/dashboard/formulir', ['name' => 'X', 'file' => UploadedFile::fake()->create('x.pdf', 5)])->assertForbidden();
        $this->withSession($this->as('SUPPORT_OFFICER'))->delete("/dashboard/formulir/{$file->id}")->assertForbidden();

        // Ganti nama tanpa ganti file.
        $this->withSession($this->as('PIMPINAN'))->post("/dashboard/formulir/{$file->id}", ['name' => 'Pendirian PT v2', 'description' => ''])->assertSessionHasNoErrors();
        $this->assertSame($file->file_path, DB::table('form_files')->where('id', $file->id)->value('file_path'));

        // Ganti file: file lama dihapus, yang baru tersimpan.
        $this->withSession($this->as('PIMPINAN'))->post("/dashboard/formulir/{$file->id}", ['name' => 'Pendirian PT v2', 'file' => UploadedFile::fake()->create('baru.docx', 30)])->assertSessionHasNoErrors();
        $updated = DB::table('form_files')->where('id', $file->id)->first();
        $this->assertSame('baru.docx', $updated->file_name);
        Storage::disk('local')->assertMissing($file->file_path);
        Storage::disk('local')->assertExists($updated->file_path);

        // Hapus masuk Trash.
        $this->withSession($this->as('ADMINISTRATOR'))->delete("/dashboard/formulir/{$file->id}")->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('form_files', ['id' => $file->id]);
        $this->assertSame(1, DB::table('trash_items')->where('source_table', 'form_files')->where('source_id', (string) $file->id)->count());
    }

    public function test_upload_rejects_missing_name_and_disallowed_file_type(): void
    {
        $this->withSession($this->as('ADMINISTRATOR'))->post('/dashboard/formulir', ['name' => '', 'file' => UploadedFile::fake()->create('virus.exe', 5)])
            ->assertSessionHasErrors(['name', 'file']);
        $this->assertSame(0, DB::table('form_files')->count());
    }

    public function test_files_up_to_100_mb_are_accepted(): void
    {
        $this->withSession($this->as('ADMINISTRATOR'))->post('/dashboard/formulir', ['name' => 'Besar', 'file' => UploadedFile::fake()->create('besar.pdf', 60 * 1024, 'application/pdf')])
            ->assertSessionHasNoErrors();
        $this->withSession($this->as('ADMINISTRATOR'))->post('/dashboard/formulir', ['name' => 'Terlalu besar', 'file' => UploadedFile::fake()->create('lebih.pdf', 101 * 1024, 'application/pdf')])
            ->assertSessionHasErrors(['file']);
        $this->assertSame(['Besar'], DB::table('form_files')->pluck('name')->all());
    }
}
