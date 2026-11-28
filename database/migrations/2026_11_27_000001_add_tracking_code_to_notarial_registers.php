<?php

use App\Services\DocumentNumberService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('notarial_registers', 'tracking_code')) {
            Schema::table('notarial_registers', function (Blueprint $table) {
                $table->string('tracking_code', 191)->nullable()->unique()->after('kind');
            });
        }

        // Existing letters also need a number so they can appear in Data Berkas.
        $numbers = app(DocumentNumberService::class);
        foreach (DB::table('notarial_registers')->whereNull('tracking_code')->orderBy('created_at')->orderBy('id')->get() as $record) {
            DB::transaction(function () use ($record, $numbers) {
                $current = DB::table('notarial_registers')->where('id', $record->id)->lockForUpdate()->first();
                if ($current->tracking_code !== null) {
                    return;
                }
                do {
                    $code = $numbers->next($record->kind, $record->created_at);
                    $used = DB::table('notarial_registers')->where('tracking_code', $code)->exists();
                    foreach (['badan_hukum', 'non_badan_hukum', 'ppat'] as $table) {
                        $used = $used || DB::table($table)->where('trackingCode', $code)->exists();
                    }
                } while ($used);
                DB::table('notarial_registers')->where('id', $record->id)->update(['tracking_code' => $code]);
            }, 3);
        }
    }

    public function down(): void
    {
        Schema::table('notarial_registers', function (Blueprint $table) {
            $table->dropUnique(['tracking_code']);
            $table->dropColumn('tracking_code');
        });
    }
};
