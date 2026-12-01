<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('app_notifications')) {
            Schema::create('app_notifications', function (Blueprint $table) {
                $table->string('id', 64)->primary();
                $table->string('recipient', 191)->index();
                $table->string('type', 40);
                $table->string('title', 191);
                $table->text('body')->nullable();
                $table->string('url', 255)->nullable();
                $table->dateTime('readAt')->nullable();
                $table->dateTime('createdAt');
                $table->index(['recipient', 'readAt']);
            });
        }

        if (! Schema::hasTable('push_subscriptions')) {
            Schema::create('push_subscriptions', function (Blueprint $table) {
                $table->string('id', 64)->primary();
                $table->string('recipient', 191)->index();
                $table->string('endpointHash', 64)->unique();
                $table->text('endpoint');
                $table->string('p256dh', 255);
                $table->string('auth', 255);
                $table->dateTime('createdAt');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('push_subscriptions');
        Schema::dropIfExists('app_notifications');
    }
};
