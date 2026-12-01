<?php

use App\Http\Controllers\ImportController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\NodeController;
use App\Http\Controllers\RoadmapController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

Route::post('locale', LocaleController::class)->name('locale.update');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');

    Route::resource('roadmaps', RoadmapController::class)->only(['index', 'create', 'store', 'show']);

    Route::get('imports/create', [ImportController::class, 'create'])->name('imports.create');
    Route::post('imports', [ImportController::class, 'store'])->name('imports.store');
    Route::get('imports/{import}', [ImportController::class, 'show'])->name('imports.show');
    Route::post('imports/{import}/commit', [ImportController::class, 'commit'])->name('imports.commit');

    Route::scopeBindings()->prefix('roadmaps/{roadmap}/nodes')->name('roadmaps.nodes.')->group(function () {
        Route::post('/', [NodeController::class, 'store'])->name('store');
        Route::post('bulk', [NodeController::class, 'bulk'])->name('bulk');
        Route::patch('{node}', [NodeController::class, 'update'])->name('update');
        Route::post('{node}/move', [NodeController::class, 'move'])->name('move');
        Route::post('{node}/reorder', [NodeController::class, 'reorder'])->name('reorder');
        Route::post('{node}/complete', [NodeController::class, 'complete'])->name('complete');
        Route::post('{node}/restore', [NodeController::class, 'restore'])->name('restore');
        Route::delete('{node}', [NodeController::class, 'destroy'])->name('destroy');
    });
});

require __DIR__.'/settings.php';
