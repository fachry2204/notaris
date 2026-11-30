<?php

namespace App\Services;

use App\Support\JobDateRange;
use Illuminate\Support\Facades\DB;

/**
 * Penilaian AI untuk Detail KPI pegawai. Yang dikirim hanya nama, peran,
 * periode, skor KPI beserta komponennya, dan jumlah berkas, tugas, serta lembur.
 * Judul berkas, nama client, nomor berkas, dan isi tugas tidak ikut dikirim.
 */
class KpiAiService
{
    public function __construct(private GeminiClient $gemini)
    {
    }

    public function assess(array $employee, array $kpiScore, array $counts, JobDateRange $range): array
    {
        $payload = [
            'periode' => $range->filters(),
            'pegawai' => [
                'nama' => (string) ($employee['fullName'] ?? $employee['username'] ?? ''),
                'peran' => (string) ($employee['role'] ?? ''),
            ],
            'skorKpi' => [
                'total' => $kpiScore['score'] ?? null,
                'komponen' => array_map(fn ($item) => [
                    'nama' => $item['label'],
                    'bobotPersen' => $item['weight'],
                    'skorPersen' => $item['score'],
                    'pembilang' => $item['numerator'],
                    'penyebut' => $item['denominator'],
                ], $kpiScore['components'] ?? []),
            ],
            'ringkasan' => $counts,
        ];

        $ai = $this->gemini->generateJson($this->prompt($payload));
        $decoded = $ai['data'];
        $list = fn ($value) => array_values(array_filter(array_map(fn ($item) => trim((string) $item), (array) ($value ?? [])), fn ($item) => $item !== ''));

        $stored = [
            'generatedAt' => now()->toIso8601String(),
            'model' => $ai['model'],
            'filters' => $range->filters(),
            'payload' => $payload,
            'result' => [
                'ringkasan' => trim((string) ($decoded['ringkasan'] ?? '')),
                'kekuatan' => $list($decoded['kekuatan'] ?? []),
                'perbaikan' => $list($decoded['perbaikan'] ?? []),
                'target' => $list($decoded['target'] ?? []),
            ],
        ];

        DB::table('app_settings')->updateOrInsert(
            ['settings_key' => $this->key((string) ($employee['id'] ?? ''), $range)],
            ['id' => substr(md5($this->key((string) ($employee['id'] ?? ''), $range)), 0, 32), 'settings_value' => json_encode($stored, JSON_UNESCAPED_UNICODE), 'updated_at' => now(), 'created_at' => now()],
        );

        return $stored;
    }

    public function last(string $employeeId, JobDateRange $range): ?array
    {
        $raw = DB::table('app_settings')->where('settings_key', $this->key($employeeId, $range))->value('settings_value');

        return $raw ? (json_decode((string) $raw, true) ?: null) : null;
    }

    private function key(string $employeeId, JobDateRange $range): string
    {
        return 'KPI_AI_ASSESSMENT:'.$employeeId.':'.($range->start?->toDateString() ?? 'all').':'.($range->end?->toDateString() ?? 'all');
    }

    private function prompt(array $payload): string
    {
        return "Anda membantu pimpinan kantor notaris menilai kinerja pegawai berdasarkan data KPI berikut.\n"
            ."Balas hanya JSON dengan kunci: ringkasan (string, 2 sampai 3 kalimat), kekuatan (array 2 sampai 3 string), "
            ."perbaikan (array 2 sampai 3 string berupa tindakan konkret), target (array 1 sampai 2 string berupa target yang terukur untuk periode berikutnya).\n"
            ."Gunakan hanya angka dalam data. Jika data tidak cukup (skor null atau jumlah nol), katakan itu dan jangan menilai lebih jauh. "
            ."Jangan menyimpulkan penyebab pribadi. Nilai hanya dari data kerja dan kehadiran. Tulis dalam bahasa Indonesia yang singkat dan sopan. "
            ."Penilaian ini bahan evaluasi, bukan keputusan.\n\nData:\n"
            .json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    }
}
