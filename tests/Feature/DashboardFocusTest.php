<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DashboardFocusTest extends TestCase
{
    use DatabaseTransactions;

    public function test_dashboard_counts_all_deadlines_due_within_seven_days_not_only_listed_rows(): void
    {
        DB::table('client')->insert(['id' => 'due-client', 'name' => 'Client Deadline', 'type' => 'individual', 'updatedAt' => now()]);
        $before = $this->withSession(['auth_user' => ['id' => 'due-admin', 'role' => 'ADMINISTRATOR', 'source' => 'admin', 'fullName' => 'Admin']])
            ->get('/dashboard')->viewData('page')['props']['dueSoonCount'];

        foreach (range(1, 10) as $i) {
            DB::table('badan_hukum')->insert(['id' => "due-job-$i", 'trackingCode' => "DUE/$i", 'clientId' => 'due-client', 'title' => "Berkas $i", 'type' => 'PT', 'status' => 'PROSES', 'priority' => 'MEDIUM', 'deadline' => today()->addDays(2), 'createdAt' => now(), 'updatedAt' => now()]);
        }

        $this->withSession(['auth_user' => ['id' => 'due-admin', 'role' => 'ADMINISTRATOR', 'source' => 'admin', 'fullName' => 'Admin']])
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard')
                ->where('dueSoonCount', $before + 10)
                ->has('deadlines', min(8, $before + 10)));
    }
}
