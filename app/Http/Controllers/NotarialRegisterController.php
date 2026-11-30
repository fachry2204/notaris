<?php

namespace App\Http\Controllers;

use App\Services\DocumentNumberService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;

class NotarialRegisterController extends Controller
{
    public function __construct(private readonly DocumentNumberService $numbers) {}

    public const KINDS = [
        'legalisasi' => 'Legalisasi',
        'waarmerking' => 'Waarmerking',
        'keterangan_hak_waris' => 'Keterangan Mengenai Hak Waris',
        'pekerjaan_lainnya' => 'Pekerjaan Lainnya',
    ];

    public function index(Request $request, string $kind)
    {
        abort_unless(isset(self::KINDS[$kind]), 404);
        $filters = $request->validate(['search' => 'nullable|string|max:191']);
        $search = trim((string) ($filters['search'] ?? ''));
        $query = DB::table('notarial_registers')->where('kind', $kind);
        if ($search !== '') {
            $term = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search).'%';
            $query->where(function ($query) use ($term) {
                foreach (['tracking_code', 'letter_number', 'letter_nature', 'appearing_parties', 'decedent_names', 'work_type', 'applicant_name', 'notes'] as $column) {
                    $query->orWhereRaw("$column LIKE ? ESCAPE '!'", [$term]);
                }
            });
        }

