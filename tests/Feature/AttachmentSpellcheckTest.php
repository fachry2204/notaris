<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class AttachmentSpellcheckTest extends TestCase
{
    private array $created = [];

    protected function setUp(): void
    {
        parent::setUp();
        DB::beginTransaction();
        DB::table('user')->insert(['id' => 'sp-user', 'username' => 'sp-user', 'email' => 'sp-user@example.invalid', 'fullName' => 'Pengunggah', 'passwordHash' => 'unused', 'role' => 'STAFFADMIN', 'isActive' => 1, 'createdAt' => now(), 'updatedAt' => now()]);
        DB::table('client')->insert(['id' => 'sp-client', 'name' => 'Client Ejaan', 'type' => 'individual', 'updatedAt' => now()]);
        DB::table('badan_hukum')->insert(['id' => 'sp-job', 'trackingCode' => 'SP/001', 'clientId' => 'sp-client', 'title' => 'Ejaan', 'type' => 'PT', 'status' => 'PENDING', 'priority' => 'MEDIUM', 'updatedAt' => now()]);
        $settings = json_decode((string) DB::table('app_settings')->where('settings_key', 'GLOBAL_APP_SETTINGS')->value('settings_value'), true) ?: [];
        $settings['gemini'] = ['enabled' => true, 'model' => 'gemini-2.5-flash', 'apiKey' => 'encrypted:'.Crypt::encryptString('kunci-uji')];
        DB::table('app_settings')->updateOrInsert(['settings_key' => 'GLOBAL_APP_SETTINGS'], ['id' => 'sp-settings', 'settings_value' => json_encode($settings), 'updated_at' => now(), 'created_at' => now()]);
    }

    protected function tearDown(): void
    {
        foreach ($this->created as $path) Storage::disk('public_root')->delete($path);
        DB::rollBack();
        parent::tearDown();
    }

    private function admin(): array
    {
        return ['auth_user' => ['id' => 'sp-admin', 'role' => 'ADMINISTRATOR', 'source' => 'admin', 'fullName' => 'Admin Ejaan']];
    }

    private function attach(string $name, string $content): string
    {
        $path = 'uploads/attachments/sp-'.uniqid().'-'.$name;
        Storage::disk('public_root')->put($path, $content);
        $this->created[] = $path;
        $id = 'sp-att-'.uniqid();
        DB::table('attachment')->insert(['id' => $id, 'fileName' => $name, 'filePath' => '/'.$path, 'fileType' => 'application/octet-stream', 'userId' => 'sp-user', 'badanHukumId' => 'sp-job', 'createdAt' => now()]);

        return $id;
    }

    private function docx(string $text): string
    {
        $file = tempnam(sys_get_temp_dir(), 'docx');
        $zip = new ZipArchive;
        $zip->open($file, ZipArchive::OVERWRITE);
        $zip->addFromString('word/document.xml', '<w:document><w:body><w:p><w:r><w:t>'.$text.'</w:t></w:r></w:p></w:body></w:document>');
        $zip->close();
        $bytes = (string) file_get_contents($file);
        unlink($file);

        return $bytes;
    }

    private function fakeGemini(array $issues): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => json_encode(['issues' => $issues])]]]]]], 200)]);
    }

    public function test_docx_typos_are_reported_and_invented_ones_are_dropped(): void
    {
        $id = $this->attach('akta.docx', $this->docx('Penghadap bernama Budi menjual tanah kepda Ani di Jakarta.'));
        $this->fakeGemini([
            ['word' => 'kepda', 'suggestion' => 'kepada', 'context' => 'menjual tanah kepda Ani di Jakarta', 'reason' => 'Huruf hilang'],
            ['word' => 'Jakrta', 'suggestion' => 'Jakarta', 'context' => 'tinggal di Jakrta', 'reason' => 'Karangan Gemini'],
            ['word' => 'Budi', 'suggestion' => 'Budi', 'context' => 'bernama Budi menjual', 'reason' => 'Sama'],
        ]);

        $response = $this->withSession($this->admin())->postJson("/dashboard/attachments/{$id}/spellcheck")->assertOk();
        $this->assertSame(['kepda'], array_column($response->json('issues'), 'word'));
        Http::assertSent(fn ($request) => str_contains($request->body(), 'tanah kepda Ani') && ! str_contains($request->body(), 'inline_data'));
        $this->assertDatabaseHas('activitylog', ['activity' => 'SPELLCHECK_ATTACHMENT']);
    }

    public function test_pdf_is_sent_as_inline_file_with_page_numbers(): void
    {
        $id = $this->attach('surat.pdf', "%PDF-1.4\n%uji\n");
        $this->fakeGemini([['word' => 'adalh', 'suggestion' => 'adalah', 'context' => 'Ini adalh surat', 'reason' => 'Huruf hilang', 'page' => 2]]);

        $response = $this->withSession($this->admin())->postJson("/dashboard/attachments/{$id}/spellcheck")->assertOk();
        $this->assertSame(2, $response->json('issues.0.page'));
        Http::assertSent(fn ($request) => str_contains($request->body(), 'inline_data') && str_contains($request->body(), 'application\/pdf'));
    }

    public function test_unsupported_files_and_disabled_ai_are_rejected_without_calling_gemini(): void
    {
        Http::fake();
        $image = $this->attach('foto.jpg', 'x');
        $this->withSession($this->admin())->postJson("/dashboard/attachments/{$image}/spellcheck")->assertStatus(422);

        DB::table('app_settings')->where('settings_key', 'GLOBAL_APP_SETTINGS')->update(['settings_value' => json_encode(['gemini' => ['enabled' => false]])]);
        $docx = $this->attach('b.docx', $this->docx('Teks biasa.'));
        $this->withSession($this->admin())->postJson("/dashboard/attachments/{$docx}/spellcheck")->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'Gemini'));
        Http::assertNothingSent();
    }

    public function test_support_officer_cannot_use_it(): void
    {
        $id = $this->attach('c.docx', $this->docx('Teks.'));
        $this->withSession(['auth_user' => ['id' => 'sp-oo', 'role' => 'SUPPORT_OFFICER', 'source' => 'user', 'fullName' => 'SO']])->postJson("/dashboard/attachments/{$id}/spellcheck")->assertForbidden();
    }
}
