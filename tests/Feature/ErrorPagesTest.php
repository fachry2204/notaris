<?php

namespace Tests\Feature;

use Tests\TestCase;

class ErrorPagesTest extends TestCase
{
    public function test_unknown_page_shows_informative_404(): void
    {
        $this->get('/halaman-yang-tidak-ada-uji')
            ->assertNotFound()
            ->assertSee('Halaman yang Anda cari tidak ada', false)
            ->assertSee('Kode error: 404', false);
    }

    public function test_forbidden_page_shows_informative_403_with_login_link_for_guests(): void
    {
        $this->get('/dashboard/pegawai/data')
            ->assertRedirect();
        $this->withSession(['auth_user' => ['id' => 'err-staff', 'role' => 'STAFFADMIN', 'source' => 'user', 'fullName' => 'Staf']])
            ->get('/dashboard/pegawai/data')
            ->assertForbidden()
            ->assertSee('Anda tidak punya akses ke halaman ini', false)
            ->assertSee('Kode error: 403', false);
    }
}
