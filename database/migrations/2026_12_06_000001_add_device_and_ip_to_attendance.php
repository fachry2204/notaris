<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Jenis perangkat (Desktop/Mobile/Tablet) dan IP saat absen masuk dan pulang. Data lama tetap kosong.
        Schema::table('attendance', function (Blueprint $table) {
            if (! Schema::hasColumn('attendance', 'checkInDevice')) $table->string('checkInDevice', 20)->nullable();
            if (! Schema::hasColumn('attendance', 'checkInIp')) $table->string('checkInIp', 45)->nullable();
            if (! Schema::hasColumn('attendance', 'checkOutDevice')) $table->string('checkOutDevice', 20)->nullable();
            if (! Schema::hasColumn('attendance', 'checkOutIp')) $table->string('checkOutIp', 45)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('attendance', function (Blueprint $table) {
            foreach (['checkInDevice', 'checkInIp', 'checkOutDevice', 'checkOutIp'] as $column) {
                if (Schema::hasColumn('attendance', $column)) $table->dropColumn($column);
            }
        });
    }
};
