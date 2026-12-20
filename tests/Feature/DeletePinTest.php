<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Tests\TestCase;

class DeletePinTest extends TestCase
{
    use DatabaseTransactions;

    private function user(string $role, bool $approver = false): array
    {
        $id = 'pin-'.Str::lower(Str::random(10));
        DB::table('user')->insert(['id' => $id, 'username' => $id, 'email' => $id.'@example.test', 'fullName' => 'Uji PIN', 'passwordHash' => Hash::make('rahasia123'), 'role' => $role, 'isActive' => true, 'canApproveDelete' => $approver, 'createdAt' => now(), 'updatedAt' => now()]);

        return ['id' => $id, 'role' => $role, 'source' => 'user'];
    }

    private function receipt(): int
    {
        return DB::table('manual_receipts')->insertGetId(['receipt_number' => 'TTB/PIN/'.Str::random(6), 'receipt_date' => today(), 'submitter' => 'A', 'receiver' => 'B', 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_staff_delete_requires_a_holder_pin(): void
    {
        DB::table('admin')->update(['deletePinHash' => null]);
        DB::table('user')->update(['deletePinHash' => null]);
        $staff = $this->user('STAFFADMIN');
        RateLimiter::clear('delete-pin:'.$staff['id']);
        $id = $this->receipt();

        $this->withSession(['auth_user' => $staff])->delete('/dashboard/tanda-terima/'.$id)->assertSessionHasErrors('delete_pin');

        $approver = $this->user('STAFFADMIN', true);
        $this->withSession(['auth_user' => $approver])->put('/dashboard/profile/delete-pin', ['pin_current_password' => 'rahasia123', 'delete_pin' => '246810', 'delete_pin_confirmation' => '246810'])->assertSessionHasNoErrors();

        $this->withSession(['auth_user' => $staff])->delete('/dashboard/tanda-terima/'.$id, [], ['X-Delete-Pin' => '111111'])->assertSessionHasErrors('delete_pin');
        $this->assertDatabaseHas('manual_receipts', ['id' => $id]);
        $this->withSession(['auth_user' => $staff])->delete('/dashboard/tanda-terima/'.$id, [], ['X-Delete-Pin' => '246810'])->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('manual_receipts', ['id' => $id]);
    }

    public function test_holders_delete_without_pin_and_staff_cannot_set_pin(): void
    {
        $admin = $this->user('ADMINISTRATOR');
        $id = $this->receipt();
        $this->withSession(['auth_user' => $admin])->delete('/dashboard/tanda-terima/'.$id)->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('manual_receipts', ['id' => $id]);

        $staff = $this->user('STAFFADMIN');
        $this->withSession(['auth_user' => $staff])->put('/dashboard/profile/delete-pin', ['pin_current_password' => 'rahasia123', 'delete_pin' => '246810', 'delete_pin_confirmation' => '246810'])->assertForbidden();
    }
}
