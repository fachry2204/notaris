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

    public function test_connection_check_reports_each_outcome(): void
    {
        Http::fake(['*' => Http::sequence()
            ->push(['name' => 'models/gemini-2.5-flash'], 200)
            ->push(['error' => ['message' => 'API key not valid']], 400)
            ->push(['error' => ['message' => 'not found']], 404)
            ->push(['error' => ['message' => 'quota']], 429)
            ->pushFailedConnection()]);

        $this->check(['apiKey' => 'AIzaTes', 'model' => 'gemini-2.5-flash'])->assertOk()->assertJsonPath('ok', true);
        $this->check(['apiKey' => 'salah'])->assertStatus(422)->assertJsonPath('ok', false)->assertJsonFragment(['message' => 'API key Gemini tidak valid atau tidak punya izin. Periksa di Pengaturan → API Gemini.']);
        $this->check(['apiKey' => 'AIzaTes'])->assertStatus(422)->assertJsonFragment(['message' => 'Model Gemini yang dipilih tidak tersedia. Pilih model lain di Pengaturan → API Gemini. (Pesan Google: not found)']);
        $this->check(['apiKey' => 'AIzaTes'])->assertStatus(422)->assertJsonPath('ok', false);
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
