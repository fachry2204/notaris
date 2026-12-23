<?php

namespace Tests\Feature;

use Illuminate\Http\UploadedFile;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;
use ZipArchive;

class TypoCheckUploadTest extends TestCase
{
    use DatabaseTransactions;

    private function staff(): array
    {
        return ['auth_user' => ['id' => 'tc-staff', 'role' => 'STAFFADMIN', 'source' => 'user', 'fullName' => 'Staf Typo']];
    }

    private function docx(string $text): UploadedFile
    {
        $file = tempnam(sys_get_temp_dir(), 'docx');
        $zip = new ZipArchive;
        $zip->open($file, ZipArchive::OVERWRITE);
        $zip->addFromString('word/document.xml', '<w:document><w:body><w:p><w:r><w:t>'.$text.'</w:t></w:r></w:p></w:body></w:document>');
        $zip->close();

        return new UploadedFile($file, 'surat.docx', null, null, true);
    }

    public function test_employee_can_check_an_uploaded_document_without_it_being_stored(): void
    {
        $settings = json_decode((string) DB::table('app_settings')->where('settings_key', 'GLOBAL_APP_SETTINGS')->value('settings_value'), true) ?: [];
        $settings['gemini'] = ['enabled' => true, 'model' => 'gemini-2.5-flash', 'apiKey' => 'encrypted:'.Crypt::encryptString('kunci-uji')];
        DB::table('app_settings')->updateOrInsert(['settings_key' => 'GLOBAL_APP_SETTINGS'], ['id' => 'tc-settings', 'settings_value' => json_encode($settings), 'updated_at' => now(), 'created_at' => now()]);
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => json_encode(['issues' => [
            ['word' => 'kepda', 'suggestion' => 'kepada', 'context' => 'menjual tanah kepda Ani', 'reason' => 'Huruf hilang'],
            ['word' => 'Jakrta', 'suggestion' => 'Jakarta', 'context' => 'di Jakrta', 'reason' => 'Karangan'],
        ]])]]]]]], 200)]);

        $this->withSession($this->staff())->get('/dashboard/cek-typo')->assertOk();
        $before = DB::table('attachment')->count();
        $this->withSession($this->staff())->post('/dashboard/cek-typo', ['file' => $this->docx('Budi menjual tanah kepda Ani di Jakarta.')])
            ->assertOk()->assertJsonCount(1, 'issues')->assertJsonPath('issues.0.word', 'kepda');
        $this->assertSame($before, DB::table('attachment')->count());
        $this->assertTrue(DB::table('activitylog')->where('activity', 'SPELLCHECK_UPLOAD')->exists());
    }

    public function test_other_file_types_are_refused_and_login_is_required(): void
    {
        $this->withSession($this->staff())->postJson('/dashboard/cek-typo', ['file' => UploadedFile::fake()->create('foto.png', 10, 'image/png')])->assertStatus(422)->assertJsonValidationErrors('file');
    }

    public function test_login_is_required(): void
    {
        $this->get('/dashboard/cek-typo')->assertRedirect('/login');
    }
}
