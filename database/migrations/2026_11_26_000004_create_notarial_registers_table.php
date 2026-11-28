<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notarial_registers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('kind', 40)->index();
            $table->string('letter_number', 191);
            $table->date('letter_date')->nullable();
            $table->date('registration_date')->nullable()->index();
            $table->text('letter_nature')->nullable();
            $table->json('appearing_parties')->nullable();
            $table->date('record_date')->nullable();
            $table->json('decedent_names')->nullable();
            $table->string('death_place')->nullable();
            $table->date('death_date')->nullable();
            $table->date('death_certificate_date')->nullable();
            $table->string('death_certificate_number', 191)->nullable();
            $table->boolean('has_will')->nullable();
            $table->string('created_by')->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notarial_registers');
    }
};
