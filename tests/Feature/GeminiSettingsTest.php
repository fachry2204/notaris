<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class GeminiSettingsTest extends TestCase
{
    use DatabaseTransactions;

    private array $admin = ['auth_user' => ['id' => 'gemini-admin', 'username' => 'gemini-admin', 'fullName' => 'Admin AI', 'role' => 'ADMINISTRATOR', 'source' => 'admin']];

    public function test_settings_page_lists_only_configured_gemini_models(): void
    {
        $this->withSession($this->admin)->get('/dashboard/settings')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('geminiModels', config('gemini.models')));
    }

    private function settingsPayload(): array
    {
        $payload = $this->withSession($this->admin)->get('/dashboard/settings')->viewData('page')['props']['settings'];
        $payload['general'] = ['appName' => 'Notaris Digital', 'officeName' => 'Kantor Uji'];
        $payload['email']['enabled'] = false;
        $payload['whatsapp']['enabled'] = false;

        return $payload;
    }

    public function test_unknown_gemini_model_is_rejected(): void
    {
        $payload = $this->settingsPayload();
        $payload['gemini'] = ['enabled' => true, 'model' => 'model-tidak-ada', 'apiKey' => 'AIza-uji'];
        $this->withSession($this->admin)->put('/dashboard/settings', $payload)->assertSessionHasErrors('gemini.model');
    }

    public function test_gemini_api_key_is_stored_encrypted_and_never_sent_back_in_plain_text(): void
    {
        $payload = $this->settingsPayload();
        $payload['gemini'] = ['enabled' => true, 'model' => 'gemini-2.5-flash', 'apiKey' => 'AIza-rahasia-uji'];
        $this->withSession($this->admin)->put('/dashboard/settings', $payload)->assertSessionHasNoErrors();

        $stored = json_decode(DB::table('app_settings')->where('settings_key', 'GLOBAL_APP_SETTINGS')->value('settings_value'), true);
        $this->assertStringStartsWith('encrypted:', $stored['gemini']['apiKey']);
        $this->assertStringNotContainsString('AIza-rahasia-uji', json_encode($stored));

        $page = $this->withSession($this->admin)->get('/dashboard/settings');
        $page->assertInertia(fn ($inertia) => $inertia->where('settings.gemini.apiKey', '••••••••••••')->where('settings.gemini.model', 'gemini-2.5-flash'));
        $page->assertDontSee('AIza-rahasia-uji', false);
    }

    public function test_unchanged_mask_keeps_the_secret_blank_removes_it_and_new_text_replaces_it(): void
    {
        $mask = '••••••••••••';
        $payload = $this->settingsPayload();
        $payload['gemini'] = ['enabled' => true, 'model' => 'gemini-2.5-flash', 'apiKey' => 'AIza-rahasia-uji'];
        $this->withSession($this->admin)->put('/dashboard/settings', $payload)->assertSessionHasNoErrors();

        $payload['gemini']['apiKey'] = $mask; // form dikirim tanpa mengubah kolom rahasia
        $this->withSession($this->admin)->put('/dashboard/settings', $payload)->assertSessionHasNoErrors();
        $this->assertSame('AIza-rahasia-uji', app(\App\Services\GeminiClient::class)->config()['apiKey']);

        $payload['gemini']['apiKey'] = 'AIza-kunci-baru';
        $this->withSession($this->admin)->put('/dashboard/settings', $payload)->assertSessionHasNoErrors();
        $this->assertSame('AIza-kunci-baru', app(\App\Services\GeminiClient::class)->config()['apiKey']);

        $payload['gemini']['apiKey'] = '';
        $this->withSession($this->admin)->put('/dashboard/settings', $payload)->assertSessionHasNoErrors();
        $this->assertSame('', app(\App\Services\GeminiClient::class)->config()['apiKey']);
    }

    public function test_email_password_and_whatsapp_token_are_masked_too(): void
    {
        $payload = $this->settingsPayload();
        $payload['email'] = [...($payload['email'] ?? []), 'appPassword' => 'sandi-email-uji'];
        $payload['whatsapp'] = [...($payload['whatsapp'] ?? []), 'apiToken' => 'token-wa-uji'];
        $this->withSession($this->admin)->put('/dashboard/settings', $payload)->assertSessionHasNoErrors();

        $page = $this->withSession($this->admin)->get('/dashboard/settings');
        $page->assertInertia(fn ($inertia) => $inertia->where('settings.email.appPassword', '••••••••••••')->where('settings.whatsapp.apiToken', '••••••••••••'));
        $page->assertDontSee('sandi-email-uji', false)->assertDontSee('token-wa-uji', false);

        $stored = json_decode(DB::table('app_settings')->where('settings_key', 'GLOBAL_APP_SETTINGS')->value('settings_value'), true);
        $this->assertStringStartsWith('encrypted:', $stored['email']['appPassword']);
        $this->assertStringStartsWith('encrypted:', $stored['whatsapp']['apiToken']);
    }
}
