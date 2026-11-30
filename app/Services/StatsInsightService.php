<?php

namespace App\Services;

use App\Support\JobDateRange;
use Carbon\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * Ringkasan statistik untuk halaman Statistik dan penilaian AI Gemini.
 * Hanya angka agregat yang disusun. Tidak ada nama client, nomor berkas,
 * judul berkas, atau nama pegawai yang masuk ke payload.
 */
class StatsInsightService
{
    public const SETTINGS_KEY = 'GLOBAL_APP_SETTINGS';
    public const ASSESSMENT_KEY = 'STATS_AI_ASSESSMENT';

    private const TABLES = [
        'badan_hukum' => 'Badan Hukum/Usaha',
        'non_badan_hukum' => 'Non Badan Hukum',
        'ppat' => 'PPAT',
    ];

    /** @return array{enabled: bool, model: string, apiKey: string} */
    public function geminiConfig(): array
    {
        $raw = json_decode((string) DB::table('app_settings')->where('settings_key', self::SETTINGS_KEY)->value('settings_value'), true) ?: [];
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
        $config = $this->geminiConfig();

        return $config['enabled'] && $config['apiKey'] !== '';
    }

    /** Ringkasan angka agregat untuk periode yang dipilih. */
    public function aggregate(JobDateRange $range): array
    {
        $monthly = [];
        foreach ($range->months() as $date) {
            $monthly[$date->format('Y-m')] = ['bulan' => $date->format('Y-m'), 'masuk' => 0, 'selesai' => 0];
        }

        $statuses = [];
        $categories = [];
        $priorities = ['LOW' => 0, 'MEDIUM' => 0, 'HIGH' => 0, 'URGENT' => 0];
        $completionDays = [];

        foreach (self::TABLES as $table => $label) {
            $category = ['kategori' => $label, 'total' => 0, 'aktif' => 0, 'selesai' => 0];

            foreach ($range->apply(DB::table($table))->select('status', DB::raw('COUNT(*) as total'))->groupBy('status')->get() as $row) {
                $count = (int) $row->total;
                $key = in_array($row->status, ['REVISI', 'REVISI_PROSES'], true) ? 'REVISI' : (string) $row->status;
                $statuses[$key] = ($statuses[$key] ?? 0) + $count;
                $category['total'] += $count;
                if ($row->status === 'SELESAI') {
                    $category['selesai'] += $count;
                }
                if (! in_array($row->status, ['SELESAI', 'CANCELLED'], true)) {
                    $category['aktif'] += $count;
                }
            }
            $categories[] = $category;

            foreach ($range->apply(DB::table($table))->select('priority', DB::raw('COUNT(*) as total'))->groupBy('priority')->get() as $row) {
                if (array_key_exists((string) $row->priority, $priorities)) {
                    $priorities[(string) $row->priority] += (int) $row->total;
                }
            }

            foreach ($range->apply(DB::table($table))->select('createdAt', 'updatedAt', 'status')->get() as $job) {
                $created = substr((string) $job->createdAt, 0, 7);
                if (isset($monthly[$created])) {
                    $monthly[$created]['masuk']++;
                }
                $updated = substr((string) $job->updatedAt, 0, 7);
                if ($job->status === 'SELESAI' && isset($monthly[$updated])) {
                    $monthly[$updated]['selesai']++;
                }
            }

            foreach ($range->apply(DB::table($table))->where('status', 'SELESAI')->whereNotNull('createdAt')->whereNotNull('updatedAt')->select('createdAt', 'updatedAt')->get() as $job) {
                $completionDays[] = max(0, Carbon::parse($job->createdAt)->diffInDays(Carbon::parse($job->updatedAt)));
            }
        }

        $total = array_sum(array_column($categories, 'total'));
        $done = $statuses['SELESAI'] ?? 0;
        $cancelled = $statuses['CANCELLED'] ?? 0;

        $thisMonth = 0;
        $previousMonth = 0;
        foreach (array_keys(self::TABLES) as $table) {
            $thisMonth += DB::table($table)->whereBetween('createdAt', [now()->startOfMonth(), now()->endOfMonth()])->count();
            $previousMonth += DB::table($table)->whereBetween('createdAt', [now()->subMonthNoOverflow()->startOfMonth(), now()->subMonthNoOverflow()->endOfMonth()])->count();
        }
        $growth = $previousMonth > 0
            ? round((($thisMonth - $previousMonth) / $previousMonth) * 100, 1)
            : ($thisMonth > 0 ? 100 : 0);

        $berkas = [
            'total' => $total,
            'selesai' => $done,
            'aktif' => $total - $done - $cancelled,
            'dibatalkan' => $cancelled,
            'tingkatPenyelesaianPersen' => $total > 0 ? round(($done / $total) * 100, 1) : 0,
            'rataRataHariSelesai' => $completionDays ? round(array_sum($completionDays) / count($completionDays), 1) : null,
            'masukBulanIni' => $thisMonth,
            'masukBulanLalu' => $previousMonth,
            'pertumbuhanBulananPersen' => $growth,
            'status' => $statuses,
            'prioritas' => $priorities,
            'kategori' => $categories,
            'tren' => array_values($monthly),
        ];

        // Keuangan: arus kas mengikuti periode, piutang adalah posisi saat ini (sama dengan Dashboard).
        $income = (float) $range->apply(DB::table('financerecord')->where('type', 'INCOME'), 'date')->sum('amount');
        $expense = (float) $range->apply(DB::table('financerecord')->where('type', 'EXPENSE'), 'date')->sum('amount');
        $openInvoices = DB::table('invoice as i')
            ->leftJoin('financerecord as payment', function ($join) {
                $join->on('payment.invoiceId', '=', 'i.id')->where('payment.type', 'INCOME');
            })
            ->where('i.status', '<>', 'Lunas')
            ->select('i.id', 'i.dueDate')
            ->selectRaw('GREATEST(i.amount - COALESCE(SUM(payment.amount), 0), 0) as remainingAmount')
            ->groupBy('i.id', 'i.amount', 'i.dueDate')
            ->get();

        $keuangan = [
            'pemasukan' => $income,
            'pengeluaran' => $expense,
            'saldoNetto' => $income - $expense,
            'piutangJumlah' => (float) $openInvoices->sum('remainingAmount'),
            'piutangTagihan' => $openInvoices->where('remainingAmount', '>', 0)->count(),
            'piutangJatuhTempo' => $openInvoices
                ->filter(fn ($invoice) => $invoice->remainingAmount > 0 && $invoice->dueDate && $invoice->dueDate < today()->toDateString())
                ->count(),
        ];

        // Kehadiran: bulan berjalan, seluruh pegawai yang wajib absen.
        $staffIds = DB::table('staff')->where('attendance_enabled', true)->pluck('id');
        $attendance = fn () => DB::table('attendance')
            ->whereIn('staffId', $staffIds)
            ->whereBetween('date', [now()->startOfMonth(), now()->endOfMonth()]);
        $present = $attendance()->whereNotNull('checkIn')->count();
        $late = $attendance()->whereNotNull('checkIn')
            ->whereRaw('TIME_TO_SEC(TIME(checkIn)) > ?', [app(AttendanceSettingsService::class)->lateThresholdSeconds()])
            ->count();

        $kehadiran = [
            'pegawaiWajibAbsen' => $staffIds->count(),
            'hadirBulanIni' => $present,
            'terlambatBulanIni' => $late,
            'persentaseTerlambat' => $present > 0 ? round(($late / $present) * 100, 1) : 0,
            'belumCheckOutBulanIni' => $attendance()->whereNotNull('checkIn')->whereNull('checkOut')->count(),
        ];

        return [
            'periode' => $range->filters(),
            'berkas' => $berkas,
            'keuangan' => $keuangan,
            'kehadiranBulanIni' => $kehadiran,
        ];
    }

