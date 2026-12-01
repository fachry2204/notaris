<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Pegawai baru (password awal user1234) atau yang passwordnya direset wajib menggantinya saat login pertama.
        // Akun yang sudah ada tidak terpengaruh (nilai awal false).
        if (! Schema::hasColumn('user', 'must_change_password')) {
            Schema::table('user', function (Blueprint $table) {
                $table->boolean('must_change_password')->default(false);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('user', 'must_change_password')) {
            Schema::table('user', function (Blueprint $table) {
                $table->dropColumn('must_change_password');
            });
        }
    }
};
