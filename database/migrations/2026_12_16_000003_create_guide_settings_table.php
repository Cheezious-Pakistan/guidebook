<?php

use Cheezious\Guide\Support\UserColumn;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Settings changed on the guide's Settings screen (they override config/guide.php),
 * and the disk each picture was saved on, so pictures keep working after the
 * storage setting changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('guide_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key', 100)->unique();
            $table->text('value');
            $table->boolean('encrypted')->default(false);
            UserColumn::add($table, 'updated_by');
            $table->timestamps();
        });

        Schema::table('guide_media', function (Blueprint $table) {
            $table->string('disk', 100)->nullable()->after('path');
        });

        // Pictures so far were saved on the guide's disk as it is now
        DB::table('guide_media')->whereNull('disk')->update(['disk' => (string) (config('guide.storage.disk') ?: config('filesystems.default', 'local'))]);
    }

    public function down(): void
    {
        Schema::table('guide_media', function (Blueprint $table) {
            $table->dropColumn('disk');
        });

        Schema::dropIfExists('guide_settings');
    }
};
