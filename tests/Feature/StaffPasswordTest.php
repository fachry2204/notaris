<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class StaffPasswordTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        DB::beginTransaction();
        DB::table('user')->insert(['id' => 'pw-user', 'username' => 'pw-user', 'email' => 'pw-user@example.invalid', 'fullName' => 'Pegawai Password', 'passwordHash' => Hash::make('lama-sekali'), 'role' => 'STAFFADMIN', 'isActive' => true, 'createdAt' => now(), 'updatedAt' => now()]);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    private function admin(): array
    {
        return ['auth_user' => ['id' => 'pw-admin', 'role' => 'ADMINISTRATOR', 'source' => 'admin', 'fullName' => 'Admin Password']];
    }

    public function test_reset_creates_a_random_strong_password_shown_once(): void
    {
        $this->withSession($this->admin())->post('/dashboard/pegawai/data/pw-user/reset-password')->assertRedirect();
        $first = session('new_password');
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{12}$/', $first);
        $this->assertTrue(Hash::check($first, DB::table('user')->where('id', 'pw-user')->value('passwordHash')));
        $this->assertFalse(Hash::check('1234', DB::table('user')->where('id', 'pw-user')->value('passwordHash')));

        $this->withSession($this->admin())->post('/dashboard/pegawai/data/pw-user/reset-password');
        $this->assertNotSame($first, session('new_password'));
    }

    public function test_new_staff_gets_the_user1234_default_password(): void
    {
        $this->withSession($this->admin())->post(route('staff.store'), ['fullName' => 'Pegawai Baru PW', 'username' => 'pw-baru', 'email' => 'pw-baru@example.invalid', 'role' => 'STAFFADMIN'])->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('user1234', DB::table('user')->where('username', 'pw-baru')->value('passwordHash')));
    }

    public function test_minimum_password_length_is_eight_when_editing_staff_or_creating_accounts(): void
    {
        $edit = ['fullName' => 'Pegawai Password', 'email' => 'pw-user@example.invalid', 'role' => 'STAFFADMIN', 'isActive' => 1];
        $this->withSession($this->admin())->put('/dashboard/pegawai/data/pw-user', [...$edit, 'password' => '1234567'])->assertSessionHasErrors('password');
        $this->assertTrue(Hash::check('lama-sekali', DB::table('user')->where('id', 'pw-user')->value('passwordHash')));
        $this->withSession($this->admin())->put('/dashboard/pegawai/data/pw-user', [...$edit, 'password' => '12345678'])->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('12345678', DB::table('user')->where('id', 'pw-user')->value('passwordHash')));

        $account = ['phone' => '', 'role' => 'STAFFADMIN', 'isActive' => true, 'username' => 'pw-akun', 'email' => 'pw-akun@example.invalid', 'fullName' => 'Akun Password'];
        $this->withSession($this->admin())->post('/dashboard/system/users', [...$account, 'password' => 'abc1234'])->assertSessionHasErrors('password');
        $this->withSession($this->admin())->post('/dashboard/system/users', [...$account, 'password' => 'abc12345'])->assertSessionHasNoErrors();
    }

    public function test_new_staff_must_change_the_default_password_on_first_login(): void
    {
        $this->withSession($this->admin())->post(route('staff.store'), ['fullName' => 'Pegawai Wajib Ganti', 'username' => 'pw-wajib', 'email' => 'pw-wajib@example.invalid', 'role' => 'STAFFADMIN'])->assertSessionHasNoErrors();
        $this->assertSame(1, (int) DB::table('user')->where('username', 'pw-wajib')->value('must_change_password'));

        $this->flushSession();
        $this->post('/login', ['username' => 'pw-wajib', 'password' => 'user1234'])->assertSessionHasNoErrors();
        $this->get('/dashboard')->assertRedirect(route('profile.show'));
        $this->get('/dashboard/pegawai/absensi')->assertRedirect(route('profile.show'));
        $this->get('/dashboard/profile')->assertOk();

        $profile = ['fullName' => 'Pegawai Wajib Ganti', 'email' => 'pw-wajib@example.invalid', 'phone' => '', 'current_password' => 'user1234'];
        $this->put('/dashboard/profile', $profile)->assertSessionHasErrors('password');
        $this->put('/dashboard/profile', [...$profile, 'password' => 'user1234', 'password_confirmation' => 'user1234'])->assertSessionHasErrors('password');
        $this->put('/dashboard/profile', [...$profile, 'password' => 'baru-12345', 'password_confirmation' => 'baru-12345'])->assertSessionHasNoErrors();

        $this->assertSame(0, (int) DB::table('user')->where('username', 'pw-wajib')->value('must_change_password'));
        $this->get('/dashboard')->assertOk();
    }

    public function test_reset_password_also_requires_a_change_but_existing_accounts_are_unaffected(): void
    {
        $this->assertSame(0, (int) DB::table('user')->where('id', 'pw-user')->value('must_change_password'));
        $this->withSession($this->admin())->post('/dashboard/pegawai/data/pw-user/reset-password');
        $this->assertSame(1, (int) DB::table('user')->where('id', 'pw-user')->value('must_change_password'));
    }
}
