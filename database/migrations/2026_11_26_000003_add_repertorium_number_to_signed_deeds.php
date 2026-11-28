<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('signed_deeds', function (Blueprint $table) {
            $table->string('repertorium_number', 191)->nullable()->after('signed_date');
        });
    }

    public function down(): void
    {
        Schema::table('signed_deeds', function (Blueprint $table) {
            $table->dropColumn('repertorium_number');
        });
    }
};
