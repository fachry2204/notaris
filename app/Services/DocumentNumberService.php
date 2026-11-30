<?php

namespace App\Services;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DocumentNumberService
{
    private const SETTINGS_KEY = 'GLOBAL_APP_SETTINGS';

    private const TYPES = [
        'quotation' => ['prefix' => 'QUO', 'sequence' => 'QUOTATION'],
        'invoice' => ['prefix' => 'INV', 'sequence' => 'INVOICE'],
        'badan_hukum' => ['prefix' => 'BHM', 'sequence' => 'Badan Hukum/Usaha'],
        'non_badan_hukum' => ['prefix' => 'NBH', 'sequence' => 'Non Badan Hukum'],
        'ppat' => ['prefix' => 'PPAT', 'sequence' => 'PPAT'],
        'legalisasi' => ['prefix' => 'LEG', 'sequence' => 'Registrasi Legalisasi'],
        'waarmerking' => ['prefix' => 'WRM', 'sequence' => 'Registrasi Waarmerking'],
        'keterangan_hak_waris' => ['prefix' => 'KHW', 'sequence' => 'Registrasi Keterangan Hak Waris'],
        'pekerjaan_lainnya' => ['prefix' => 'PKL', 'sequence' => 'Registrasi Pekerjaan Lainnya'],
    ];

    /**
     * Kolom tempat nomor tiap jenis dokumen disimpan. Dipakai agar nomor yang
     * sudah terpakai (mis. setelah impor data atau sequence direset) dilewati,
     * bukan menghasilkan error duplikat.
     */
    private const TARGETS = [
        'quotation' => [['quotation', 'quotationNumber']],
        'invoice' => [['invoice', 'invoiceNumber']],
        'badan_hukum' => [['badan_hukum', 'trackingCode']],
        'non_badan_hukum' => [['non_badan_hukum', 'trackingCode']],
        'ppat' => [['ppat', 'trackingCode']],
    ];

    public function next(string $type, CarbonInterface|string|null $documentDate = null): string
    {
        abort_unless(isset(self::TYPES[$type]), 500, 'Jenis nomor dokumen tidak dikenal.');

        $date = $documentDate instanceof CarbonInterface
            ? $documentDate
            : Carbon::parse($documentDate ?: now());
        $definition = self::TYPES[$type];
        $year = (int) $date->format('Y');

        return DB::transaction(function () use ($definition, $year, $type, $date) {
            DB::table('sequence')->insertOrIgnore([
                'id' => 'seq-'.Str::lower(Str::random(12)),
                'category' => $definition['sequence'],
                'year' => $year,
                'lastNum' => 0,
                'updatedAt' => now(),
            ]);
            $sequence = DB::table('sequence')
                ->where(['category' => $definition['sequence'], 'year' => $year])
                ->lockForUpdate()->first();
            $number = (int) $sequence->lastNum + 1;
            for ($guard = 0; $guard < 1000 && $this->isUsed($type, $this->format($number, $type, $date)); $guard++) {
                $number++;
            }
            DB::table('sequence')->where('id', $sequence->id)->update([
                'lastNum' => $number,
                'updatedAt' => now(),
            ]);

            return $this->format($number, $type, $date);
        }, 3);
    }

    public function preview(string $type, CarbonInterface|string|null $documentDate = null): string
    {
        abort_unless(isset(self::TYPES[$type]), 500, 'Jenis nomor dokumen tidak dikenal.');
        $date = $documentDate instanceof CarbonInterface ? $documentDate : Carbon::parse($documentDate ?: now());
        $last = DB::table('sequence')->where(['category' => self::TYPES[$type]['sequence'], 'year' => (int) $date->format('Y')])->value('lastNum');

        return $this->format((int) $last + 1, $type, $date);
    }

    private function isUsed(string $type, string $number): bool
    {
        foreach (self::TARGETS[$type] ?? [] as [$table, $column]) {
            if (DB::table($table)->where($column, $number)->exists()) {
                return true;
            }
        }

        return false;
    }

    private function format(int $number, string $type, CarbonInterface $date): string
    {
        $months = [1 => 'I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'];

        return sprintf('%04d/%s/%s/%s', $number, $this->prefixes()[$type], $months[(int) $date->format('n')], $date->format('Y'));
    }

    public function prefixes(): array
    {
        $defaults = collect(self::TYPES)
            ->mapWithKeys(fn (array $definition, string $type) => [$type => $definition['prefix']])
            ->all();
        $row = DB::table('app_settings')->where('settings_key', self::SETTINGS_KEY)->first();
        $settings = $row ? json_decode($row->settings_value, true) : [];
        $configured = is_array($settings['documentNumbers'] ?? null)
            ? $settings['documentNumbers']
            : [];

        return collect($defaults)->mapWithKeys(function (string $default, string $type) use ($configured) {
            $prefix = strtoupper(trim((string) ($configured[$type] ?? $default)));

            return [$type => preg_match('/^[A-Z]+$/', $prefix) ? $prefix : $default];
        })->all();
    }
}
