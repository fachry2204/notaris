<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notarial_registers', function (Blueprint $table) {
            $table->string('work_type')->nullable();
            $table->string('applicant_name', 191)->nullable();
            $table->text('notes')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('notarial_registers', fn (Blueprint $table) => $table->dropColumn(['work_type', 'applicant_name', 'notes']));
    }
};
