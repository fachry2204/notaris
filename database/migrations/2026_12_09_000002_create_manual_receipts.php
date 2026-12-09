<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Tanda terima manual: tidak terkait Data Berkas maupun client.
        if (! Schema::hasTable('manual_receipts')) {
            Schema::create('manual_receipts', function (Blueprint $table) {
                $table->id();
                $table->string('receipt_number', 30)->unique();
                $table->date('receipt_date');
                $table->string('submitter', 191);
                $table->string('receiver', 191);
                $table->text('description')->nullable();
                $table->string('created_by', 191)->nullable();
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('manual_receipt_items')) {
            Schema::create('manual_receipt_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('manual_receipt_id')->constrained('manual_receipts')->cascadeOnDelete();
                $table->string('name', 191);
                $table->string('file_path', 255)->nullable();
                $table->string('file_name', 255)->nullable();
                $table->unsignedSmallInteger('sort')->default(0);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('manual_receipt_items');
        Schema::dropIfExists('manual_receipts');
    }
};
