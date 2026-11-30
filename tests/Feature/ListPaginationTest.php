<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ListPaginationTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('notaris_test', DB::connection()->getDatabaseName());
        config(['app.url' => 'http://localhost']);
        url()->forceRootUrl('http://localhost');
        $id = 'pagination-admin-'.Str::random(8);
        DB::table('user')->insert(['id' => $id, 'username' => $id, 'email' => $id.'@example.test', 'fullName' => 'Admin Pagination', 'passwordHash' => bcrypt('test-password'), 'role' => 'ADMINISTRATOR', 'isActive' => true, 'createdAt' => now(), 'updatedAt' => now()]);
        $this->withSession(['auth_user' => ['id' => $id, 'role' => 'ADMINISTRATOR', 'source' => 'user', 'fullName' => 'Admin Pagination']]);
    }

    public function test_document_pages_return_twenty_records_with_filtered_counts_and_no_duplicates(): void
    {
        $prefix = 'PAGEQA-'.Str::random(10).'-';
        for ($i = 1; $i <= 41; $i++) {
            $suffix = str_pad((string) $i, 3, '0', STR_PAD_LEFT);
            $id = $prefix.$suffix;
            DB::table('quotation')->insert(['id' => $id, 'quotationNumber' => $id, 'clientName' => 'Pengujian Pagination', 'picUserId' => session('auth_user.id'), 'subject' => $prefix, 'quotationDate' => today(), 'status' => 'Draft', 'subtotal' => 100000, 'grandTotal' => 100000, 'createdAt' => now()->startOfSecond(), 'updatedAt' => now()]);
            DB::table('invoice')->insert(['id' => 'inv-'.$id, 'invoiceNumber' => 'INV-'.$id, 'quotationId' => $id, 'amount' => 100000, 'status' => 'Belum Bayar', 'date' => now(), 'createdAt' => now()->startOfSecond(), 'updatedAt' => now()]);
        }
        foreach ([['/dashboard/quotation', 'quotations', 'Draft'], ['/dashboard/invoice', 'invoices', 'Belum Bayar']] as [$route, $key, $status]) {
            $seen = [];
            foreach ([1 => [20, 1, 20], 2 => [20, 21, 40], 3 => [1, 41, 41]] as $page => [$size, $from, $to]) {
                $response = $this->get($route.'?'.http_build_query(['search' => $prefix, 'status' => $status, 'page' => $page]))->assertOk();
                $response->assertInertia(fn (Assert $view) => $view->where($key.'.per_page', 20)->where($key.'.total', 41)->where($key.'.current_page', $page)->where($key.'.last_page', 3)->where($key.'.from', $from)->where($key.'.to', $to)->has($key.'.data', $size));
                $data = $response->viewData('page')['props'][$key];
                $ids = collect($data['data'])->pluck('id')->all();
                $this->assertSame([], array_values(array_intersect($seen, $ids)));
                $seen = [...$seen, ...$ids];
                if ($page < 3) {
                    parse_str(parse_url($data['next_page_url'], PHP_URL_QUERY), $query);
                    $this->assertSame($prefix, $query['search']);
                    $this->assertSame($status, $query['status']);
                    $this->assertSame((string) ($page + 1), $query['page']);
                }
            }
            $this->assertCount(41, array_unique($seen));
            $this->get($route.'?search=PAGEQA-NO-MATCH-'.Str::random(12))->assertOk()->assertInertia(fn (Assert $view) => $view->where($key.'.total', 0)->where($key.'.from', null)->where($key.'.to', null)->has($key.'.data', 0));
        }
    }

    public function test_operational_lists_all_use_twenty_records_per_page(): void
    {
        foreach ([
            '/dashboard/clients' => 'clients', '/dashboard/pegawai/data' => 'staff',
            '/dashboard/jobs' => 'jobs', '/dashboard/jobs/registers/legalisasi' => 'records',
            '/dashboard/pegawai/absensi' => 'records', '/dashboard/pegawai/absensi/overtime' => 'records',
            '/dashboard/tasks' => 'tasks', '/dashboard/finance' => 'journal',
            '/dashboard/payroll' => 'items', '/dashboard/payroll/salaries' => 'rows',
            '/dashboard/akta' => 'jobs', '/dashboard/audit' => 'rows',
            '/dashboard/saksi' => 'rows', '/dashboard/system/users' => 'accounts',
            '/dashboard/trash' => 'items',
        ] as $route => $key) {
            $this->get($route)->assertOk()->assertInertia(fn (Assert $view) => $view->where($key.'.per_page', 20)->where($key.'.data', fn ($data) => count($data) <= 20));
        }
    }
}
