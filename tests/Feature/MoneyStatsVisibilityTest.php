<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MoneyStatsVisibilityTest extends TestCase
{
    use DatabaseTransactions;

    private function as(string $role): array
    {
        return ['auth_user' => ['id' => 'ms-'.strtolower($role), 'role' => $role, 'source' => 'user', 'fullName' => 'Uji '.$role]];
    }

    public function test_employee_gets_no_money_stats(): void
    {
        $this->withSession($this->as('STAFFADMIN'))->get('/dashboard/invoice')->assertOk()->assertInertia(fn (Assert $p) => $p->where('stats', null));
        $this->withSession($this->as('STAFFADMIN'))->get('/dashboard/quotation')->assertOk()->assertInertia(fn (Assert $p) => $p->where('stats.value', null)->has('stats.total'));
    }

    public function test_admin_and_leader_still_see_money_stats(): void
    {
        foreach (['ADMINISTRATOR', 'PIMPINAN'] as $role) {
            $this->withSession($this->as($role))->get('/dashboard/invoice')->assertInertia(fn (Assert $p) => $p->has('stats.paid')->has('stats.dp')->has('stats.unpaid'));
            $this->withSession($this->as($role))->get('/dashboard/quotation')->assertInertia(fn (Assert $p) => $p->has('stats.value'));
        }
    }
}
