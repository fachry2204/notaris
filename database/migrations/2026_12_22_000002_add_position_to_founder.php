<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Urutan pendiri/pihak terkait sesuai susunan yang diatur pengguna.
        Schema::table('founder', function (Blueprint $table) {
            $table->unsignedSmallInteger('position_order')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('founder', function (Blueprint $table) {
            $table->dropColumn('position_order');
        });
    }
};
