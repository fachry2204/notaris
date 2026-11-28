<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SignedDeedRepertoriumTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.url'=>'http://localhost']); url()->forceRootUrl('http://localhost');
        DB::table('user')->insert(['id'=>'repertorium-user','username'=>'repertorium-user','email'=>'repertorium@example.invalid','fullName'=>'Pengujian Repertorium','passwordHash'=>'unused','role'=>'STAFFADMIN','isActive'=>true,'createdAt'=>now(),'updatedAt'=>now()]);
        DB::table('client')->insert(['id'=>'repertorium-client','indexNo'=>999992,'name'=>'Client Pengujian Repertorium','updatedAt'=>now()]);
        DB::table('badan_hukum')->insert(['id'=>'repertorium-job','trackingCode'=>'BHM/UJI/REPERTORIUM','clientId'=>'repertorium-client','staffId'=>'repertorium-user','title'=>'Pengujian Repertorium','type'=>'PT / PMA','updatedAt'=>now()]);
    }

    private function actor(): array { return ['auth_user'=>['id'=>'repertorium-user','role'=>'STAFFADMIN','source'=>'user','fullName'=>'Pengujian Repertorium']]; }
    private string $path = '/dashboard/jobs/badan_hukum/repertorium-job/signed-deed';

    public function test_repertorium_persists_on_create_edit_and_clear_and_is_returned_to_form(): void
    {
        $data=['signed_date'=>'2026-11-26','repertorium_number'=>'0001/REP/XI/2026','deed_number'=>'AKTA-01','notes'=>'Dokumen pengujian'];
        $this->withSession($this->actor())->post($this->path,$data)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('signed_deeds',['job_id'=>'repertorium-job','repertorium_number'=>'0001/REP/XI/2026','deed_number'=>'AKTA-01']);
        $this->withSession($this->actor())->get('/dashboard/jobs/badan_hukum/repertorium-job')->assertInertia(fn($page)=>$page->where('signedDeed.repertorium_number','0001/REP/XI/2026'));
        $data['repertorium_number']='0002/REP/XI/2026';
        $this->withSession($this->actor())->post($this->path,$data)->assertSessionHasNoErrors();
        $this->assertSame(1,DB::table('signed_deeds')->where('job_id','repertorium-job')->count());
        $this->assertDatabaseHas('signed_deeds',['job_id'=>'repertorium-job','repertorium_number'=>'0002/REP/XI/2026']);
        unset($data['repertorium_number']);
        $this->withSession($this->actor())->post($this->path,$data)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('signed_deeds',['job_id'=>'repertorium-job','repertorium_number'=>'0002/REP/XI/2026']);
        $this->withSession($this->actor())->post($this->path,[...$data,'repertorium_number'=>''])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('signed_deeds',['job_id'=>'repertorium-job','repertorium_number'=>null]);
    }

    public function test_repertorium_length_is_validated_without_saving_partial_changes(): void
    {
        $this->withSession($this->actor())->post($this->path,['signed_date'=>'2026-11-26','repertorium_number'=>str_repeat('A',192)])->assertSessionHasErrors('repertorium_number');
        $this->assertDatabaseMissing('signed_deeds',['job_id'=>'repertorium-job']);
        $this->withSession($this->actor())->post($this->path,['signed_date'=>'2026-11-26','repertorium_number'=>str_repeat('A',191)])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('signed_deeds',['job_id'=>'repertorium-job','repertorium_number'=>str_repeat('A',191)]);
    }
}
