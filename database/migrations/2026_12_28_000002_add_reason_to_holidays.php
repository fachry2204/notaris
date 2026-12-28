<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('holidays', function (Blueprint $table) {
            $table->text('reason')->nullable(); // alasan admin saat tanggal diubah jadi Masuk/Libur
            $table->string('original_type', 20)->nullable(); // jenis libur semula bila tanggal merah diubah jadi Masuk
        });
    }

    public function down(): void
    {
        Schema::table('holidays', fn (Blueprint $table) => $table->dropColumn(['reason', 'original_type']));
    }
};
