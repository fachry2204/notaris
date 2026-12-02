<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DocumentAccountVisibilityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        DB::beginTransaction();
        DB::table('user')->insert(['id' => 'acc-pic', 'username' => 'acc-pic', 'email' => 'acc-pic@example.invalid', 'fullName' => 'PIC Rekening', 'passwordHash' => 'unused', 'role' => 'STAFFADMIN', 'isActive' => 1, 'createdAt' => now(), 'updatedAt' => now()]);
        DB::table('quotation')->insert(['id' => 'acc-q', 'quotationNumber' => 'ACC/Q/1', 'picUserId' => 'acc-pic', 'subject' => 'Uji Rekening', 'quotationDate' => '2026-12-01', 'status' => 'Diterbitkan']);
        DB::table('quotation_item')->insert(['id' => 'acc-qi', 'quotationId' => 'acc-q', 'description' => 'Uji', 'quantity' => 1, 'unit' => 'item', 'unitPrice' => 1000, 'total' => 1000, 'sortOrder' => 1]);
        DB::table('invoice')->insert(['id' => 'acc-inv', 'invoiceNumber' => 'ACC/INV/1', 'quotationId' => 'acc-q', 'amount' => 1000, 'status' => 'Belum Bayar', 'date' => '2026-12-01', 'createdAt' => now(), 'updatedAt' => now()]);
        DB::table('invoice_item')->insert(['id' => 'acc-ii', 'invoiceId' => 'acc-inv', 'description' => 'Uji', 'quantity' => 1, 'unit' => 'item', 'unitPrice' => 1000, 'total' => 1000, 'sortOrder' => 1]);
        $settings = ['finance' => ['bankName' => 'BCA', 'accountNumber' => '1234567890', 'accountName' => 'Kantor Uji']];
        DB::table('app_settings')->updateOrInsert(['settings_key' => 'GLOBAL_APP_SETTINGS'], ['id' => 'acc-settings', 'settings_value' => json_encode($settings), 'updated_at' => now(), 'created_at' => now()]);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    private function admin(): array
    {
        return ['auth_user' => ['id' => 'acc-admin', 'role' => 'ADMINISTRATOR', 'source' => 'admin', 'fullName' => 'Admin Rekening']];
    }

    private function setShowAccount(bool $quotation, bool $invoice): void
    {
        $settings = json_decode((string) DB::table('app_settings')->where('settings_key', 'GLOBAL_APP_SETTINGS')->value('settings_value'), true);
        $settings['finance']['showAccountQuotation'] = $quotation;
        $settings['finance']['showAccountInvoice'] = $invoice;
        DB::table('app_settings')->where('settings_key', 'GLOBAL_APP_SETTINGS')->update(['settings_value' => json_encode($settings)]);
    }

    public function test_account_is_shown_by_default_on_quotation_and_invoice_print(): void
    {
        $this->withSession($this->admin())->get('/print/quotation/acc-q')
            ->assertInertia(fn (Assert $page) => $page->where('finance.showAccount', true)->where('finance.accountNumber', '1234567890'));
        $this->withSession($this->admin())->get('/print/invoice/acc-inv')
            ->assertInertia(fn (Assert $page) => $page->where('finance.showAccount', true));
    }

    public function test_each_document_has_its_own_switch(): void
    {
        $this->setShowAccount(false, true);
        $this->withSession($this->admin())->get('/print/quotation/acc-q')
            ->assertInertia(fn (Assert $page) => $page->where('finance.showAccount', false));
        $this->withSession($this->admin())->get('/print/invoice/acc-inv')
            ->assertInertia(fn (Assert $page) => $page->where('finance.showAccount', true));

        $this->setShowAccount(true, false);
        $this->withSession($this->admin())->get('/print/quotation/acc-q')
            ->assertInertia(fn (Assert $page) => $page->where('finance.showAccount', true));
        $this->withSession($this->admin())->get('/print/invoice/acc-inv')
            ->assertInertia(fn (Assert $page) => $page->where('finance.showAccount', false));
    }

    public function test_legacy_single_switch_still_applies_until_the_new_switches_are_saved(): void
    {
        $settings = json_decode((string) DB::table('app_settings')->where('settings_key', 'GLOBAL_APP_SETTINGS')->value('settings_value'), true);
        $settings['finance']['showAccount'] = false;
        DB::table('app_settings')->where('settings_key', 'GLOBAL_APP_SETTINGS')->update(['settings_value' => json_encode($settings)]);
        $this->withSession($this->admin())->get('/print/quotation/acc-q')
            ->assertInertia(fn (Assert $page) => $page->where('finance.showAccount', false));
        $this->withSession($this->admin())->get('/print/invoice/acc-inv')
            ->assertInertia(fn (Assert $page) => $page->where('finance.showAccount', false));
    }

    public function test_settings_save_the_switch(): void
    {
        $admin = $this->admin();
        $payload = $this->withSession($admin)->get('/dashboard/settings')->assertOk()->viewData('page')['props']['settings'];
        $payload['finance']['showAccountQuotation'] = false;
        $payload['finance']['showAccountInvoice'] = true;
        $payload['general'] = ['appName' => 'Notaris Uji', 'officeName' => 'Kantor Uji'];
        $this->withSession($admin)->putJson('/dashboard/settings', $payload)->assertRedirect();

        $saved = json_decode((string) DB::table('app_settings')->where('settings_key', 'GLOBAL_APP_SETTINGS')->value('settings_value'), true);
        $this->assertFalse($saved['finance']['showAccountQuotation']);
        $this->assertTrue($saved['finance']['showAccountInvoice']);
        $this->withSession($admin)->get('/print/quotation/acc-q')
            ->assertInertia(fn (Assert $page) => $page->where('finance.showAccount', false));
    }
}
