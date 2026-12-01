<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Tabel dari rancangan terjemahan yang sudah ditinggalkan (terjemahan kini tidak disimpan di server).
        // Dihapus hanya bila kosong, agar tidak ada data yang hilang bila ternyata sempat terisi.
        if (Schema::hasTable('document_translations') && DB::table('document_translations')->count() === 0) {
            Schema::drop('document_translations');
        }
    }

    public function down(): void
    {
        // Tidak ada yang perlu dipulihkan: tabel ini tidak dipakai lagi.
    }
};