        return Inertia::render('NotarialRegisters/Index', ['kind' => $kind, 'title' => self::KINDS[$kind], 'search' => $search, 'records' => $query->orderByDesc('created_at')->orderByDesc('id')->paginate(20)->withQueryString()->through(fn ($row) => $this->decode($row))]);
    }

    public function create(string $kind)
    {
        abort_unless(isset(self::KINDS[$kind]), 404);

        return Inertia::render('NotarialRegisters/Form', ['kind' => $kind, 'title' => self::KINDS[$kind], 'record' => null, 'numberPreview' => $this->numbers->preview($kind)]);
    }

    public function store(Request $request, string $kind)
    {
        abort_unless(isset(self::KINDS[$kind]), 404);
        $data = $this->validated($request, $kind);
        $id = (string) Str::uuid();
        DB::transaction(function () use ($data, $id, $kind, $request) {
            do {
                $number = $this->numbers->next($kind);
                $used = DB::table('notarial_registers')->where('tracking_code', $number)->exists();
                foreach (['badan_hukum', 'non_badan_hukum', 'ppat'] as $table) {
                    $used = $used || DB::table($table)->where('trackingCode', $number)->exists();
                }
            } while ($used);
            if ($kind === 'pekerjaan_lainnya') {
                $data['letter_number'] = $number;
            }
            DB::table('notarial_registers')->insert([...$data, 'id' => $id, 'kind' => $kind, 'tracking_code' => $number, 'created_by' => $request->session()->get('auth_user.id'), 'created_at' => now(), 'updated_at' => now()]);
        }, 3);

        return redirect()->route('notarial-registers.show', [$kind, $id])->with('success', 'Data '.self::KINDS[$kind].' berhasil disimpan.');
    }

    public function show(string $kind, string $id)
    {
        $record = $this->find($kind, $id);

        return Inertia::render('NotarialRegisters/Show', ['kind' => $kind, 'title' => self::KINDS[$kind], 'record' => $record]);
    }

    public function edit(string $kind, string $id)
    {
        $record = $this->find($kind, $id);

        return Inertia::render('NotarialRegisters/Form', ['kind' => $kind, 'title' => self::KINDS[$kind], 'record' => $record, 'numberPreview' => $record->tracking_code]);
    }

    public function update(Request $request, string $kind, string $id)
    {
        $this->find($kind, $id);
        $data = $this->validated($request, $kind);
        DB::table('notarial_registers')->where('kind', $kind)->where('id', $id)->update([...$data, 'updated_at' => now()]);

        return redirect()->route('notarial-registers.show', [$kind, $id])->with('success', 'Data '.self::KINDS[$kind].' berhasil diperbarui.');
    }

    public function destroy(Request $request, string $kind, string $id)
    {
        abort_unless(in_array($request->session()->get('auth_user.role'), ['ADMINISTRATOR', 'PIMPINAN', 'STAFFADMIN'], true), 403);
        DB::transaction(function () use ($kind, $id) {
            abort_unless(isset(self::KINDS[$kind]), 404);
            abort_unless(DB::table('notarial_registers')->where('kind', $kind)->where('id', $id)->lockForUpdate()->first(), 404);
            app(\App\Services\TrashService::class)->move('notarial_registers', $id);
        }, 3);

        return redirect()->route('notarial-registers.index', $kind)->with('success', 'Data '.self::KINDS[$kind].' dipindahkan ke Trash selama 30 hari.');
    }

    private function validated(Request $request, string $kind): array
    {
        $rules = $kind === 'pekerjaan_lainnya' ? [] : ['letter_number' => 'required|string|max:191'];
        if ($kind === 'pekerjaan_lainnya') {
            $rules += ['record_date' => 'required|date', 'work_type' => 'required|string|max:255', 'applicant_name' => 'required|string|max:191', 'notes' => 'nullable|string|max:10000'];
        } elseif ($kind === 'keterangan_hak_waris') {
            $rules += ['record_date' => 'required|date', 'decedent_names' => 'required|array|min:1|max:50', 'decedent_names.*' => 'required|string|max:191', 'death_place' => 'required|string|max:255', 'death_date' => 'required|date|before_or_equal:record_date', 'death_certificate_date' => 'required|date|after_or_equal:death_date', 'death_certificate_number' => 'required|string|max:191', 'has_will' => 'required|boolean'];
        } else {
            $rules += ['letter_date' => 'required|date', 'registration_date' => 'required|date|after_or_equal:letter_date', 'letter_nature' => 'required|string|max:10000'];
            $rules += ['appearing_parties' => 'required|array|min:1|max:50', 'appearing_parties.*' => 'required|string|max:191'];
        }
        $data = $request->validate($rules, [], [
            'letter_number' => $kind === 'keterangan_hak_waris' ? 'No Surat Keterangan Ahli Waris' : 'Nomor Surat '.self::KINDS[$kind],
            'letter_date' => 'Tanggal Surat', 'registration_date' => $kind === 'legalisasi' ? 'Tanggal Legalisasi' : 'Tanggal Didaftarkan',
            'letter_nature' => 'Sifat Surat', 'appearing_parties' => 'Penghadap', 'appearing_parties.*' => 'Nama Penghadap',
            'record_date' => 'Tanggal', 'decedent_names' => 'Nama Pewaris', 'decedent_names.*' => 'Nama Pewaris', 'death_place' => 'Tempat Kematian', 'death_date' => 'Tanggal Kematian', 'death_certificate_date' => 'Tanggal Akta Kematian', 'death_certificate_number' => 'Nomor Akta Kematian', 'has_will' => 'Apakah Ada Wasiat',
            'work_type' => 'Jenis Pekerjaan', 'applicant_name' => 'Nama Pemohon', 'notes' => 'Catatan',
        ]);
        foreach (['appearing_parties', 'decedent_names'] as $field) {
            if (isset($data[$field])) {
                $data[$field] = json_encode(array_values($data[$field]), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            }
        }

        return $data;
    }

    private function find(string $kind, string $id): object
    {
        abort_unless(isset(self::KINDS[$kind]), 404);
        $row = DB::table('notarial_registers')->where('kind', $kind)->where('id', $id)->first();
        abort_unless($row, 404);

        return $this->decode($row);
    }

    private function decode(object $row): object
    {
        foreach (['appearing_parties', 'decedent_names'] as $field) {
            $row->{$field} = json_decode($row->{$field} ?: '[]', true) ?: [];
        }
        $row->has_will = $row->has_will === null ? null : (bool) $row->has_will;

        return $row;
    }
}
