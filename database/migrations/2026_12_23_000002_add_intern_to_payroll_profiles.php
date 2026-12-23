<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('payroll_profiles', function (Blueprint $table) {
            $table->boolean('is_intern')->default(false);
            $table->unsignedBigInteger('meal_allowance')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('payroll_profiles', fn (Blueprint $table) => $table->dropColumn(['is_intern', 'meal_allowance']));
    }
};
