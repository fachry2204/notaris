<?php

namespace Tests\Feature;

use App\Support\Phone;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PhoneNormalizationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        DB::beginTransaction();
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    public function test_normalize_keeps_digits_only_and_rewrites_leading_zero_or_62(): void
    {
        $this->assertSame('+6281234567890', Phone::normalize('0812-3456-7890'));
        $this->assertSame('+6281234567890', Phone::normalize('+62 812 3456 7890'));
        $this->assertSame('+6281234567890', Phone::normalize('6281234567890'));
        $this->assertSame('+628123', Phone::normalize('0812abc3'));
        $this->assertSame('', Phone::normalize('---'));
    }

    public function test_phone_sent_by_forms_is_stored_in_plus_62_format(): void
    {
        $admin = ['auth_user' => ['id' => 'ph-admin', 'role' => 'ADMINISTRATOR', 'source' => 'admin', 'fullName' => 'Admin Telp']];
        $this->withSession($admin)->post('/dashboard/clients', ['name' => 'Klien Telepon', 'type' => 'individual', 'phone' => '0812-2220-9847'])->assertSessionHasNoErrors();
        $this->assertSame('+6281222209847', DB::table('client')->where('name', 'Klien Telepon')->value('phone'));
    }
}
