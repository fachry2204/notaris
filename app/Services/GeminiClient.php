<?php

namespace App\Services;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * Satu pintu ke Gemini: membaca API key dan model dari Pengaturan, lalu meminta jawaban JSON.
 * Setiap fitur AI menyusun payload-nya sendiri, sehingga data yang dikirim tetap terbatas.
 */
class GeminiClient
{
    /** @return array{enabled: bool, model: string, apiKey: string} */
    public function config(): array
    {
        $raw = json_decode((string) DB::table('app_settings')->where('settings_key', StatsInsightService::SETTINGS_KEY)->value('settings_value'), true) ?: [];
        $gemini = is_array($raw['gemini'] ?? null) ? $raw['gemini'] : [];

        $key = (string) ($gemini['apiKey'] ?? '');
        if (str_starts_with($key, 'encrypted:')) {
            try {
                $key = Crypt::decryptString(substr($key, 10));
            } catch (\Throwable) {
                $key = '';
            }
        }

        $model = (string) ($gemini['model'] ?? config('gemini.default_model'));
        if (! array_key_exists($model, config('gemini.models', []))) {
            $model = (string) config('gemini.default_model');
        }

        return ['enabled' => (bool) ($gemini['enabled'] ?? false), 'model' => $model, 'apiKey' => $key];
    }

    public function isConfigured(): bool
    {
        $config = $this->config();

        return $config['enabled'] && $config['apiKey'] !== '';
    }

    /** @return array{model: string, data: array} */
    /** @param array{mime: string, data: string}|null $file berkas (data base64) yang dibaca Gemini bersama prompt */
    public function generateJson(string $prompt, float $temperature = 0.3, ?array $file = null): array
    {
        $config = $this->config();
        if (! $config['enabled'] || $config['apiKey'] === '') {
            throw new \RuntimeException('Fitur AI Gemini belum aktif atau API key belum diisi di Pengaturan → API Gemini.');
        }

        $response = Http::withHeaders(['x-goog-api-key' => $config['apiKey']])
            ->timeout(60)
            ->post(rtrim((string) config('gemini.base_url'), '/').'/v1beta/models/'.$config['model'].':generateContent', [
                'contents' => [['parts' => [...($file ? [['inline_data' => ['mime_type' => $file['mime'], 'data' => $file['data']]]] : []), ['text' => $prompt]]]],
                'generationConfig' => ['responseMimeType' => 'application/json', 'temperature' => $temperature],
            ]);

        if (! $response->successful()) {
            throw new \RuntimeException($this->failureMessage($response->status(), (string) data_get($response->json(), 'error.message', '')));
        }

        $decoded = json_decode((string) data_get($response->json(), 'candidates.0.content.parts.0.text', ''), true);
        if (! is_array($decoded)) {
            throw new \RuntimeException('Jawaban Gemini tidak dapat dibaca. Coba lagi.');
        }

        return ['model' => $config['model'], 'data' => $decoded];
    }

    /**
     * Cek koneksi dengan permintaan generateContent kecil, jalur yang sama dengan fitur AI (memakai beberapa token saja). Key/model kosong memakai yang tersimpan.
     * @return array{ok: bool, message: string}
     */
    public function check(?string $apiKey = null, ?string $model = null): array
    {
        $config = $this->config();
        $key = trim((string) $apiKey) !== '' ? trim((string) $apiKey) : $config['apiKey'];
        $model = $model && array_key_exists($model, config('gemini.models', [])) ? $model : $config['model'];
        if ($key === '') return ['ok' => false, 'message' => 'API key belum diisi. Isi API key lalu cek koneksi lagi.'];
        try {
            $response = Http::withHeaders(['x-goog-api-key' => $key])->timeout(30)->post(rtrim((string) config('gemini.base_url'), '/').'/v1beta/models/'.$model.':generateContent', ['contents' => [['parts' => [['text' => 'Balas: ok']]]], 'generationConfig' => ['maxOutputTokens' => 8]]);
        } catch (\Throwable) {
            return ['ok' => false, 'message' => 'Tidak dapat menjangkau server Google Gemini. Periksa koneksi internet server atau izin akses keluar ke generativelanguage.googleapis.com.'];
        }
        if (! $response->successful()) return ['ok' => false, 'message' => $this->failureMessage($response->status(), (string) data_get($response->json(), 'error.message', ''))];
        $note = $config['enabled'] ? '' : ' Fitur AI Gemini masih nonaktif; aktifkan dan simpan agar bisa dipakai.';

        return ['ok' => true, 'message' => 'Terhubung. API key valid dan model '.$model.' tersedia.'.$note];
    }

    /** Pesan yang menjelaskan tindakan yang perlu dilakukan, bukan sekadar kode status. */
    private function failureMessage(int $status, string $apiMessage): string
    {
        return match (true) {
            in_array($status, [401, 403], true), $status === 400 && stripos($apiMessage, 'API key') !== false => 'API key Gemini tidak valid atau tidak punya izin. Periksa di Pengaturan → API Gemini.',
            $status === 404 => 'Model Gemini yang dipilih tidak tersedia. Pilih model lain di Pengaturan → API Gemini.'.($apiMessage !== '' ? ' (Pesan Google: '.mb_substr($apiMessage, 0, 200).')' : ''),
            $status === 429 => 'Kuota Gemini habis atau terlalu banyak permintaan. Coba lagi beberapa saat atau periksa kuota API key.',
            default => 'Gemini belum dapat memberi penilaian (status '.$status.'). Coba lagi beberapa saat.',
        };
    }
}
