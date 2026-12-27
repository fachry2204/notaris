<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class KpiAiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        DB::beginTransaction();
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    private function admin(): array
    {
        return ['auth_user' => ['id' => 'kpi-ai-admin', 'role' => 'ADMINISTRATOR', 'source' => 'admin', 'fullName' => 'Admin KPI']];
    }

    private function setGemini(bool $enabled, ?string $apiKey): void
    {
        $settings = json_decode((string) DB::table('app_settings')->where('settings_key', 'GLOBAL_APP_SETTINGS')->value('settings_value'), true) ?: [];
        $settings['gemini'] = [
            'enabled' => $enabled,
            'model' => 'gemini-2.5-flash',
            'apiKey' => $apiKey === null ? '' : 'encrypted:'.Crypt::encryptString($apiKey),
        ];
        DB::table('app_settings')->updateOrInsert(
            ['settings_key' => 'GLOBAL_APP_SETTINGS'],
            ['id' => 'kpi-ai-settings', 'settings_value' => json_encode($settings), 'updated_at' => now(), 'created_at' => now()],
        );
    }

    private function fakeGemini(array $result): void
    {
        Http::fake([
            '*/v1beta/models?*' => Http::response(['models' => [['name' => 'models/gemini-2.5-flash', 'supportedGenerationMethods' => ['generateContent']]]]),
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => json_encode($result, JSON_UNESCAPED_UNICODE)]]]]],
            ], 200),
        ]);
    }

    public function test_kpi_assessment_sends_name_and_numbers_only_and_stores_result(): void
    {
        $this->setGemini(true, 'AIza-kpi-key');
        $this->fakeGemini([
            'ringkasan' => 'Ketepatan kerja berada di atas rata-rata periode ini.',
            'kekuatan' => ['Penyelesaian tugas konsisten'],
            'perbaikan' => ['Tinjau tugas yang melewati target'],
            'target' => ['Tidak ada tugas melewati target pada Desember'],
        ]);

        $this->withSession($this->admin())
            ->post('/dashboard/productivity/fx-u3/ai-assessment?start_date=2026-11-01&end_date=2026-11-30')
            ->assertSessionHasNoErrors();

        Http::assertSent(function ($request) {
            $body = $request->body();

            return str_contains($request->url(), 'gemini-2.5-flash:generateContent')
                && $request->hasHeader('x-goog-api-key', 'AIza-kpi-key')
                && ! str_contains($body, 'trackingCode')
                && ! str_contains($body, 'clientName')
                && ! str_contains($body, '"title"');
        });

        $key = 'KPI_AI_ASSESSMENT:fx-u3:2026-11-01:2026-11-30';
        $stored = json_decode((string) DB::table('app_settings')->where('settings_key', $key)->value('settings_value'), true);
        $this->assertSame('Ketepatan kerja berada di atas rata-rata periode ini.', $stored['result']['ringkasan']);
        $this->assertSame(['Tinjau tugas yang melewati target'], $stored['result']['perbaikan']);
        $this->assertArrayHasKey('skorKpi', $stored['payload']);
        $this->assertArrayHasKey('ringkasan', $stored['payload']);
    }

    public function test_kpi_assessment_needs_a_period_and_enabled_gemini(): void
    {
        $this->setGemini(false, null);
        Http::fake();

        $this->withSession($this->admin())->post('/dashboard/productivity/fx-u3/ai-assessment')->assertSessionHasErrors('ai');
        $this->withSession($this->admin())->post('/dashboard/productivity/fx-u3/ai-assessment?start_date=2026-11-01&end_date=2026-11-30')->assertSessionHasErrors('ai');
        Http::assertNothingSent();
    }

    public function test_staff_cannot_request_kpi_assessment(): void
    {
        $this->setGemini(true, 'AIza-kpi-key');
        Http::fake();

        $this->withSession(['auth_user' => ['id' => 'fx-u3', 'role' => 'STAFFADMIN', 'source' => 'user', 'fullName' => 'Dimas']])
            ->post('/dashboard/productivity/fx-u3/ai-assessment?start_date=2026-11-01&end_date=2026-11-30')
            ->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_kpi_page_shows_ai_state_to_managers(): void
    {
        $this->setGemini(true, 'AIza-kpi-key');

        $this->withSession($this->admin())->get('/dashboard/productivity/fx-u3?start_date=2025-01-01&end_date=2025-01-31')
            ->assertInertia(fn ($page) => $page->where('kpiAiConfigured', true)->where('kpiAi', null));
    }
}
