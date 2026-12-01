<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Terjemahan teks bebas pada dokumen cetak (judul, deskripsi item, catatan, syarat) dari Indonesia ke English.
 * Urutan: terjemahan tersimpan (manual lebih diutamakan) → Gemini otomatis → teks asli bila belum ada terjemahan.
 */
class DocumentTranslationService
{
    public const LANG = 'en';

    /** Cerminan DEFAULT_DOCUMENT_TERMS / DEFAULT_INVOICE_TERMS di resources/js/Utils/documentTerms.ts. */
    private const DEFAULT_DOCUMENT_TERMS = [
        '- Apabila akan lanjut proses diwajibkan DP 50 % dari total pembayaran,',
        '- Biaya diatas belum termasuk jika ada kekurangan bayar pajak dari Kpp/ dispenda, HPL, PNBP BN, ganti nama bank, roya tambahan, kembali batas, peningkatan Hak, Balik Nama Waris, dll (jika ada).',
        '- Apabila ada tunggakan PBB sebelum AJB & Balik Nama, maka menjadi tanggung jawab Penjual.',
        '- Apabila berkas asli akan dikirimkan ke alamat Klien, maka biaya pengiriman akan  dibayarkan oleh Klien,',
        '- Biaya ini dibayarkan sebelum/sesaat setelah tandatangan akta,',
        '- Khusus PPh & BPHTB wajib dibayarkan sebelum AJB.',
    ];

    private const DEFAULT_INVOICE_TERMS = [
        'Biaya ini dibayarkan sebelum/sesaat setelah tandatangan akta.',
        '- Apabila berkas asli akan dikirimkan ke alamat klien, maka biaya pengiriman akan dibayarkan oleh klien.',
    ];

    public function __construct(private readonly GeminiClient $gemini) {}

