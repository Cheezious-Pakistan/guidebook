<?php

use Cheezious\Guide\Support\UserColumn;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('guide_chapters', function (Blueprint $table) {
            $table->id();
            $table->string('title', 150);
            $table->string('slug', 160);
            $table->string('description', 255)->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            UserColumn::add($table, 'created_by');
            $table->softDeletes();
            $table->timestamps();

            $table->index(['is_active', 'sort_order']);
        });

        Schema::create('guide_pages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('guide_chapter_id')->constrained('guide_chapters')->cascadeOnDelete();
            $table->string('title', 150);
            $table->string('slug', 160);
            $table->string('summary', 255)->nullable();
            $table->json('blocks')->nullable();
            $table->json('visible_to')->nullable();
            $table->boolean('is_public')->default(false)->index();
            $table->text('search_text')->nullable();
            $table->json('draft')->nullable();
            $table->timestamp('draft_updated_at')->nullable();
            UserColumn::add($table, 'draft_updated_by');
            $table->string('status', 20)->default('draft');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamp('published_at')->nullable();
            UserColumn::add($table, 'created_by');
            UserColumn::add($table, 'updated_by');
            $table->softDeletes();
            $table->timestamps();

            $table->index(['guide_chapter_id', 'status', 'sort_order']);
        });

        Schema::create('guide_page_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('guide_page_id')->constrained('guide_pages')->cascadeOnDelete();
            $table->string('title', 150);
            $table->string('summary', 255)->nullable();
            $table->json('visible_to')->nullable();
            $table->boolean('is_public')->default(false);
            $table->json('blocks')->nullable();
            UserColumn::add($table, 'published_by');
            $table->timestamps();

            $table->index(['guide_page_id', 'created_at']);
        });

        Schema::create('guide_media', function (Blueprint $table) {
            $table->id();
            $table->string('key', 26)->unique();
            $table->string('path');
            $table->string('original_name', 255);
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('size');
            $table->unsignedInteger('width');
            $table->unsignedInteger('height');
            UserColumn::add($table, 'uploaded_by');
            $table->timestamps();
        });

        // Addresses must be unique only among chapters and pages that are not deleted.
        // Databases without partial indexes rely on the uniqueness check in the app.
        if (in_array(DB::getDriverName(), ['pgsql', 'sqlite'], true)) {
            // Through the grammar, so an app's table prefix applies
            $grammar = DB::getQueryGrammar();
            $prefix = DB::getTablePrefix();
            DB::statement("CREATE UNIQUE INDEX {$prefix}guide_chapters_slug_unique ON {$grammar->wrapTable('guide_chapters')} (slug) WHERE deleted_at IS NULL");
            DB::statement("CREATE UNIQUE INDEX {$prefix}guide_pages_chapter_slug_unique ON {$grammar->wrapTable('guide_pages')} (guide_chapter_id, slug) WHERE deleted_at IS NULL");
        } else {
            Schema::table('guide_chapters', fn (Blueprint $table) => $table->index('slug'));
            Schema::table('guide_pages', fn (Blueprint $table) => $table->index(['guide_chapter_id', 'slug']));
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('guide_media');
        Schema::dropIfExists('guide_page_revisions');
        Schema::dropIfExists('guide_pages');
        Schema::dropIfExists('guide_chapters');
    }
};
