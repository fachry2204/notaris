<?php

namespace App\Http\Controllers;

use App\Services\DocumentSpellcheck;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AttachmentSpellcheckController extends Controller
{
    public function __invoke(Request $request, string $id, DocumentSpellcheck $spellcheck): JsonResponse
    {
        $attachment = DB::table('attachment')->where('id', $id)->first();
        abort_unless($attachment, 404);

        try {
            $result = $spellcheck->check((string) $attachment->filePath, (string) $attachment->fileName);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        // Isi berkas dikirim ke Gemini, jadi setiap pemeriksaan dicatat.
        $sessionId = $request->session()->get('auth_user.id');
        DB::table('activitylog')->insert([
            'id' => 'LOG-'.Str::random(12),
            'userId' => $sessionId && DB::table('user')->where('id', $sessionId)->exists() ? $sessionId : null,
            'activity' => 'SPELLCHECK_ATTACHMENT',
            'details' => "Memeriksa salah ketik lampiran {$attachment->fileName} ({$id}) dengan Gemini",
            'ipAddress' => $request->ip(),
            'device' => substr((string) $request->userAgent(), 0, 250),
            'createdAt' => now(),
        ]);

        return response()->json($result);
    }
}
