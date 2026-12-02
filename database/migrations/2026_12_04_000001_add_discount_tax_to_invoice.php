<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Rincian total invoice (subtotal, diskon, pajak) seperti pada quotation; `amount` tetap total akhir.
        // Invoice lama tidak diubah: subtotal kosong berarti total hanya berasal dari jumlah item.
        Schema::table('invoice', function (Blueprint $table) {
            if (! Schema::hasColumn('invoice', 'subtotal')) $table->decimal('subtotal', 15, 2)->nullable();
            if (! Schema::hasColumn('invoice', 'discount')) $table->decimal('discount', 15, 2)->default(0);
            if (! Schema::hasColumn('invoice', 'taxPercent')) $table->decimal('taxPercent', 5, 2)->default(0);
            if (! Schema::hasColumn('invoice', 'taxAmount')) $table->decimal('taxAmount', 15, 2)->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('invoice', function (Blueprint $table) {
            foreach (['subtotal', 'discount', 'taxPercent', 'taxAmount'] as $column) {
                if (Schema::hasColumn('invoice', $column)) $table->dropColumn($column);
            }
        });
    }
};