    /** Minta penilaian ke Gemini dan simpan hasilnya beserta payload yang dikirim. */
    public function assess(JobDateRange $range): array
    {
        $config = $this->geminiConfig();
        if (! $config['enabled'] || $config['apiKey'] === '') {
            throw new \RuntimeException('Fitur AI Gemini belum aktif atau API key belum diisi di Pengaturan → API Gemini.');
        }

        $payload = $this->aggregate($range);

        $response = Http::withHeaders(['x-goog-api-key' => $config['apiKey']])
            ->timeout(60)
            ->post('https://generativelanguage.googleapis.com/v1beta/models/'.$config['model'].':generateContent', [
                'contents' => [['parts' => [['text' => $this->prompt($payload)]]]],
                'generationConfig' => ['responseMimeType' => 'application/json', 'temperature' => 0.3],
            ]);

        if (! $response->successful()) {
            throw new \RuntimeException('Gemini belum dapat memberi penilaian (status '.$response->status().'). Coba lagi beberapa saat.');
        }

        $text = (string) data_get($response->json(), 'candidates.0.content.parts.0.text', '');
        $decoded = json_decode($text, true);
        if (! is_array($decoded)) {
            throw new \RuntimeException('Jawaban Gemini tidak dapat dibaca. Coba lagi.');
        }

        $list = fn ($value) => array_values(array_filter(array_map(fn ($item) => trim((string) $item), (array) ($value ?? [])), fn ($item) => $item !== ''));

        $stored = [
            'generatedAt' => now()->toIso8601String(),
            'model' => $config['model'],
            'filters' => $range->filters(),
            'payload' => $payload,
            'result' => [
                'ringkasan' => trim((string) ($decoded['ringkasan'] ?? '')),
                'kekuatan' => $list($decoded['kekuatan'] ?? []),
                'risiko' => $list($decoded['risiko'] ?? []),
                'rekomendasi' => $list($decoded['rekomendasi'] ?? []),
            ],
        ];

        DB::table('app_settings')->updateOrInsert(
            ['settings_key' => self::ASSESSMENT_KEY],
            ['id' => 'stats-ai-assessment', 'settings_value' => json_encode($stored, JSON_UNESCAPED_UNICODE), 'updated_at' => now(), 'created_at' => now()],
        );

        return $stored;
    }

    /** Penilaian terakhir yang tersimpan, atau null. */
    public function last(): ?array
    {
        $raw = DB::table('app_settings')->where('settings_key', self::ASSESSMENT_KEY)->value('settings_value');

        return $raw ? (json_decode((string) $raw, true) ?: null) : null;
    }

    private function prompt(array $payload): string
    {
        return "Anda adalah analis kinerja untuk kantor notaris di Indonesia. Nilai data agregat berikut.\n"
            ."Balas hanya JSON dengan kunci: ringkasan (string, 2 sampai 3 kalimat), kekuatan (array 2 sampai 4 string), "
            ."risiko (array 2 sampai 4 string), rekomendasi (array 2 sampai 4 string berupa tindakan konkret).\n"
            ."Gunakan hanya angka yang ada di data. Jangan mengarang angka, nama, atau penyebab yang tidak tertulis. "
            ."Tulis dalam bahasa Indonesia yang singkat dan jelas.\n\nData:\n"
            .json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    }
}
