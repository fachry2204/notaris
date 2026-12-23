<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Persen pajak boleh sampai 4 angka di belakang koma (misalnya 7,5555). */
return new class extends Migration {
    public function up(): void
    {
        foreach (['invoice', 'quotation'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->decimal('taxPercent', 7, 4)->default(0)->change());
        }
    }

    public function down(): void
    {
        foreach (['invoice', 'quotation'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->decimal('taxPercent', 5, 2)->default(0)->change());
        }
    }
};
