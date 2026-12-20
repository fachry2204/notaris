<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class NotarialRegisterTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.url' => 'http://localhost']);
        url()->forceRootUrl('http://localhost');
    }

    private function actor(string $role = 'STAFFADMIN'): array
    {
        return ['auth_user' => ['id' => 'register-test', 'role' => $role, 'source' => 'user', 'fullName' => 'Pengujian Surat']];
    }

    public function test_all_register_kinds_can_be_deleted_to_trash_and_restored_without_changing_data(): void
    {
        DB::table('user')->insert(['id' => 'register-trash-admin', 'username' => 'register-trash-admin', 'email' => 'register-trash-admin@example.test', 'fullName' => 'Admin Uji Registrasi', 'passwordHash' => bcrypt('test-password'), 'role' => 'ADMINISTRATOR', 'isActive' => true, 'createdAt' => now(), 'updatedAt' => now()]);
        $admin = ['auth_user' => ['id' => 'register-trash-admin', 'role' => 'ADMINISTRATOR', 'source' => 'user', 'fullName' => 'Admin Uji Registrasi']];
        foreach (\App\Http\Controllers\NotarialRegisterController::KINDS as $kind => $title) {
            $id = (string) Str::uuid();
            $tracking = 'REGISTER-TRASH-'.Str::random(10);
            DB::table('notarial_registers')->insert(['id' => $id, 'kind' => $kind, 'tracking_code' => $tracking, 'letter_number' => 'UJI/'.$tracking, 'appearing_parties' => json_encode(['Penghadap Uji Satu', 'Penghadap Uji Dua']), 'decedent_names' => json_encode(['Pewaris Uji']), 'record_date' => today(), 'work_type' => 'Pekerjaan Uji', 'applicant_name' => 'Pemohon Uji', 'notes' => "Catatan uji\nBaris kedua", 'created_at' => now(), 'updated_at' => now()]);
            $before = (array) DB::table('notarial_registers')->where('id', $id)->first();
            $base = '/dashboard/jobs/registers/'.$kind;
            $this->withDeletePin()->withSession($this->actor())->from($base.'/'.$id)->delete($base.'/'.$id)->assertRedirect($base)->assertSessionHasNoErrors();
            $this->assertDatabaseMissing('notarial_registers', ['id' => $id]);
            $this->withSession($this->actor())->get('/dashboard/jobs?search='.$tracking)->assertInertia(fn ($page) => $page->where('jobs.total', 0));
            $trash = DB::table('trash_items')->where('source_table', 'notarial_registers')->where('source_id', $id)->first();
            $this->assertNotNull($trash);
            $this->assertSame($title, $trash->category);
            $this->assertSame($base, $trash->return_url);
            $this->assertSame($tracking, $trash->label);
            $this->withSession($admin)->post('/dashboard/trash/'.$trash->id.'/restore')->assertSessionHasNoErrors();
            $this->assertSame($before, (array) DB::table('notarial_registers')->where('id', $id)->first());
            $this->withSession($this->actor())->get($base.'/'.$id)->assertOk();
            $this->withSession($this->actor())->get('/dashboard/jobs?search='.$tracking)->assertInertia(fn ($page) => $page->where('jobs.total', 1)->where('jobs.data.0.registerKind', $kind));
        }
    }

    public function test_register_delete_rejects_wrong_kind_and_unauthorized_role(): void
    {
        $id = (string) Str::uuid();
        DB::table('notarial_registers')->insert(['id' => $id, 'kind' => 'legalisasi', 'letter_number' => 'DELETE-GUARD-TEST', 'created_at' => now(), 'updated_at' => now()]);
        $this->withDeletePin()->withSession($this->actor('SUPPORT_OFFICER'))->delete('/dashboard/jobs/registers/legalisasi/'.$id)->assertForbidden();
        $this->withDeletePin()->withSession($this->actor())->delete('/dashboard/jobs/registers/waarmerking/'.$id)->assertNotFound();
        $this->assertDatabaseHas('notarial_registers', ['id' => $id, 'kind' => 'legalisasi']);
        $this->assertDatabaseMissing('trash_items', ['source_id' => $id]);
    }

    private function data(string $kind): array
    {
        if ($kind === 'keterangan_hak_waris') {
            return [
                'letter_number' => 'UJI/01/WARIS', 'record_date' => '2026-11-26', 'decedent_names' => ['Pewaris Uji Satu', 'Pewaris Uji Dua'],
                'death_place' => 'Jakarta', 'death_date' => '2026-10-01', 'death_certificate_date' => '2026-10-02',
                'death_certificate_number' => 'AKTA/UJI/01', 'has_will' => false,
            ];
        }

        return ['letter_number' => 'UJI/01/'.$kind, 'letter_date' => '2026-11-25', 'registration_date' => '2026-11-26',
            'letter_nature' => "Surat pengujian\nUraian lengkap surat", 'appearing_parties' => ['Penghadap Uji Satu', 'Penghadap Uji Dua']];
    }

    public function test_each_register_can_be_saved_read_edited_and_searched_in_its_own_list(): void
    {
        foreach (['legalisasi', 'waarmerking', 'keterangan_hak_waris'] as $kind) {
            $base = '/dashboard/jobs/registers/'.$kind;
            $data = $this->data($kind);
            $this->withSession($this->actor())->get($base.'/new')->assertOk();
            $this->withSession($this->actor())->post($base, $data)->assertSessionHasNoErrors()->assertRedirect();
            $row = DB::table('notarial_registers')->where('kind', $kind)->where('letter_number', $data['letter_number'])->first();
            $this->assertNotNull($row);
            $this->assertSame('register-test', $row->created_by);
            $this->withSession($this->actor())->get($base.'/'.$row->id)->assertInertia(fn ($page) => $page
                ->component('NotarialRegisters/Show')->where('record.letter_number', $data['letter_number']));
            $this->withSession($this->actor())->get($base.'/'.$row->id.'/edit')->assertInertia(fn ($page) => $page
                ->component('NotarialRegisters/Form')->where('record.letter_number', $data['letter_number']));
            if ($kind !== 'keterangan_hak_waris') {
                $this->assertSame($data['appearing_parties'], json_decode($row->appearing_parties, true));
            }
            if ($kind === 'keterangan_hak_waris') {
                $this->assertSame($data['decedent_names'], json_decode($row->decedent_names, true));
                $this->withSession($this->actor())->get($base.'/'.$row->id)->assertInertia(fn ($page) => $page->where('record.has_will', false));
                $data['has_will'] = true;
            }
            $data['letter_number'] = 'EDIT/100%_'.$kind;
            $this->withSession($this->actor())->put($base.'/'.$row->id, $data)->assertSessionHasNoErrors();
            $this->assertDatabaseHas('notarial_registers', ['id' => $row->id, 'letter_number' => $data['letter_number']]);
            $this->withSession($this->actor())->get($base.'?search='.urlencode('100%_'))->assertInertia(fn ($page) => $page->where('records.total', 1));
            $this->withSession($this->actor())->get('/dashboard/jobs/registers/invalid/'.$row->id)->assertNotFound();
            $other = $kind === 'legalisasi' ? 'waarmerking' : 'legalisasi';
            $this->withSession($this->actor())->get('/dashboard/jobs/registers/'.$other.'/'.$row->id)->assertNotFound();
        }
    }

    public function test_invalid_input_cannot_create_partial_registers(): void
    {
        $base = '/dashboard/jobs/registers/';
        foreach (['legalisasi', 'waarmerking', 'keterangan_hak_waris'] as $kind) {
            $this->withSession($this->actor())->post($base.$kind, [])->assertSessionHasErrors('letter_number');
        }
        $this->withSession($this->actor())->post($base.'waarmerking', [
            ...$this->data('waarmerking'), 'appearing_parties' => [''], 'registration_date' => '2026-01-01',
        ])->assertSessionHasErrors(['appearing_parties.0', 'registration_date']);
        $this->withSession($this->actor())->post($base.'keterangan_hak_waris', [
            ...$this->data('keterangan_hak_waris'), 'has_will' => 'maybe', 'decedent_names' => [],
        ])->assertSessionHasErrors(['has_will', 'decedent_names']);
        $this->withSession($this->actor())->post($base.'legalisasi', [
            ...$this->data('legalisasi'), 'letter_number' => str_repeat('X', 192), 'letter_nature' => str_repeat('A', 10001),
        ])->assertSessionHasErrors(['letter_number', 'letter_nature']);
        $this->assertSame(0, DB::table('notarial_registers')->where('created_by', 'register-test')->count());
    }

    public function test_registers_require_login_and_follow_existing_ob_restrictions(): void
    {
        $this->get('/dashboard/jobs/registers/legalisasi')->assertRedirect('/login');
        $this->withSession($this->actor('SUPPORT_OFFICER'))->get('/dashboard/jobs/registers/legalisasi')->assertForbidden();
        $this->withSession($this->actor('SUPPORT_OFFICER'))->post('/dashboard/jobs/registers/legalisasi', $this->data('legalisasi'))->assertForbidden();
    }

    public function test_legalisasi_preserves_multiple_parties_and_validates_changes_before_saving(): void
    {
        $base = '/dashboard/jobs/registers/legalisasi';
        $data = $this->data('legalisasi');
        $this->withSession($this->actor())->post($base, $data)->assertSessionHasNoErrors();
        $id = DB::table('notarial_registers')->where('created_by', 'register-test')->value('id');
        $data['appearing_parties'] = ['Penghadap Baru Satu', 'Penghadap Baru Dua', 'Penghadap Baru Tiga'];
        $this->withSession($this->actor())->put($base.'/'.$id, $data)->assertSessionHasNoErrors();
        $this->withSession($this->actor())->get($base.'/'.$id.'/edit')->assertInertia(fn ($page) => $page->where('record.appearing_parties', $data['appearing_parties']));
        $this->withSession($this->actor())->get($base.'/'.$id)->assertInertia(fn ($page) => $page->where('record.appearing_parties', $data['appearing_parties']));
        foreach ([[], [''], array_fill(0, 51, 'Nama Uji')] as $invalid) {
            $this->withSession($this->actor())->put($base.'/'.$id, [...$data, 'appearing_parties' => $invalid])->assertSessionHasErrors();
            $this->assertSame($data['appearing_parties'], json_decode(DB::table('notarial_registers')->where('id', $id)->value('appearing_parties'), true));
        }
        $this->withSession($this->actor())->get($base.'?search='.urlencode('Penghadap Baru Tiga'))->assertInertia(fn ($page) => $page->where('records.total', 1));
    }

    public function test_register_numbers_are_generated_once_and_all_three_types_appear_in_data_berkas(): void
    {
        $this->travelTo(now()->setDate(2044, 3, 4));
        $codes = [];
        foreach (['legalisasi' => 'LEG', 'waarmerking' => 'WRM', 'keterangan_hak_waris' => 'KHW'] as $kind => $prefix) {
            $base = '/dashboard/jobs/registers/'.$kind;
            $preview = $this->withSession($this->actor())->get($base.'/new')->viewData('page')['props']['numberPreview'];
            $this->withSession($this->actor())->get($base.'/new')->assertInertia(fn ($page) => $page->where('numberPreview', $preview));
            $data = $this->data($kind);
            $this->withSession($this->actor())->post($base, [...$data, 'tracking_code' => 'FORGED'])->assertSessionHasNoErrors();
            $row = DB::table('notarial_registers')->where('kind', $kind)->where('created_by', 'register-test')->first();
            $this->assertMatchesRegularExpression('/^\d{4}\/'.$prefix.'\/III\/2044$/', $row->tracking_code);
            $this->assertSame($preview, $row->tracking_code);
            $codes[] = $row->tracking_code;
            $data['letter_number'] = 'EDIT/'.$kind;
            $this->withSession($this->actor())->put($base.'/'.$row->id, [...$data, 'tracking_code' => 'FORGED-EDIT'])->assertSessionHasNoErrors();
            $this->assertDatabaseHas('notarial_registers', ['id' => $row->id, 'tracking_code' => $row->tracking_code]);
            foreach (['ADMINISTRATOR', 'STAFFADMIN'] as $role) {
                $this->withSession($this->actor($role))->get('/dashboard/jobs?search='.urlencode($row->tracking_code))->assertInertia(fn ($page) => $page
                    ->where('jobs.total', 1)->where('jobs.data.0.id', $row->id)->where('jobs.data.0.registerKind', $kind)
                    ->where('jobs.data.0.trackingCode', $row->tracking_code)->where('jobs.data.0.status', 'TERCATAT'));
            }
            $this->withSession($this->actor())->get('/dashboard/jobs?status=UNSIGNED&search='.urlencode($row->tracking_code))->assertInertia(fn ($page) => $page->where('jobs.total', 0));
        }
        $this->assertCount(3, array_unique($codes));
        $this->withSession($this->actor())->post('/dashboard/jobs/registers/legalisasi', $this->data('legalisasi'))->assertSessionHasNoErrors();
        $this->assertSame(2, DB::table('notarial_registers')->where('kind', 'legalisasi')->where('created_by', 'register-test')->distinct()->count('tracking_code'));
        $this->withSession($this->actor())->get('/dashboard/jobs?status=TERCATAT&search=EDIT%2F')->assertInertia(fn ($page) => $page->where('jobs.total', 3));
        $this->travelBack();
    }

    public function test_letter_search_pagination_and_existing_record_backfill_are_supported(): void
    {
        $migration = require database_path('migrations/2026_11_27_000001_add_tracking_code_to_notarial_registers.php');
        foreach (range(1, 21) as $index) {
            DB::table('notarial_registers')->insert([
                'id' => (string) Str::uuid(), 'kind' => 'waarmerking',
                'letter_number' => 'PAGE-REGISTER-TEST-'.$index, 'appearing_parties' => json_encode(['Penghadap Pagination']),
                'created_at' => '2042-01-01 10:00:00', 'updated_at' => '2042-01-01 10:00:00',
            ]);
        }
        $migration->up();
        $rows = DB::table('notarial_registers')->where('letter_number', 'like', 'PAGE-REGISTER-TEST-%')->get();
        $this->assertCount(21, $rows);
        $this->assertCount(21, $rows->pluck('tracking_code')->unique());
        foreach ($rows as $row) {
            $this->assertMatchesRegularExpression('/^\d{4}\/WRM\/I\/2042$/', $row->tracking_code);
        }
        $this->withSession($this->actor())->get('/dashboard/jobs?search=PAGE-REGISTER-TEST')->assertInertia(fn ($page) => $page->where('jobs.total', 21)->has('jobs.data', 20)->where('jobs.last_page', 2));
        $this->withSession($this->actor())->get('/dashboard/jobs?search=PAGE-REGISTER-TEST&page=2')->assertInertia(fn ($page) => $page->where('jobs.total', 21)->has('jobs.data', 1));
        $this->withSession($this->actor())->get('/dashboard/jobs?search=Penghadap%20Pagination')->assertInertia(fn ($page) => $page->where('jobs.total', 21));
        $codes = $rows->pluck('tracking_code', 'id')->all();
        $migration->up();
        $this->assertSame($codes, DB::table('notarial_registers')->whereIn('id', array_keys($codes))->pluck('tracking_code', 'id')->all());
    }

    public function test_other_work_can_be_created_edited_and_found_in_both_lists_with_a_fixed_automatic_number(): void
    {
        $base = '/dashboard/jobs/registers/pekerjaan_lainnya';
        $preview = $this->withSession($this->actor())->get($base.'/new')->assertOk()->viewData('page')['props']['numberPreview'];
        $data = ['record_date' => '2026-11-27', 'work_type' => 'Pengurusan Dokumen Uji', 'applicant_name' => 'Pemohon Uji Pekerjaan Lainnya', 'notes' => "Catatan uji baris satu\nBaris dua"];
        $this->withSession($this->actor())->post($base, [...$data, 'letter_number' => 'FORGED', 'tracking_code' => 'FORGED'])->assertSessionHasNoErrors();
        $row = DB::table('notarial_registers')->where('kind', 'pekerjaan_lainnya')->where('created_by', 'register-test')->first();
        $this->assertNotNull($row);
        $this->assertSame($preview, $row->letter_number);
        $this->assertSame($preview, $row->tracking_code);
        $this->assertMatchesRegularExpression('/^\d{4}\/PKL\/[IVX]+\/\d{4}$/', $row->letter_number);
        $this->withSession($this->actor())->get($base.'/'.$row->id)->assertInertia(fn ($page) => $page
            ->where('record.work_type', $data['work_type'])->where('record.applicant_name', $data['applicant_name'])->where('record.notes', $data['notes']));
        $data['work_type'] = 'Pekerjaan Uji Diperbarui';
        $data['notes'] = '';
        $this->withSession($this->actor())->put($base.'/'.$row->id, [...$data, 'letter_number' => 'FORGED'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('notarial_registers', ['id' => $row->id, 'work_type' => $data['work_type'], 'letter_number' => $preview, 'tracking_code' => $preview, 'notes' => null]);
        $this->withSession($this->actor())->get($base.'/'.$row->id.'/edit')->assertInertia(fn ($page) => $page->where('record.applicant_name', $data['applicant_name'])->where('numberPreview', $preview));
        foreach ([$preview, $data['work_type'], $data['applicant_name']] as $term) {
            $this->withSession($this->actor())->get($base.'?search='.urlencode($term))->assertInertia(fn ($page) => $page->where('records.total', 1));
            foreach (['ADMINISTRATOR', 'STAFFADMIN'] as $role) {
                $this->withSession($this->actor($role))->get('/dashboard/jobs?search='.urlencode($term))->assertInertia(fn ($page) => $page
                    ->where('jobs.total', 1)->where('jobs.data.0.registerKind', 'pekerjaan_lainnya')->where('jobs.data.0.title', $data['work_type'])->where('jobs.data.0.clientName', $data['applicant_name']));
            }
        }
    }

    public function test_other_work_requires_valid_fields_without_consuming_a_number_or_creating_a_partial_record(): void
    {
        $base = '/dashboard/jobs/registers/pekerjaan_lainnya';
        $preview = $this->withSession($this->actor())->get($base.'/new')->viewData('page')['props']['numberPreview'];
        $this->withSession($this->actor())->post($base, [])->assertSessionHasErrors(['record_date', 'work_type', 'applicant_name']);
        $this->withSession($this->actor())->post($base, ['record_date' => 'invalid', 'work_type' => str_repeat('A', 256), 'applicant_name' => str_repeat('B', 192), 'notes' => str_repeat('C', 10001)])->assertSessionHasErrors(['record_date', 'work_type', 'applicant_name', 'notes']);
        $this->withSession($this->actor())->get($base.'/new')->assertInertia(fn ($page) => $page->where('numberPreview', $preview));
        $this->assertDatabaseMissing('notarial_registers', ['kind' => 'pekerjaan_lainnya', 'created_by' => 'register-test']);
        $this->withSession($this->actor('SUPPORT_OFFICER'))->post($base,['record_date' => '2026-11-27', 'work_type' => 'Uji', 'applicant_name' => 'Uji'])->assertForbidden();
    }
}
