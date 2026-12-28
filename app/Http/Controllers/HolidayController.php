<?php

namespace App\Http\Controllers;

use App\Services\HolidayService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class HolidayController extends Controller
{
    private function authorizeManager(Request $request): void
    {
        abort_unless(in_array($request->session()->get('auth_user.role'), ['ADMINISTRATOR', 'PIMPINAN'], true), 403);
    }

    public function index(Request $request, HolidayService $holidays)
    {
        $year = (int) $request->validate(['year' => 'required|integer|between:2000,2100'])['year'];
        $holidays->ensureFresh($year);
        return response()->json([
            'year' => $year,
            'holidays' => DB::table('holidays')->whereYear('date', $year)->orderBy('date')->get(['id', 'date', 'name', 'type', 'source', 'reason']),
            'last_sync' => $holidays->lastSync(),
        ]);
    }

    public function store(Request $request)
    {
        $this->authorizeManager($request);
        $data = $request->validate(['date' => 'required|date', 'name' => 'required|string|max:200', 'type' => 'required|in:national,joint']);
        DB::table('holidays')->updateOrInsert(['date' => date('Y-m-d', strtotime($data['date']))], ['name' => trim($data['name']), 'type' => $data['type'], 'source' => 'manual', 'updated_at' => now(), 'created_at' => now()]);

        return back()->with('success', 'Hari libur disimpan.');
    }

    public function remove(Request $request, int $id)
    {
        $this->authorizeManager($request);
        $row = DB::table('holidays')->where('id', $id)->first();
        abort_unless($row, 404);
        abort_if($row->source !== 'manual', 403, 'Hanya libur yang diinput manual yang bisa dihapus.');
        DB::table('holidays')->where('id', $id)->delete();

        return back()->with('success', 'Hari libur dihapus.');
    }

    public function update(Request $request, int $id)
    {
        $this->authorizeManager($request);
        $row = DB::table('holidays')->where('id', $id)->first();
        abort_unless($row, 404);
        abort_if($row->source !== 'manual' || in_array($row->type, ['work', 'office'], true), 403, 'Libur ini diatur lewat klik tanggal di kalender.');
        $data = $request->validate(['date' => 'required|date', 'name' => 'required|string|max:200', 'type' => 'required|in:national,joint']);
        $date = date('Y-m-d', strtotime($data['date']));
        if (DB::table('holidays')->where('date', $date)->where('id', '!=', $id)->exists()) {
            return back()->withErrors(['date' => 'Tanggal itu sudah ada di kalender. Ubah atau hapus data tersebut dulu.']);
        }
        DB::table('holidays')->where('id', $id)->update(['date' => $date, 'name' => trim($data['name']), 'type' => $data['type'], 'updated_at' => now()]);

        return back()->with('success', 'Hari libur diperbarui.');
    }

    /** Klik tanggal: tetapkan Masuk (walau tanggal merah/cuti) atau Libur, dengan alasan. Disimpan sebagai data manual sehingga sinkron tidak menimpanya. */
    public function setDay(Request $request)
    {
        $this->authorizeManager($request);
        $data = $request->validate([
            'date' => 'required|date', 'status' => 'required|in:work,off',
            'reason' => ['required', 'string', 'max:500', fn ($a, $v, $fail) => trim((string) $v) === '' ? $fail('Alasan wajib diisi.') : null],
        ]);
        $date = date('Y-m-d', strtotime($data['date']));
        $row = DB::table('holidays')->where('date', $date)->first();
        $isOff = $row && $row->type !== 'work';
        if ($data['status'] === 'work' && $row && $row->type === 'work') return back()->withErrors(['reason' => 'Tanggal ini sudah ditetapkan Masuk.']);
        if ($data['status'] === 'off' && $isOff) return back()->withErrors(['reason' => 'Tanggal ini sudah libur.']);

        $values = $data['status'] === 'work'
            ? ['name' => $row && in_array($row->type, ['national', 'joint'], true) ? $row->name : 'Hari kerja', 'type' => 'work', 'original_type' => $row && in_array($row->type, ['national', 'joint'], true) ? $row->type : null]
            : ['name' => $row && $row->original_type ? $row->name : 'Libur kantor', 'type' => $row->original_type ?? 'office', 'original_type' => null];
        DB::table('holidays')->updateOrInsert(['date' => $date], $values + ['source' => 'manual', 'reason' => trim($data['reason']), 'updated_at' => now(), 'created_at' => $row->created_at ?? now()]);

        return back()->with('success', $data['status'] === 'work' ? 'Tanggal ditetapkan Masuk.' : 'Tanggal ditetapkan Libur.');
    }

    public function sync(Request $request, HolidayService $holidays)
    {
        $this->authorizeManager($request);
        $count = $holidays->sync();

        return $count < 0
            ? back()->withErrors(['sync' => 'Sumber data libur pemerintah tidak dapat dijangkau. Coba lagi nanti atau isi manual.'])
            : back()->with('success', "Kalender libur diperbarui ({$count} tanggal).");
    }
}
