<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('holidays', function (Blueprint $table) {
            $table->id();
            $table->date('date')->unique();
            $table->string('name', 200);
            $table->string('type', 20)->default('national'); // national | joint (cuti bersama)
            $table->string('source', 10)->default('auto'); // auto = sinkron pemerintah, manual = diinput admin
            $table->timestamps();
        });
        Schema::table('payroll_profiles', fn (Blueprint $table) => $table->unsignedBigInteger('absence_deduction')->nullable());
        Schema::table('payroll_items', function (Blueprint $table) {
            $table->unsignedBigInteger('absent_deduction')->default(0);
            $table->json('absent_details')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('payroll_items', fn (Blueprint $table) => $table->dropColumn(['absent_deduction', 'absent_details']));
        Schema::table('payroll_profiles', fn (Blueprint $table) => $table->dropColumn('absence_deduction'));
        Schema::dropIfExists('holidays');
    }
};
