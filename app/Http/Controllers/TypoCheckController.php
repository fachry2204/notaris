<?php

namespace App\Http\Controllers;

use App\Services\DocumentSpellcheck;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;

class TypoCheckController extends Controller
{
    public function index()
    {
        return Inertia::render('TypoCheck/Index');
    }

    public function check(Request $request, DocumentSpellcheck $spellcheck): JsonResponse
    {
        $request->validate(['file' => ['required', 'file', 'max:15360', 'mimes:pdf,docx']], [
            'file.required' => 'Pilih berkas PDF atau Word (.docx) terlebih dahulu.',
            'file.mimes' => 'Hanya berkas PDF dan Word (.docx) yang dapat diperiksa.',
            'file.max' => 'Berkas lebih dari 15 MB sehingga tidak dapat diperiksa.',
        ]);
        $file = $request->file('file');
        $result = $spellcheck->checkUpload($file);

        // Isi berkas dikirim ke Gemini, jadi setiap pemeriksaan dicatat (berkas sendiri tidak disimpan).
        $sessionId = $request->session()->get('auth_user.id');
        DB::table('activitylog')->insert([
            'id' => 'LOG-'.Str::random(12),
            'userId' => $sessionId && DB::table('user')->where('id', $sessionId)->exists() ? $sessionId : null,
            'activity' => 'SPELLCHECK_UPLOAD',
            'details' => "Cek Typo berkas unggahan {$file->getClientOriginalName()} dengan Gemini",
            'ipAddress' => $request->ip(),
            'device' => substr((string) $request->userAgent(), 0, 250),
            'createdAt' => now(),
        ]);

        return response()->json($result);
    }
}
