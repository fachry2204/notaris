<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Pembatalan invoice: alasan, pinalti, dan jumlah yang dikembalikan ke client. Data lama tetap kosong/nol.
        Schema::table('invoice', function (Blueprint $table) {
            if (! Schema::hasColumn('invoice', 'cancelledAt')) $table->dateTime('cancelledAt')->nullable();
            if (! Schema::hasColumn('invoice', 'cancelReason')) $table->text('cancelReason')->nullable();
            if (! Schema::hasColumn('invoice', 'penaltyAmount')) $table->decimal('penaltyAmount', 15, 2)->default(0);
            if (! Schema::hasColumn('invoice', 'refundAmount')) $table->decimal('refundAmount', 15, 2)->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('invoice', function (Blueprint $table) {
            foreach (['cancelledAt', 'cancelReason', 'penaltyAmount', 'refundAmount'] as $column) {
                if (Schema::hasColumn('invoice', $column)) $table->dropColumn($column);
            }
        });
    }
};
