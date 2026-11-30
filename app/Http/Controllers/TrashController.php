<?php

namespace App\Http\Controllers;

use App\Services\TrashService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class TrashController extends Controller
{
    private function authorizeTrash(Request $request): void
    {
        abort_unless(\App\Services\TrashAccess::allowed($request), 403);
    }

    public function index(Request $request)
    {
        $this->authorizeTrash($request);
        $search = mb_substr(trim((string) $request->query('search')), 0, 200);
        $items = DB::table('trash_items')
            ->select('id', 'category', 'label', 'deleted_by_name', 'deleted_at', 'expires_at', 'purging_at')
            ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query->where('label', 'like', '%'.$search.'%')->orWhere('category', 'like', '%'.$search.'%')))
            ->orderByDesc('deleted_at')->orderBy('id')->paginate(20)->withQueryString();

        return Inertia::render('Trash/Index', ['items' => $items, 'search' => $search, 'serverNow' => now()->toIso8601String()]);
    }

    public function restore(Request $request, string $id, TrashService $trash)
    {
        $this->authorizeTrash($request);
        $trash->restore($id);

        return back()->with('success', 'Data berhasil dipulihkan ke modul asalnya.');
    }

    public function destroy(Request $request, string $id, TrashService $trash)
    {
        $this->authorizeTrash($request);
        try {
            $trash->purge($id);
        } catch (\RuntimeException $exception) {
            report($exception);
            return back()->withErrors(['trash' => 'Penghapusan permanen belum selesai. Silakan coba kembali.']);
        }

        return back()->with('success', 'Data dihapus permanen dari Trash.');
    }
}