    /** Sama dengan invoiceTerms() di documentTerms.ts: syarat bawaan lama diganti syarat invoice bawaan. */
    public static function invoiceTerms(?string $value): string
    {
        $normalize = fn (string $text) => mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $text)));
        if (trim((string) $value) === '') {
            return '';
        }

        return $normalize((string) $value) === $normalize(implode("\n", self::DEFAULT_DOCUMENT_TERMS))
            ? implode("\n", self::DEFAULT_INVOICE_TERMS)
            : (string) $value;
    }

    /** Teks sumber yang tampil pada dokumen, tanpa duplikat dan tanpa yang kosong. */
    public function quotationTexts(object $quotation, iterable $items): array
    {
        return $this->unique([$quotation->subject ?? '', $quotation->notes ?? '', $quotation->terms ?? '', ...$this->itemTexts($items)]);
    }

    public function invoiceTexts(object $invoice, ?object $job, iterable $items): array
    {
        $terms = $invoice->description ?: ($job->terms ?? '');

        return $this->unique([$job->title ?? ($job->subject ?? ''), self::invoiceTerms($invoice->description ?? ''), self::invoiceTerms($terms), ...$this->itemTexts($items)]);
    }

    /**
     * Terjemahan siap pakai untuk teks-teks itu, dengan kunci teks sumber. $useAi=true meminta Gemini untuk yang belum ada.
     *
     * @param  list<string>  $texts
     * @return array<string, string>
     */
    public function translations(array $texts, bool $useAi): array
    {
        $texts = $this->unique($texts);
        $found = $this->stored($texts);
        if ($useAi) {
            $missing = array_values(array_filter($texts, fn (string $text) => ! isset($found[$text])));
            if ($missing) {
                $found += $this->translateWithAi($missing);
            }
        }

        return $found;
    }

    /**
     * Daftar teks beserta statusnya untuk formulir terjemahan di halaman detail.
     *
     * @param  list<string>  $texts
     * @return list<array{source: string, translation: ?string, origin: ?string}>
     */
    public function status(array $texts): array
    {
        $texts = $this->unique($texts);
        $rows = DB::table('document_translations')->where('lang', self::LANG)->whereIn('source_hash', array_map([$this, 'hash'], $texts))->get()->keyBy('source_hash');

        return array_map(function (string $text) use ($rows) {
            $row = $rows[$this->hash($text)] ?? null;

            return ['source' => $text, 'translation' => $row?->translated_text, 'origin' => $row?->origin];
        }, $texts);
    }

    /** Simpan terjemahan manual; teks kosong menghapus terjemahan agar dapat diterjemahkan ulang. */
    public function saveManual(string $source, ?string $translation): void
    {
        $source = trim($source);
        $translation = trim((string) $translation);
        $hash = $this->hash($source);
        if ($translation === '') {
            DB::table('document_translations')->where('source_hash', $hash)->where('lang', self::LANG)->delete();

            return;
        }
        $this->store($source, $translation, 'manual');
    }

    /**
     * Terjemahkan teks yang belum ada lewat Gemini. Melempar RuntimeException bila Gemini belum aktif atau gagal,
     * agar tombol "Terjemahkan otomatis" dapat menampilkan alasannya.
     *
     * @param  list<string>  $texts
     * @return array<string, string>
     */
    public function translateNow(array $texts): array
    {
        $missing = array_values(array_filter($this->unique($texts), fn (string $text) => ! isset($this->stored([$text])[$text])));

        return $missing ? $this->callGemini($missing) : [];
    }

    /** @param list<string> $missing */
    private function translateWithAi(array $missing): array
    {
        // Setelah Gemini gagal, jangan membebani setiap cetak: coba lagi setelah beberapa menit.
        if (! $this->gemini->isConfigured() || Cache::has('document_translation_failed')) {
            return [];
        }
        try {
            return $this->callGemini($missing);
        } catch (\Throwable $e) {
            Cache::put('document_translation_failed', true, now()->addMinutes(5));
            Log::warning('Terjemahan dokumen otomatis gagal: '.$e->getMessage());

            return [];
        }
    }

    /** @param list<string> $texts */
    private function callGemini(array $texts): array
    {
        $payload = json_encode(array_values($texts), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $prompt = "Terjemahkan setiap teks dalam daftar JSON berikut dari bahasa Indonesia ke bahasa Inggris untuk dokumen kantor notaris (quotation dan invoice). "
            ."Pertahankan susunan baris, tanda strip atau nomor daftar, angka, nominal, singkatan, dan nama orang, perusahaan, atau tempat seperti aslinya. "
            ."Gunakan istilah hukum dan notaris yang lazim dalam bahasa Inggris. Jangan menambah atau menghapus isi. "
            ."Jawab hanya dengan objek JSON {\"translations\": [...]} berisi hasil terjemahan dalam urutan yang sama dan jumlah yang sama persis.\n\n".$payload;
        $data = $this->gemini->generateJson($prompt, 0.2)['data'];
        $translated = $data['translations'] ?? null;
        if (! is_array($translated) || count($translated) !== count($texts)) {
            throw new \RuntimeException('Jawaban terjemahan Gemini tidak sesuai. Coba lagi.');
        }
        $result = [];
        foreach (array_values($texts) as $index => $source) {
            $text = trim((string) ($translated[$index] ?? ''));
            if ($text !== '') {
                $this->store($source, $text, 'ai');
                $result[$source] = $text;
            }
        }

        return $result;
    }

    /** @param list<string> $texts */
    private function stored(array $texts): array
    {
        if (! $texts) {
            return [];
        }
        $byHash = [];
        foreach ($texts as $text) {
            $byHash[$this->hash($text)] = $text;
        }
        $result = [];
        foreach (DB::table('document_translations')->where('lang', self::LANG)->whereIn('source_hash', array_keys($byHash))->get(['source_hash', 'translated_text']) as $row) {
            $result[$byHash[$row->source_hash]] = $row->translated_text;
        }

        return $result;
    }

    private function store(string $source, string $translation, string $origin): void
    {
        $now = now();
        DB::table('document_translations')->upsert(
            [['source_hash' => $this->hash($source), 'lang' => self::LANG, 'source_text' => $source, 'translated_text' => $translation, 'origin' => $origin, 'created_at' => $now, 'updated_at' => $now]],
            ['source_hash', 'lang'],
            ['translated_text', 'origin', 'updated_at'],
        );
    }

    private function hash(string $text): string
    {
        return hash('sha256', trim($text));
    }

    /** @return list<string> */
    private function itemTexts(iterable $items): array
    {
        $texts = [];
        foreach ($items as $item) {
            $texts[] = (string) ($item->description ?? '');
        }

        return $texts;
    }

    /** @return list<string> */
    private function unique(array $texts): array
    {
        $clean = [];
        foreach ($texts as $text) {
            $text = trim((string) $text);
            if ($text !== '') {
                $clean[$text] = $text;
            }
        }

        return array_values($clean);
    }
}
