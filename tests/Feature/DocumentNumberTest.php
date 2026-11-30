<?php

namespace Tests\Feature;

use App\Services\DocumentNumberService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DocumentNumberTest extends TestCase
{
    use DatabaseTransactions;

    public function test_next_number_skips_numbers_already_used_when_sequence_is_out_of_sync(): void
    {
        $service = app(DocumentNumberService::class);
        $date = '2041-03-10';
        DB::table('sequence')->where(['category' => 'INVOICE', 'year' => 2041])->delete();
        $first = $service->preview('invoice', $date);
        DB::table('invoice')->insert(['id' => 'seq-used', 'invoiceNumber' => $first, 'amount' => 1, 'status' => 'Belum Bayar', 'date' => $date, 'createdAt' => now(), 'updatedAt' => now()]);

        $next = $service->next('invoice', $date);

        $this->assertNotSame($first, $next);
        $this->assertStringStartsWith('0002/', $next);
        $this->assertSame(2, (int) DB::table('sequence')->where(['category' => 'INVOICE', 'year' => 2041])->value('lastNum'));
    }
}
