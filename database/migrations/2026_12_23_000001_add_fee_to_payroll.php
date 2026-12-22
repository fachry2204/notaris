<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payroll_items', function (Blueprint $table) {
            $table->unsignedBigInteger('fee_total')->default(0);
            $table->json('fee_details')->nullable();
        });
        Schema::table('job_employee_task', function (Blueprint $table) {
            $table->unsignedBigInteger('payroll_item_id')->nullable()->index();
        });
        Schema::table('expense', function (Blueprint $table) {
            $table->unsignedBigInteger('payrollItemId')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('expense', fn (Blueprint $table) => $table->dropColumn('payrollItemId'));
        Schema::table('job_employee_task', fn (Blueprint $table) => $table->dropColumn('payroll_item_id'));
        Schema::table('payroll_items', fn (Blueprint $table) => $table->dropColumn(['fee_total', 'fee_details']));
    }
};
