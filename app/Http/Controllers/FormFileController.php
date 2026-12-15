<?php

namespace App\Http\Controllers;

use App\Services\TrashService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Throwable;

class FormFileController extends Controller
{
    private const FILE_RULE = 'file|mimes:pdf,doc,docx,xls,xlsx,jpg,jpeg,png,webp|max:102400';

    public function index(Request $request)
    {
        $search = trim((string) $request->query('q', ''));
        $role = strtoupper((string) $request->session()->get('auth_user.role', ''));

        return Inertia::render('FormFiles/Index', [
            'files' => DB::table('form_files')
                ->when($search !== '', fn ($query) => $query->where(fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('description', 'like', "%{$search}%")))
                ->orderByDesc('created_at')->orderByDesc('id')
                ->get(['id', 'name', 'description', 'file_name', 'file_size', 'uploaded_by', 'created_at']),
            'search' => $search,
            'canManage' => in_array($role, ['ADMINISTRATOR', 'PIMPINAN', 'STAFFADMIN'], true),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:191',
            'description' => 'nullable|string|max:1000',
            'file' => 'required|'.self::FILE_RULE,
        ]);
        $path = $data['file']->store('form-files', 'local');
        if (! $path) throw new \RuntimeException('Gagal menyimpan file formulir.');
        try {
            DB::table('form_files')->insert([
                'name' => trim($data['name']),
                'description' => $data['description'] ?? null,
                'file_path' => $path,
                'file_name' => Str::limit($data['file']->getClientOriginalName(), 240, ''),
                'file_size' => (int) $data['file']->getSize(),
                'uploaded_by' => $this->uploader($request),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($path);
            throw $exception;
        }

        return back()->with('success', 'Formulir berhasil ditambahkan.');
    }

    public function update(Request $request, int $id)
    {
        $file = DB::table('form_files')->where('id', $id)->first();
        abort_unless($file, 404);
        $data = $request->validate([
            'name' => 'required|string|max:191',
            'description' => 'nullable|string|max:1000',
            'file' => 'nullable|'.self::FILE_RULE,
        ]);
        $changes = ['name' => trim($data['name']), 'description' => $data['description'] ?? null, 'updated_at' => now()];
        $newPath = null;
        if ($request->hasFile('file')) {
            $newPath = $data['file']->store('form-files', 'local');
            if (! $newPath) throw new \RuntimeException('Gagal menyimpan file formulir.');
            $changes += [
                'file_path' => $newPath,
                'file_name' => Str::limit($data['file']->getClientOriginalName(), 240, ''),
                'file_size' => (int) $data['file']->getSize(),
                'uploaded_by' => $this->uploader($request),
            ];
        }
        try {
            DB::table('form_files')->where('id', $id)->update($changes);
        } catch (Throwable $exception) {
            if ($newPath) Storage::disk('local')->delete($newPath);
            throw $exception;
        }
        // File lama dihapus hanya setelah data baru tersimpan.
        if ($newPath) Storage::disk('local')->delete($file->file_path);

        return back()->with('success', 'Formulir berhasil diperbarui.');
    }

    public function download(int $id)
    {
        $file = DB::table('form_files')->where('id', $id)->first();
        abort_unless($file && Storage::disk('local')->exists($file->file_path), 404);

        return Storage::disk('local')->download($file->file_path, $file->file_name, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function destroy(int $id)
    {
        app(TrashService::class)->move('form_files', $id);

        return back()->with('success', 'Formulir dipindahkan ke Trash selama 30 hari.');
    }

    private function uploader(Request $request): ?string
    {
        return $request->session()->get('auth_user.fullName') ?: $request->session()->get('auth_user.username');
    }
}
