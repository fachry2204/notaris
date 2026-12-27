<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GeminiConnectionCheckTest extends TestCase
{
    use DatabaseTransactions;

    private function check(array $data)
    {
        return $this->withSession(['auth_user' => ['id' => 'gm-admin', 'role' => 'ADMINISTRATOR', 'source' => 'admin', 'fullName' => 'Admin']])->postJson('/dashboard/settings/test-gemini', $data);
    }

    private function models(array $names): array
    {
        return ['models' => array_map(fn ($n) => ['name' => 'models/'.$n, 'supportedGenerationMethods' => ['generateContent']], $names)];
    }

    public function test_model_is_chosen_automatically_and_skips_retired_models(): void
    {
        Http::fake([
            '*/v1beta/models?*' => Http::response($this->models(['gemini-2.5-flash-lite', 'gemini-2.5-flash', 'gemini-3.5-flash', 'gemini-3.5-flash-preview-05', 'gemini-2.5-pro'])),
            '*gemini-3.5-flash:generateContent' => Http::response(['error' => ['message' => 'no longer available']], 404),
            '*gemini-2.5-flash:generateContent' => Http::response(['candidates' => [['content' => ['parts' => [['text' => 'ok']]]]]]),
        ]);
        $this->check(['apiKey' => 'AIzaTes'])->assertOk()->assertJsonPath('ok', true)->assertJsonFragment(['message' => 'Terhubung. API key valid, model dipilih otomatis: gemini-2.5-flash. Fitur AI Gemini masih nonaktif; aktifkan dan simpan agar bisa dipakai.']);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'gemini-3.5-flash:generateContent')); // versi terbaru dicoba lebih dulu
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'preview'));
    }

    public function test_connection_check_reports_each_failure(): void
    {
        Http::fake([
            '*/v1beta/models?*' => Http::response($this->models(['gemini-2.5-flash'])),
            '*gemini-2.5-flash:generateContent' => Http::sequence()
                ->push(['error' => ['message' => 'API key not valid']], 400)
                ->push(['error' => ['message' => 'quota']], 429)
                ->pushFailedConnection(),
            '*gemini-flash-latest:generateContent' => Http::response(['error' => ['message' => 'quota']], 429),
        ]);
        $this->check(['apiKey' => 'salah'])->assertStatus(422)->assertJsonFragment(['message' => 'API key Gemini tidak valid atau tidak punya izin. Periksa di Pengaturan → API Gemini.']);
        \Illuminate\Support\Facades\Cache::flush();
        $this->check(['apiKey' => 'AIzaTes'])->assertStatus(422)->assertJsonPath('ok', false);
        \Illuminate\Support\Facades\Cache::flush();
        $this->check(['apiKey' => 'AIzaTes'])->assertStatus(422)->assertJsonPath('ok', false); // server tidak terjangkau
    }

    public function test_empty_key_without_saved_key_is_reported_and_staff_is_refused(): void
    {
        Http::fake();
        $this->check(['apiKey' => ''])->assertStatus(422)->assertJsonPath('message', 'API key belum diisi. Isi API key lalu cek koneksi lagi.');
        Http::assertNothingSent();
        $this->withSession(['auth_user' => ['id' => 's', 'role' => 'STAFFADMIN', 'fullName' => 'S']])->postJson('/dashboard/settings/test-gemini', ['apiKey' => 'x'])->assertRedirect();
    }
}
