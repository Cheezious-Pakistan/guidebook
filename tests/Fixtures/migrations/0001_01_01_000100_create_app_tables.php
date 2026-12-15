<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tables a Cheezious app has before the guide arrives.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('modules', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->timestamps();
        });

        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->string('action');
            $table->string('model');
            $table->unsignedBigInteger('model_id')->nullable();
            $table->string('label')->nullable();
            $table->text('message');
            $table->json('old_data')->nullable();
            $table->json('new_data')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();
        });

        (include __DIR__.'/../../../vendor/spatie/laravel-permission/database/migrations/create_permission_tables.php.stub')->up();

        Schema::table('roles', fn (Blueprint $table) => $table->boolean('is_admin')->default(false));
        Schema::table('permissions', fn (Blueprint $table) => $table->unsignedBigInteger('module_id')->nullable());
    }
};
