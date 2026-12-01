<?php

namespace App\Http\Controllers;

use App\Services\DocumentTranslationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DocumentTranslationController extends Controller
{
    public function __construct(private readonly DocumentTranslationService $translations) {}

    /** Simpan (atau kosongkan) terjemahan manual untuk satu teks. */
    public function save(Request $request)
    {
        $data = $request->validate(['source' => ['required', 'string', 'max:20000'], 'translation' => ['nullable', 'string', 'max:20000']]);
        $this->translations->saveManual($data['source'], $data['translation'] ?? null);

        return back()->with('success', 'Terjemahan disimpan.');
    }

    /** Terjemahkan otomatis (Gemini) semua teks dokumen yang belum punya terjemahan. */
    public function auto(Request $request)
    {
        $data = $request->validate(['type' => ['required', 'in:quotation,invoice'], 'id' => ['required', 'string']]);
        $texts = $this->documentTexts($data['type'], $data['id']);
        try {
            $done = $this->translations->translateNow($texts);
        } catch (\Throwable $e) {
            return back()->withErrors(['translation' => $e->getMessage()]);
        }

        return back()->with('success', count($done) ? count($done).' teks diterjemahkan otomatis.' : 'Semua teks sudah memiliki terjemahan.');
    }

    private function documentTexts(string $type, string $id): array
    {
        if ($type === 'quotation') {
            $quotation = DB::table('quotation')->where('id', $id)->first();
            abort_unless($quotation, 404);

            return $this->translations->quotationTexts($quotation, DB::table('quotation_item')->where('quotationId', $id)->get());
        }
        $invoice = DB::table('invoice')->where('id', $id)->first();
        abort_unless($invoice, 404);
        $job = $invoice->quotationId ? DB::table('quotation')->where('id', $invoice->quotationId)->first() : null;
        if (! $job) {
            foreach (['badanHukumId' => 'badan_hukum', 'nonBadanHukumId' => 'non_badan_hukum', 'ppatId' => 'ppat'] as $fk => $table) {
                if ($invoice->{$fk}) {
                    $job = DB::table($table)->where('id', $invoice->{$fk})->first();
                    break;
                }
            }
        }

        return $this->translations->invoiceTexts($invoice, $job, DB::table('invoice_item')->where('invoiceId', $id)->get());
    }
}
