<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('trash_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('source_table', 80);
            $table->string('source_id');
            $table->string('category', 80);
            $table->string('label');
            $table->string('return_url');
            $table->string('deleted_by')->nullable();
            $table->string('deleted_by_name');
            $table->longText('payload');
            $table->dateTime('deleted_at');
            $table->dateTime('expires_at')->index();
            $table->dateTime('purging_at')->nullable();
            $table->unique(['source_table', 'source_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trash_items');
    }
};
