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
    public function generateJson(string $prompt, float $temperature = 0.3): array
    {
        $config = $this->config();
        if (! $config['enabled'] || $config['apiKey'] === '') {
            throw new \RuntimeException('Fitur AI Gemini belum aktif atau API key belum diisi di Pengaturan → API Gemini.');
        }

        $response = Http::withHeaders(['x-goog-api-key' => $config['apiKey']])
            ->timeout(60)
            ->post('https://generativelanguage.googleapis.com/v1beta/models/'.$config['model'].':generateContent', [
                'contents' => [['parts' => [['text' => $prompt]]]],
                'generationConfig' => ['responseMimeType' => 'application/json', 'temperature' => $temperature],
            ]);

        if (! $response->successful()) {
            throw new \RuntimeException('Gemini belum dapat memberi penilaian (status '.$response->status().'). Coba lagi beberapa saat.');
        }

        $decoded = json_decode((string) data_get($response->json(), 'candidates.0.content.parts.0.text', ''), true);
        if (! is_array($decoded)) {
            throw new \RuntimeException('Jawaban Gemini tidak dapat dibaca. Coba lagi.');
        }

        return ['model' => $config['model'], 'data' => $decoded];
    }
}
