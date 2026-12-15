<?php

namespace App\Http\Controllers;

use App\Services\TrashService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Throwable;

class ManualReceiptController extends Controller
{
    public function index(Request $request)
    {
        $search = trim((string) $request->query('q', ''));
        $like = "%{$search}%";
        $receipts = DB::table('manual_receipts')
            ->when($search !== '', fn ($query) => $query->where(fn ($q) => $q->where('receipt_number', 'like', $like)
                ->orWhere('submitter', 'like', $like)->orWhere('receiver', 'like', $like)->orWhere('description', 'like', $like)
                ->orWhereExists(fn ($s) => $s->from('manual_receipt_items')->whereColumn('manual_receipt_id', 'manual_receipts.id')->where('name', 'like', $like))))
            ->orderByDesc('receipt_date')->orderByDesc('id')
            ->get(['id', 'receipt_number', 'receipt_date', 'submitter', 'receiver', 'description', 'created_by']);
        $items = DB::table('manual_receipt_items')->whereIn('manual_receipt_id', $receipts->pluck('id'))
            ->orderBy('sort')->orderBy('id')->get(['id', 'manual_receipt_id', 'name', 'file_name'])->groupBy('manual_receipt_id');
        foreach ($receipts as $receipt) $receipt->items = $items->get($receipt->id, collect())->values();

        return Inertia::render('ManualReceipts/Index', ['receipts' => $receipts, 'search' => $search]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $stored = [];
        try {
            DB::transaction(function () use ($data, $request, &$stored) {
                $year = (int) substr($data['receipt_date'], 0, 4);
                $month = ['I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'][(int) substr($data['receipt_date'], 5, 2) - 1];
                // Urutan per tahun. Nomor yang ada di Trash ikut dihitung agar tidak dipakai ulang dan tetap bisa dipulihkan.
                $used = DB::table('manual_receipts')->where('receipt_number', 'like', "TTB/%/{$year}")->lockForUpdate()->pluck('receipt_number')
                    ->merge(DB::table('trash_items')->where('source_table', 'manual_receipts')->where('label', 'like', "TTB/%/{$year}")->pluck('label'));
                $next = $used->map(fn ($number) => (int) explode('/', $number)[1])->max() + 1;
                $id = DB::table('manual_receipts')->insertGetId([
                    'receipt_number' => sprintf('TTB/%04d/%s/%d', $next, $month, $year),
                    'receipt_date' => $data['receipt_date'], 'submitter' => trim($data['submitter']), 'receiver' => trim($data['receiver']),
                    'description' => $data['description'] ?? null,
                    'created_by' => $request->session()->get('auth_user.fullName') ?: $request->session()->get('auth_user.username'),
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                $this->saveItems($id, $data['items'], $request, $stored);
            });
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($stored);
            throw $exception;
        }

        return back()->with('success', 'Tanda terima berhasil dibuat.');
    }

    public function update(Request $request, int $id)
    {
        abort_unless(DB::table('manual_receipts')->where('id', $id)->exists(), 404);
        $data = $this->validated($request);
        $stored = [];
        $obsolete = [];
        try {
            DB::transaction(function () use ($id, $data, $request, &$stored, &$obsolete) {
                DB::table('manual_receipts')->where('id', $id)->update([
                    'receipt_date' => $data['receipt_date'], 'submitter' => trim($data['submitter']), 'receiver' => trim($data['receiver']),
                    'description' => $data['description'] ?? null, 'updated_at' => now(),
                ]);
                $obsolete = $this->saveItems($id, $data['items'], $request, $stored);
            });
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($stored);
            throw $exception;
        }
        // File lama dihapus hanya setelah data baru tersimpan.
        Storage::disk('local')->delete($obsolete);

        return back()->with('success', 'Tanda terima berhasil diperbarui.');
    }

    public function destroy(int $id)
    {
        app(TrashService::class)->move('manual_receipts', $id);

        return back()->with('success', 'Tanda terima dipindahkan ke Trash selama 30 hari.');
    }

    public function file(int $id, int $item)
    {
        $row = DB::table('manual_receipt_items')->where('manual_receipt_id', $id)->where('id', $item)->first();
        abort_unless($row && $row->file_path && Storage::disk('local')->exists($row->file_path), 404);

        return Storage::disk('local')->response($row->file_path, $row->file_name, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'receipt_date' => 'required|date',
            'submitter' => 'required|string|max:191',
            'receiver' => 'required|string|max:191',
            'description' => 'nullable|string|max:1000',
            'items' => 'required|array|min:1|max:50',
            'items.*.id' => 'nullable|integer',
            'items.*.name' => 'required|string|max:191',
            'items.*.file' => 'nullable|file|mimes:pdf,jpg,jpeg,png,webp|max:102400',
            'items.*.remove_file' => 'nullable|boolean',
        ], [], [
            'items' => 'daftar dokumen', 'items.*.name' => 'nama dokumen', 'items.*.file' => 'file lampiran',
            'receipt_date' => 'tanggal', 'submitter' => 'yang menyerahkan', 'receiver' => 'yang menerima',
        ]);
    }

    /** Menyimpan baris dokumen dan mengembalikan path file lama yang harus dihapus setelah commit. */
    private function saveItems(int $receiptId, array $items, Request $request, array &$stored): array
    {
        $existing = DB::table('manual_receipt_items')->where('manual_receipt_id', $receiptId)->lockForUpdate()->get()->keyBy('id');
        $obsolete = [];
        $kept = [];
        foreach (array_values($items) as $index => $item) {
            $old = isset($item['id']) ? $existing->get((int) $item['id']) : null;
            $row = ['name' => trim($item['name']), 'sort' => $index];
            $file = $request->file("items.{$index}.file");
            if ($file) {
                $path = $file->store('manual-receipts', 'local');
                if (! $path) throw new \RuntimeException('Gagal menyimpan file lampiran.');
                $stored[] = $path;
                $row += ['file_path' => $path, 'file_name' => Str::limit($file->getClientOriginalName(), 240, '')];
            } elseif (! empty($item['remove_file'])) {
                $row += ['file_path' => null, 'file_name' => null];
            }
            if ($old) {
                if (array_key_exists('file_path', $row) && $old->file_path) $obsolete[] = $old->file_path;
                DB::table('manual_receipt_items')->where('id', $old->id)->update($row);
                $kept[] = $old->id;
            } else {
                DB::table('manual_receipt_items')->insert($row + ['manual_receipt_id' => $receiptId]);
            }
        }
        foreach ($existing->except($kept) as $removed) {
            if ($removed->file_path) $obsolete[] = $removed->file_path;
            DB::table('manual_receipt_items')->where('id', $removed->id)->delete();
        }

        return $obsolete;
    }
}
