<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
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

        [$response, $model] = $this->generate($config['apiKey'], [
            'contents' => [['parts' => [...($file ? [['inline_data' => ['mime_type' => $file['mime'], 'data' => $file['data']]]] : []), ['text' => $prompt]]]],
            'generationConfig' => ['responseMimeType' => 'application/json', 'temperature' => $temperature],
        ], 60);

        if (! $response->successful()) {
            throw new \RuntimeException($this->failureMessage($response->status(), (string) data_get($response->json(), 'error.message', '')));
        }

        $decoded = json_decode((string) data_get($response->json(), 'candidates.0.content.parts.0.text', ''), true);
        if (! is_array($decoded)) {
            throw new \RuntimeException('Jawaban Gemini tidak dapat dibaca. Coba lagi.');
        }

        return ['model' => $model, 'data' => $decoded];
    }

    /**
     * Cek koneksi dengan permintaan generateContent kecil, jalur yang sama dengan fitur AI. Model dipilih otomatis; key kosong memakai yang tersimpan.
     * @return array{ok: bool, message: string}
     */
    public function check(?string $apiKey = null): array
    {
        $config = $this->config();
        $key = trim((string) $apiKey) !== '' ? trim((string) $apiKey) : $config['apiKey'];
        if ($key === '') return ['ok' => false, 'message' => 'API key belum diisi. Isi API key lalu cek koneksi lagi.'];
        try {
            [$response, $model] = $this->generate($key, ['contents' => [['parts' => [['text' => 'Balas: ok']]]], 'generationConfig' => ['maxOutputTokens' => 8]], 30);
        } catch (\Throwable) {
            return ['ok' => false, 'message' => 'Tidak dapat menjangkau server Google Gemini. Periksa koneksi internet server atau izin akses keluar ke generativelanguage.googleapis.com.'];
        }
        if (! $response->successful()) return ['ok' => false, 'message' => $this->failureMessage($response->status(), (string) data_get($response->json(), 'error.message', ''))];
        $note = $config['enabled'] ? '' : ' Fitur AI Gemini masih nonaktif; aktifkan dan simpan agar bisa dipakai.';

        return ['ok' => true, 'message' => 'Terhubung. API key valid, model dipilih otomatis: '.$model.'.'.$note];
    }

    /**
     * Daftar model yang boleh dicoba, terbaik dulu: Flash stabil terbaru, lalu Flash-Lite, lalu Pro (hanya rilis stabil yang mendukung generateContent).
     * Alias gemini-flash-latest selalu jadi cadangan terakhir. Model yang ditolak (404) dilewati selama 6 jam.
     * @return list<string>
     */
    private function candidates(string $key): array
    {
        $found = Cache::remember('gemini-models-'.md5($key), now()->addHours(6), function () use ($key) {
            try {
                $response = Http::withHeaders(['x-goog-api-key' => $key])->timeout(15)->get(rtrim((string) config('gemini.base_url'), '/').'/v1beta/models', ['pageSize' => 1000]);
            } catch (\Throwable) {
                return null;
            }
            if (! $response->successful()) return null;
            $tier = ['flash' => 0, 'flash-lite' => 1, 'pro' => 2];
            $stable = [];
            foreach ((array) $response->json('models') as $m) {
                $name = preg_replace('#^models/#', '', (string) ($m['name'] ?? ''));
                if (! in_array('generateContent', (array) ($m['supportedGenerationMethods'] ?? []), true) || ! preg_match('/^gemini-(\d+(?:\.\d+)?)-(flash|flash-lite|pro)$/', $name, $x)) continue;
                $stable[$name] = [$tier[$x[2]], -(float) $x[1]];
            }
            asort($stable);

            return array_keys($stable);
        });
        $list = array_values(array_filter($found ?? [], fn ($m) => ! Cache::has('gemini-bad-'.$m)));

        return [...$list, 'gemini-flash-latest'];
    }

    /** Coba model satu per satu sampai ada yang tersedia (404 = pindah ke berikutnya). @return array{0: \Illuminate\Http\Client\Response, 1: string} */
    private function generate(string $key, array $body, int $timeout): array
    {
        $response = null;
        $model = '';
        foreach ($this->candidates($key) as $model) {
            $response = Http::withHeaders(['x-goog-api-key' => $key])->timeout($timeout)
                ->post(rtrim((string) config('gemini.base_url'), '/').'/v1beta/models/'.$model.':generateContent', $body);
            if ($response->status() !== 404) break;
            Cache::put('gemini-bad-'.$model, 1, now()->addHours(6));
        }

        return [$response, $model];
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
