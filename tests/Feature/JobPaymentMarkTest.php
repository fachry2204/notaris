<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class JobPaymentMarkTest extends TestCase
{
    use DatabaseTransactions;

    public function test_jobs_and_deeds_lists_flag_payment_status_from_the_linked_invoice(): void
    {
        $s = ['auth_user' => ['id' => 'pm-admin', 'role' => 'ADMINISTRATOR', 'source' => 'admin', 'fullName' => 'Admin']];
        DB::table('client')->insert(['id' => 'pm-c', 'name' => 'Klien Bayar', 'type' => 'corporate', 'updatedAt' => now()]);
        foreach (['pm-a' => 'Belum Bayar', 'pm-b' => 'DP Bayar', 'pm-c1' => 'Lunas', 'pm-d' => null] as $id => $status) {
            DB::table('badan_hukum')->insert(['id' => $id, 'trackingCode' => 'PM/'.$id, 'clientId' => 'pm-c', 'title' => 'Berkas '.$id, 'type' => 'PT', 'status' => 'SELESAI', 'priority' => 'MEDIUM', 'updatedAt' => now()]);
            DB::table('signed_deeds')->insert(['job_type' => 'badan_hukum', 'job_id' => $id, 'signed_date' => '2026-12-01', 'deed_number' => '1', 'created_at' => now(), 'updated_at' => now()]);
            if ($status) {
                DB::table('invoice')->insert(['id' => 'inv-'.$id, 'invoiceNumber' => 'PM-INV-'.$id, 'badanHukumId' => $id, 'status' => $status, 'amount' => 1000, 'date' => today(), 'createdAt' => now(), 'updatedAt' => now()]);
            }
        }
        $expected = ['pm-a' => 'BELUM', 'pm-b' => 'DP', 'pm-c1' => 'LUNAS', 'pm-d' => 'BELUM'];
        foreach (['/dashboard/jobs', '/dashboard/akta'] as $url) {
            $this->withSession($s)->get($url)->assertOk()->assertInertia(function (Assert $p) use ($expected) {
                $rows = collect($p->toArray()['props']['jobs']['data'])->keyBy('id');
                foreach ($expected as $id => $pay) {
                    $this->assertSame($pay, $rows[$id]['payStatus'] ?? null, $id);
                }
            });
        }
    }
}
