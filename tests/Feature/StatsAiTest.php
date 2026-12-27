<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class StatsAiTest extends TestCase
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
        return ['auth_user' => ['id' => 'stats-ai-admin', 'role' => 'ADMINISTRATOR', 'source' => 'admin', 'fullName' => 'Admin Statistik']];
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
            ['id' => 'stats-ai-settings', 'settings_value' => json_encode($settings), 'updated_at' => now(), 'created_at' => now()],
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

    private function keysOf(array $value): array
    {
        $keys = [];
        foreach ($value as $key => $item) {
            if (is_string($key)) {
                $keys[] = $key;
            }
            if (is_array($item)) {
                $keys = array_merge($keys, $this->keysOf($item));
            }
        }

        return $keys;
    }

    public function test_statistik_page_shows_finance_attendance_and_ai_state(): void
    {
        $this->setGemini(false, null);

        $this->withSession($this->admin())->get('/dashboard/stats')->assertInertia(fn ($page) => $page
            ->has('insights.keuangan.pemasukan')
            ->has('insights.keuangan.piutangJumlah')
            ->has('insights.kehadiranBulanIni.hadirBulanIni')
            ->where('aiConfigured', false)
            ->where('aiAssessment', null));
    }

    public function test_assessment_sends_only_aggregates_and_stores_the_result(): void
    {
        $this->setGemini(true, 'AIza-test-key');
        $this->fakeGemini([
            'ringkasan' => 'Penyelesaian berkas berjalan baik bulan ini.',
            'kekuatan' => ['Tingkat penyelesaian stabil'],
            'risiko' => ['Keterlambatan kecil pada PPAT'],
            'rekomendasi' => ['Tinjau tenggat PPAT setiap Senin'],
        ]);

        $this->withSession($this->admin())->post('/dashboard/stats/ai-assessment')->assertSessionHasNoErrors();

        Http::assertSent(function ($request) {
            $body = $request->body();

            return str_contains($request->url(), 'gemini-2.5-flash:generateContent')
                && $request->hasHeader('x-goog-api-key', 'AIza-test-key')
                && ! str_contains($body, 'clientName')
                && ! str_contains($body, 'trackingCode');
        });

        $stored = json_decode((string) DB::table('app_settings')->where('settings_key', 'STATS_AI_ASSESSMENT')->value('settings_value'), true);
        $this->assertSame('Penyelesaian berkas berjalan baik bulan ini.', $stored['result']['ringkasan']);
        $this->assertSame(['Tingkat penyelesaian stabil'], $stored['result']['kekuatan']);

        $forbidden = ['name', 'clientName', 'title', 'trackingCode', 'fullName', 'email', 'username', 'photoPath', 'ktpPath'];
        $this->assertEmpty(array_intersect($forbidden, $this->keysOf($stored['payload'])));
        $this->assertArrayHasKey('keuangan', $stored['payload']);
        $this->assertArrayHasKey('kehadiranBulanIni', $stored['payload']);
    }

    public function test_assessment_needs_enabled_gemini_and_key(): void
    {
        $this->setGemini(false, null);
        Http::fake();

        $this->withSession($this->admin())->post('/dashboard/stats/ai-assessment')->assertSessionHasErrors('ai');
        Http::assertNothingSent();
    }

    public function test_staff_cannot_request_statistik_assessment(): void
    {
        $this->setGemini(true, 'AIza-test-key');
        Http::fake();

        $this->withSession(['auth_user' => ['id' => 'stats-ai-staff', 'role' => 'STAFFADMIN', 'source' => 'user', 'fullName' => 'Staf Uji']])
            ->post('/dashboard/stats/ai-assessment')
            ->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_gemini_failures_explain_what_to_do(): void
    {
        $cases = [
            [400, ['error' => ['code' => 400, 'message' => 'API key not valid. Please pass a valid API key.']], 'API key Gemini tidak valid'],
            [403, ['error' => ['code' => 403, 'message' => 'denied']], 'API key Gemini tidak valid'],
            [404, ['error' => ['code' => 404, 'message' => 'model not found']], 'Model Gemini yang dipilih tidak tersedia'],
            [429, ['error' => ['code' => 429, 'message' => 'quota']], 'Kuota Gemini habis'],
            [500, ['error' => ['code' => 500, 'message' => 'oops']], 'status 500'],
        ];
        foreach ($cases as [$status, $body, $expected]) {
            $this->flushSession();
            $this->setGemini(true, 'unit-test-key');
            Http::swap(new \Illuminate\Http\Client\Factory()); // stub lama tidak boleh menimpa stub kasus ini
            Http::fake(['generativelanguage.googleapis.com/*' => Http::response($body, $status)]);

            $response = $this->withSession($this->admin())->post('/dashboard/stats/ai-assessment');
            $response->assertSessionHasErrors('ai');
            $this->assertStringContainsString($expected, (string) session('errors')->first('ai'));
        }
    }
}
