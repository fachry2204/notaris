<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('payroll_profiles', fn (Blueprint $table) => $table->unsignedBigInteger('overtime_rate')->nullable());
        Schema::table('payroll_items', fn (Blueprint $table) => $table->unsignedBigInteger('overtime_pay')->default(0));
    }

    public function down(): void
    {
        Schema::table('payroll_items', fn (Blueprint $table) => $table->dropColumn('overtime_pay'));
        Schema::table('payroll_profiles', fn (Blueprint $table) => $table->dropColumn('overtime_rate'));
    }
};
