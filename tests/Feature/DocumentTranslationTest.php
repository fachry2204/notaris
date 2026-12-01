<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DocumentTranslationTest extends TestCase
{
    private const SUBJECT = 'AKTA PERNYATAAN WARIS & KETERANGAN HAK WARIS';
    private const ITEM = 'AKTA PERNYATAAN WARIS + KETERANGAN HAK WARIS';
    private const NOTES = "INCLUDE :\n- Akta pernyataan waris";
    private const TERMS = '- Apabila akan lanjut proses diwajibkan DP 50 % dari total pembayaran,';

    protected function setUp(): void
    {
        parent::setUp();
        DB::beginTransaction();
        Cache::forget('document_translation_failed');
        DB::table('user')->insert(['id' => 'tr-pic', 'username' => 'tr-pic', 'email' => 'tr-pic@example.invalid', 'fullName' => 'PIC Terjemahan', 'passwordHash' => 'unused', 'role' => 'STAFFADMIN', 'isActive' => 1, 'updatedAt' => now()]);
        DB::table('quotation')->insert(['id' => 'tr-q', 'picUserId' => 'tr-pic', 'quotationNumber' => 'TR/Q/1', 'subject' => self::SUBJECT, 'notes' => self::NOTES, 'terms' => self::TERMS, 'quotationDate' => '2026-01-01', 'status' => 'Diterbitkan']);
        DB::table('quotation_item')->insert(['id' => 'tr-qi', 'quotationId' => 'tr-q', 'description' => self::ITEM, 'quantity' => 1, 'unit' => 'item', 'unitPrice' => 1000, 'total' => 1000, 'sortOrder' => 1]);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    private function admin(): array
    {
        return ['auth_user' => ['id' => 'tr-admin', 'role' => 'ADMINISTRATOR', 'source' => 'admin', 'fullName' => 'Admin Terjemahan']];
    }

    private function enableGemini(): void
    {
        $settings = ['gemini' => ['enabled' => true, 'model' => 'gemini-2.5-flash', 'apiKey' => 'encrypted:'.Crypt::encryptString('test-key')]];
        DB::table('app_settings')->updateOrInsert(['settings_key' => 'GLOBAL_APP_SETTINGS'], ['id' => 'tr-settings', 'settings_value' => json_encode($settings), 'updated_at' => now(), 'created_at' => now()]);
    }

    private function fakeGemini(array $translations): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => json_encode(['translations' => $translations])]]]]]], 200)]);
    }

    public function test_english_print_translates_free_text_with_gemini_and_stores_it(): void
    {
        $this->enableGemini();
        // Urutan teks: judul, catatan, syarat, deskripsi item.
        $this->fakeGemini(['INHERITANCE STATEMENT DEED', "INCLUDE:\n- Inheritance statement deed", 'A 50% down payment is required.', 'INHERITANCE STATEMENT DEED + HEIR RIGHTS CERTIFICATE']);

        $this->withSession($this->admin())->get('/print/quotation/tr-q?lang=en')
            ->assertInertia(fn (Assert $page) => $page
                ->where('translations.'.self::SUBJECT, 'INHERITANCE STATEMENT DEED')
                ->where('translations.'.self::ITEM, 'INHERITANCE STATEMENT DEED + HEIR RIGHTS CERTIFICATE'));
        $this->assertSame(4, DB::table('document_translations')->count());

        // Cetak berikutnya memakai terjemahan tersimpan tanpa memanggil Gemini lagi.
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([], 500)]);
        $this->withSession($this->admin())->get('/print/quotation/tr-q?lang=en')
            ->assertInertia(fn (Assert $page) => $page->where('translations.'.self::SUBJECT, 'INHERITANCE STATEMENT DEED'));
        Http::assertNothingSent();
    }

    public function test_indonesian_print_never_calls_gemini(): void
    {
        $this->enableGemini();
        Http::fake();
        $this->withSession($this->admin())->get('/print/quotation/tr-q')->assertOk();
        Http::assertNothingSent();
        $this->assertSame(0, DB::table('document_translations')->count());
    }

    public function test_failure_falls_back_to_original_text_and_lists_untranslated_rows(): void
    {
        $this->enableGemini();
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([], 429)]);

        $this->withSession($this->admin())->get('/print/quotation/tr-q?lang=en')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('translations', 0));

        $this->withSession($this->admin())->get('/dashboard/quotation/tr-q')
            ->assertInertia(fn (Assert $page) => $page
                ->has('translations', 4)
                ->where('translations.0.source', self::SUBJECT)
                ->where('translations.0.translation', null)
                ->where('translationAi', true));
    }

    public function test_manual_translation_is_used_in_print_and_status_and_can_be_cleared(): void
    {
        $this->withSession($this->admin())->post('/dashboard/terjemahan', ['source' => self::SUBJECT, 'translation' => 'INHERITANCE STATEMENT DEED'])->assertRedirect();

        $this->withSession($this->admin())->get('/print/quotation/tr-q')
            ->assertInertia(fn (Assert $page) => $page->where('translations.'.self::SUBJECT, 'INHERITANCE STATEMENT DEED'));
        $this->withSession($this->admin())->get('/dashboard/quotation/tr-q')
            ->assertInertia(fn (Assert $page) => $page->where('translations.0.origin', 'manual'));

        $this->withSession($this->admin())->post('/dashboard/terjemahan', ['source' => self::SUBJECT, 'translation' => ''])->assertRedirect();
        $this->assertSame(0, DB::table('document_translations')->count());
    }

    public function test_auto_button_reports_why_gemini_failed(): void
    {
        $this->withSession($this->admin())->post('/dashboard/terjemahan/otomatis', ['type' => 'quotation', 'id' => 'tr-q'])
            ->assertSessionHasErrors('translation');

        $this->enableGemini();
        $this->fakeGemini(['A', 'B', 'C', 'D']);
        $this->withSession($this->admin())->post('/dashboard/terjemahan/otomatis', ['type' => 'quotation', 'id' => 'tr-q'])
            ->assertSessionHasNoErrors();
        $this->assertSame(4, DB::table('document_translations')->count());
    }

    public function test_invoice_print_includes_translations_for_items_and_terms(): void
    {
        DB::table('invoice')->insert(['id' => 'tr-inv', 'invoiceNumber' => 'TR/INV/1', 'quotationId' => 'tr-q', 'amount' => 1000, 'status' => 'Belum Dibayar', 'description' => self::TERMS, 'date' => '2026-01-02', 'updatedAt' => now()]);
        DB::table('invoice_item')->insert(['id' => 'tr-ii', 'invoiceId' => 'tr-inv', 'description' => self::ITEM, 'quantity' => 1, 'unit' => 'item', 'unitPrice' => 1000, 'total' => 1000, 'sortOrder' => 1]);
        $this->withSession($this->admin())->post('/dashboard/terjemahan', ['source' => self::ITEM, 'translation' => 'ITEM EN'])->assertRedirect();

        $this->withSession($this->admin())->get('/print/invoice/tr-inv?lang=en')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('translations.'.self::ITEM, 'ITEM EN'));
    }
}
