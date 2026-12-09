<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Nomor lama TT-2026-0001 diubah ke format TTB/0001/XII/2026, urutan lama dipertahankan.
    public function up(): void
    {
        if (! Schema::hasTable('manual_receipts')) return;
        $months = ['I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'];
        DB::transaction(function () use ($months) {
            $old = DB::table('manual_receipts')->where('receipt_number', 'like', 'TT-%')->orderBy('receipt_number')->orderBy('id')->lockForUpdate()->get();
            foreach ($old->groupBy(fn ($row) => (int) substr((string) $row->receipt_date, 0, 4)) as $year => $rows) {
                $next = DB::table('manual_receipts')->where('receipt_number', 'like', "TTB/%/{$year}")->pluck('receipt_number')
                    ->map(fn ($number) => (int) explode('/', $number)[1])->max() ?? 0;
                foreach ($rows as $row) {
                    $month = $months[(int) substr((string) $row->receipt_date, 5, 2) - 1];
                    DB::table('manual_receipts')->where('id', $row->id)->update(['receipt_number' => sprintf('TTB/%04d/%s/%d', ++$next, $month, $year)]);
                }
            }
        });
    }

    public function down(): void
    {
        // Tidak dikembalikan: nomor baru sudah bisa tercetak.
    }
};
