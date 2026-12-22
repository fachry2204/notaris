<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Pajak pembayaran invoice dicatat sebagai pengeluaran yang menempel pada catatan pembayarannya.
        Schema::table('expense', function (Blueprint $table) {
            $table->string('paymentId', 191)->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('expense', function (Blueprint $table) {
            $table->dropColumn('paymentId');
        });
    }
};
