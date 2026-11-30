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

    public function test_gemini_api_key_is_stored_encrypted_and_read_back_in_plain_text_for_the_form(): void
    {
        $payload = $this->settingsPayload();
        $payload['gemini'] = ['enabled' => true, 'model' => 'gemini-2.5-flash', 'apiKey' => 'AIza-rahasia-uji'];
        $this->withSession($this->admin)->put('/dashboard/settings', $payload)->assertSessionHasNoErrors();

        $stored = json_decode(DB::table('app_settings')->where('settings_key', 'GLOBAL_APP_SETTINGS')->value('settings_value'), true);
        $this->assertStringStartsWith('encrypted:', $stored['gemini']['apiKey']);
        $this->assertStringNotContainsString('AIza-rahasia-uji', json_encode($stored));

        $this->withSession($this->admin)->get('/dashboard/settings')
            ->assertInertia(fn ($page) => $page->where('settings.gemini.apiKey', 'AIza-rahasia-uji')->where('settings.gemini.model', 'gemini-2.5-flash'));
    }
}
