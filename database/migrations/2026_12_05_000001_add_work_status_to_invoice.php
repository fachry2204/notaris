<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Status pengerjaan terpisah dari status pembayaran. Invoice yang sudah ada otomatis berstatus On Progress.
        if (! Schema::hasColumn('invoice', 'workStatus')) {
            Schema::table('invoice', function (Blueprint $table) {
                $table->string('workStatus', 30)->default('On Progress');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('invoice', 'workStatus')) {
            Schema::table('invoice', function (Blueprint $table) {
                $table->dropColumn('workStatus');
            });
        }
    }
};
