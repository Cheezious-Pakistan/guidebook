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

        // Shaped like HRMS: modules in a tree, plus a required column the guide does not know
        Schema::create('tree_modules', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->string('name')->unique();
            $table->string('slug')->unique();
            $table->string('display_name');
            $table->string('description')->nullable();
            $table->string('icon')->nullable();
            $table->boolean('is_enabled')->default(true);
            $table->integer('sort_order')->default(1);
            $table->timestamps();
        });

        // A strict activity log: short required columns
        Schema::create('strict_logs', function (Blueprint $table) {
            $table->id();
            $table->string('action');
            $table->string('model');
            $table->unsignedBigInteger('model_id');
            $table->string('label');
            $table->string('message');
            $table->string('severity');
            $table->timestamps();
        });

        (include __DIR__.'/../../../vendor/spatie/laravel-permission/database/migrations/create_permission_tables.php.stub')->up();

        Schema::table('roles', fn (Blueprint $table) => $table->boolean('is_admin')->default(false));
        Schema::table('permissions', fn (Blueprint $table) => $table->unsignedBigInteger('module_id')->nullable());
    }
};
