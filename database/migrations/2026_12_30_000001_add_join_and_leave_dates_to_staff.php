<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('staff', function (Blueprint $table) {
            $table->date('join_date')->nullable(); // tanggal masuk pegawai
            $table->date('leave_date')->nullable(); // tanggal keluar pegawai
        });
        DB::table('staff')->whereNull('join_date')->update(['join_date' => DB::raw('DATE(createdAt)')]); // pegawai lama: pakai tanggal data dibuat
    }

    public function down(): void
    {
        Schema::table('staff', fn (Blueprint $table) => $table->dropColumn(['join_date', 'leave_date']));
    }
};
