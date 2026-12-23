<?php

namespace App\Services;

use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use ZipArchive;

/**
 * Pemeriksa salah ketik untuk lampiran PDF dan Word. Isi berkas DIKIRIM ke Gemini,
 * sehingga hanya dipanggil atas permintaan pengguna untuk satu lampiran, tidak pernah otomatis.
 */
class DocumentSpellcheck
{
    private const MAX_BYTES = 15 * 1024 * 1024;

    private const MAX_ISSUES = 100;

    public function __construct(private GeminiClient $gemini)
    {
    }

    /** @return array{model: string, issues: list<array{word: string, suggestion: string, context: string, reason: string, page: int|null}>} */
    public function check(string $filePath, string $fileName): array
    {
        $disk = Storage::disk('public_root');
        $relative = ltrim($filePath, '/');
        if (! str_starts_with($relative, 'uploads/') || str_contains($relative, '..') || ! $disk->exists($relative)) {
            throw ValidationException::withMessages(['file' => 'Berkas tidak ditemukan di server.']);
        }
        if ($disk->size($relative) > self::MAX_BYTES) {
            throw ValidationException::withMessages(['file' => 'Berkas lebih dari 15 MB sehingga tidak dapat diperiksa.']);
        }

        return $this->analyse((string) $disk->get($relative), $disk->path($relative), strtolower(pathinfo($fileName ?: $relative, PATHINFO_EXTENSION)));
    }

    /** Periksa berkas yang baru diunggah di menu Cek Typo; berkas tidak disimpan di server. */
    public function checkUpload(\Illuminate\Http\UploadedFile $file): array
    {
        if ($file->getSize() > self::MAX_BYTES) {
            throw ValidationException::withMessages(['file' => 'Berkas lebih dari 15 MB sehingga tidak dapat diperiksa.']);
        }

        return $this->analyse((string) file_get_contents($file->getRealPath()), $file->getRealPath(), strtolower($file->getClientOriginalExtension()));
    }

    private function analyse(string $content, string $localPath, string $extension): array
    {
        if ($extension === 'pdf') {
            $file = ['mime' => 'application/pdf', 'data' => base64_encode($content)];
            $source = 'Dokumen PDF terlampir (beri nomor halaman pada setiap temuan).';
        } elseif ($extension === 'docx') {
            $text = $this->docxText($localPath);
            if (trim($text) === '') {
                throw ValidationException::withMessages(['file' => 'Tidak ada teks yang dapat dibaca dari berkas Word ini.']);
            }
            $file = null;
            $source = "Isi dokumen:\n\"\"\"\n".mb_substr($text, 0, 120000)."\n\"\"\"";
        } else {
            throw ValidationException::withMessages(['file' => 'Hanya berkas PDF dan Word (.docx) yang dapat diperiksa.']);
        }

        $ai = $this->gemini->generateJson($this->prompt($source), 0.1, $file);
        $visibleText = $file ? null : ($text ?? '');

        return ['model' => $ai['model'], 'issues' => $this->issues($ai['data']['issues'] ?? [], $visibleText)];
    }

    /** Buang temuan yang kutipannya tidak memuat kata tersebut: itu tanda Gemini mengarang. */
    private function issues(mixed $raw, ?string $docxText): array
    {
        $issues = [];
        foreach ((array) $raw as $item) {
            if (! is_array($item)) continue;
            $word = trim((string) ($item['word'] ?? ''));
            $context = trim((string) ($item['context'] ?? ''));
            $suggestion = trim((string) ($item['suggestion'] ?? ''));
            if ($word === '' || $context === '' || ! str_contains($context, $word) || $word === $suggestion) continue;
            // Untuk Word, kutipan harus benar-benar ada di teks dokumen.
            if ($docxText !== null && ! str_contains(preg_replace('/\s+/u', ' ', $docxText), preg_replace('/\s+/u', ' ', $context))) continue;
            $issues[] = [
                'word' => $word,
                'suggestion' => $suggestion,
                'context' => mb_substr($context, 0, 300),
                'reason' => mb_substr(trim((string) ($item['reason'] ?? '')), 0, 200),
                'page' => isset($item['page']) && is_numeric($item['page']) ? (int) $item['page'] : null,
            ];
            if (count($issues) >= self::MAX_ISSUES) break;
        }

        return $issues;
    }

    private function docxText(string $path): string
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw ValidationException::withMessages(['file' => 'Berkas Word tidak dapat dibuka. Pastikan formatnya .docx yang valid.']);
        }
        $xml = (string) $zip->getFromName('word/document.xml');
        $zip->close();
        $xml = preg_replace(['/<w:tab\/>/', '/<\/w:p>/'], [' ', "\n"], $xml);

        return trim(html_entity_decode(strip_tags($xml), ENT_QUOTES | ENT_XML1, 'UTF-8'));
    }

    private function prompt(string $source): string
    {
        return <<<PROMPT
Anda adalah korektor naskah untuk kantor notaris di Indonesia. Periksa dokumen berikut hanya untuk SALAH KETIK dan SALAH EJAAN bahasa Indonesia (huruf tertukar, kurang atau lebih huruf, spasi yang hilang, kata ganda tidak sengaja, ejaan tidak baku yang jelas keliru).

Aturan:
- Jangan mengubah isi, makna, angka, atau gaya bahasa.
- Jangan menandai nama orang, nama PT, alamat, atau istilah hukum, kecuali jelas salah ketik (misalnya nama yang ditulis berbeda di dua tempat dalam dokumen yang sama).
- Hanya laporkan kesalahan yang Anda yakin. Lebih baik melewatkan daripada salah menandai.
- Maksimal 100 temuan.
- "word" harus persis sama dengan tulisan di dokumen, dan "context" adalah kutipan kalimat persis dari dokumen yang memuat "word".

Balas HANYA JSON: {"issues":[{"word":"...","suggestion":"...","context":"...","reason":"...","page":1}]}. Jika tidak ada kesalahan, balas {"issues":[]}.

{$source}
PROMPT;
    }
}
