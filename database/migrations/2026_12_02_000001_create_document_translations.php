<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // TIDAK DIPAKAI LAGI: terjemahan English kini hanya berlaku sementara saat cetak/unduh dan tidak disimpan di server.
        // Tabel ini sudah sempat ter-deploy, jadi migrasinya dibiarkan; tabelnya kosong dan boleh dihapus manual bila perlu.
        Schema::create('document_translations', function (Blueprint $table) {
            $table->id();
            $table->char('source_hash', 64);
            $table->string('lang', 5);
            $table->longText('source_text');
            $table->longText('translated_text');
            $table->string('origin', 10)->default('ai'); // ai | manual
            $table->timestamps();
            $table->unique(['source_hash', 'lang']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_translations');
    }
};
