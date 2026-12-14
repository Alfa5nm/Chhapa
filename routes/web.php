<?php

use App\Http\Controllers\ArtworkController;
use App\Http\Controllers\CatalogueController;
use App\Http\Controllers\DesignController;
use App\Http\Controllers\PaletteController;
use App\Http\Controllers\MockupController;
use App\Http\Controllers\SessionController;
use App\Http\Controllers\WorkspaceController;
use Illuminate\Support\Facades\Route;

Route::get('/', [CatalogueController::class, 'index'])->name('catalogue.index');
Route::get('/catalogue/{id}', [CatalogueController::class, 'show'])->whereNumber('id')->name('catalogue.show');

Route::middleware('guest')->group(function () {
    Route::get('/login', [SessionController::class, 'create'])->name('login');
    Route::post('/login', [SessionController::class, 'store'])->middleware('throttle:10,1');
});

Route::pattern('product', '[0-9]+');
Route::pattern('design', '[0-9]+');
Route::pattern('asset', '[0-9]+');
Route::pattern('version', '[0-9]+');
Route::pattern('palette', '[0-9]+');
Route::pattern('order', '[0-9]+');
Route::pattern('orderItem', '[0-9]+');

Route::middleware(['auth', 'cache.headers:private;no_store'])->group(function () {
    Route::post('/logout', [SessionController::class, 'destroy'])->name('logout');
    Route::resource('workspace', WorkspaceController::class)
        ->parameters(['workspace' => 'product'])
        ->except('destroy');

    Route::get('/designs', [DesignController::class, 'index'])->name('designs.index');
    Route::post('/designs', [DesignController::class, 'store'])->name('designs.store');
    Route::get('/designs/{design}', [DesignController::class, 'show'])->name('designs.show');
    Route::put('/designs/{design}', [DesignController::class, 'update'])->name('designs.update');

    // F05: Artwork Version Management & Private Assets
    Route::get('/artwork', [ArtworkController::class, 'index'])->name('artwork.index');
    Route::get('/designs/{design}/artwork', [ArtworkController::class, 'projectHistory'])->name('designs.artwork.index');
    Route::post('/designs/{design}/assets', [ArtworkController::class, 'storeAsset'])->name('designs.assets.store');
    Route::post('/designs/{design}/versions', [ArtworkController::class, 'storeProjectVersion'])->name('designs.versions.store');
    Route::post('/assets', [ArtworkController::class, 'storeAsset'])->name('assets.store');
    Route::get('/assets/{asset}/download', [ArtworkController::class, 'downloadAsset'])->name('assets.download');
    Route::delete('/assets/{asset}', [ArtworkController::class, 'destroyAsset'])->name('assets.destroy');
    Route::get('/orders/{order}/items/{orderItem}/artwork', [ArtworkController::class, 'orderItemHistory'])->name('order-items.artwork.index');
    Route::post('/orders/{order}/items/{orderItem}/artwork', [ArtworkController::class, 'storeOrderItemVersion'])->name('order-items.artwork.store');
    Route::get('/artwork-versions/{version}/download', [ArtworkController::class, 'downloadVersion'])->name('artwork-versions.download');

    Route::get('/artwork-versions/{version}/mockup', [MockupController::class, 'show'])->name('mockups.show');
    Route::put('/artwork-versions/{version}/mockup', [MockupController::class, 'update'])->name('mockups.update');

    // F24: Palette Generation & Application
    Route::get('/palettes', [PaletteController::class, 'index'])->name('palettes.index');
    Route::post('/palettes', [PaletteController::class, 'store'])->name('palettes.store');
    Route::post('/palettes/extract', [PaletteController::class, 'extract'])->name('palettes.extract');
    Route::put('/palettes/{palette}', [PaletteController::class, 'update'])->name('palettes.update');
    Route::delete('/palettes/{palette}', [PaletteController::class, 'destroy'])->name('palettes.destroy');
    Route::post('/palettes/{palette}/apply/{design}', [PaletteController::class, 'apply'])->name('palettes.apply');
});
