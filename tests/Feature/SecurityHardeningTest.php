<?php

namespace Tests\Feature;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use \Illuminate\Foundation\Testing\DatabaseTransactions;

    public function test_security_headers_are_sent(): void
    {
        $response = $this->get('/login');
        $response->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('X-Frame-Options', 'SAMEORIGIN')->assertHeader('Referrer-Policy');
        $this->assertStringContainsString('camera=(self)', $response->headers->get('Permissions-Policy'));
    }

    public function test_html_disguised_as_pdf_is_rejected_as_attachment(): void
    {
        $account = DB::table('admin')->where('isActive', true)->first();
        $clientId = DB::table('client')->value('id');
        $staffId = DB::table('user')->where('isActive', true)->value('id');
        if (! $account || ! $clientId || ! $staffId) $this->markTestSkipped('Data pengujian belum tersedia.');
        Storage::fake('public_root');

        $response = $this->withSession(['auth_user' => ['id' => $account->id, 'username' => $account->username, 'fullName' => $account->fullName, 'email' => $account->email, 'role' => 'ADMINISTRATOR', 'source' => 'admin']])->post('/dashboard/jobs', [
            'jobType' => 'badan_hukum', 'clientId' => $clientId, 'staffId' => $staffId, 'title' => 'QA Lampiran Jahat', 'type' => 'PT / PMA', 'companyName' => 'PT QA Jahat',
            'status' => 'PENDING', 'priority' => 'MEDIUM', 'deadline' => now()->addDays(14)->toDateString(), 'tanggalMasuk' => today()->toDateString(), 'saksi' => 'QA',
            'attachments' => [$this->htmlNamedPdf()],
        ]);

        $response->assertSessionHasErrors('attachments.0');
        $this->assertDatabaseMissing('badan_hukum', ['title' => 'QA Lampiran Jahat']);
    }

    /** File asli (bukan fake) berisi HTML tetapi bernama .pdf: tipe dibaca dari isi file. */
    private function htmlNamedPdf(): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'qa');
        file_put_contents($path, '<html><script>alert(document.cookie)</script></html>');

        return new UploadedFile($path, 'surat.pdf', null, null, true);
    }
}
