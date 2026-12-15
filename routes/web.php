<?php

use Cheezious\Guide\Http\Controllers\AssetController;
use Cheezious\Guide\Http\Controllers\GuideController;
use Cheezious\Guide\Http\Controllers\GuideManageController;
use Cheezious\Guide\Http\Controllers\GuideMediaController;
use Cheezious\Guide\Http\Controllers\GuidePageEditorController;
use Cheezious\Guide\Http\Middleware\KeepGuideOutOfSearchEngines;
use Illuminate\Support\Facades\Route;

$path = trim((string) config('guide.path', 'guide'), '/');

// Browser files: public, cached by content hash
Route::get("{$path}/assets/{file}", AssetController::class)->where('file', '[A-Za-z0-9._-]+')->name('guide.assets');

// Writing (registered before the reader's {chapter}/{page})
Route::middleware((array) config('guide.auth_middleware', ['web', 'auth']))->prefix($path)->group(function () {
    Route::get('manage', [GuideManageController::class, 'index'])->name('guide.manage');
    Route::post('manage/chapters', [GuideManageController::class, 'storeChapter'])->name('guide.chapters.store');
    Route::put('manage/chapters/{chapter}', [GuideManageController::class, 'updateChapter'])->name('guide.chapters.update');
    Route::delete('manage/chapters/{chapter}', [GuideManageController::class, 'destroyChapter'])->name('guide.chapters.destroy');
    Route::post('manage/chapters/{chapter}/toggle-status', [GuideManageController::class, 'toggleChapter'])->name('guide.chapters.toggle-status');
    Route::post('manage/order', [GuideManageController::class, 'reorder'])->name('guide.order');
    Route::post('manage/pages', [GuideManageController::class, 'storePage'])->name('guide.pages.store');
    Route::delete('manage/pages/{page}', [GuideManageController::class, 'destroyPage'])->name('guide.pages.destroy');
    Route::get('manage/pages/{page}/edit', [GuidePageEditorController::class, 'edit'])->name('guide.pages.edit');
    Route::put('manage/pages/{page}/draft', [GuidePageEditorController::class, 'saveDraft'])->name('guide.pages.draft');
    Route::post('manage/pages/{page}/publish', [GuidePageEditorController::class, 'publish'])->name('guide.pages.publish');
    Route::post('manage/pages/{page}/unpublish', [GuidePageEditorController::class, 'unpublish'])->name('guide.pages.unpublish');
    Route::get('manage/pages/{page}/revisions', [GuidePageEditorController::class, 'revisions'])->name('guide.pages.revisions');
    Route::post('manage/pages/{page}/revisions/{revision}/restore', [GuidePageEditorController::class, 'restore'])->name('guide.pages.restore')->scopeBindings();
    Route::get('manage/pages/{page}/preview', [GuidePageEditorController::class, 'preview'])->name('guide.pages.preview');
    Route::post('manage/media', [GuideMediaController::class, 'store'])->name('guide.media.store');
});

// Reading: public pages are open to visitors; everything else needs the guide permission
Route::middleware([...(array) config('guide.middleware', ['web']), 'throttle:guide', KeepGuideOutOfSearchEngines::class])->prefix($path)->group(function () {
    Route::get('/', [GuideController::class, 'index'])->name('guide.index');
    Route::get('search', [GuideController::class, 'search'])->name('guide.search');
    Route::get('media/{media}', [GuideMediaController::class, 'show'])->name('guide.media');
    Route::get('{chapter}/{page}', [GuideController::class, 'show'])->name('guide.show');
});
