<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('admin', 'deletePinHash')) {
            Schema::table('admin', fn (Blueprint $table) => $table->string('deletePinHash')->nullable());
        }
        Schema::table('user', function (Blueprint $table) {
            if (! Schema::hasColumn('user', 'deletePinHash')) $table->string('deletePinHash')->nullable();
            if (! Schema::hasColumn('user', 'canApproveDelete')) $table->boolean('canApproveDelete')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('admin', fn (Blueprint $table) => $table->dropColumn('deletePinHash'));
        Schema::table('user', fn (Blueprint $table) => $table->dropColumn(['deletePinHash', 'canApproveDelete']));
    }
};
