<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Terjemahan teks bebas pada dokumen cetak (judul, deskripsi item, catatan, syarat). Kuncinya adalah teks sumber,
        // sehingga satu terjemahan dipakai ulang oleh semua dokumen yang memuat teks yang sama.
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
