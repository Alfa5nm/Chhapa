<?php

use App\Http\Controllers\ArtworkCheckController;
use App\Http\Controllers\ArtworkController;
use App\Http\Controllers\CatalogueController;
use App\Http\Controllers\DesignController;
use App\Http\Controllers\FeedbackController;
use App\Http\Controllers\PaletteController;
use App\Http\Controllers\ProofController;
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
Route::pattern('feedback', '[0-9]+');
Route::pattern('comment', '[0-9]+');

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

    // F24: Palette Generation & Application
    Route::get('/palettes', [PaletteController::class, 'index'])->name('palettes.index');
    Route::post('/palettes', [PaletteController::class, 'store'])->name('palettes.store');
    Route::post('/palettes/extract', [PaletteController::class, 'extract'])->name('palettes.extract');
    Route::put('/palettes/{palette}', [PaletteController::class, 'update'])->name('palettes.update');
    Route::delete('/palettes/{palette}', [PaletteController::class, 'destroy'])->name('palettes.destroy');
    Route::post('/palettes/{palette}/apply/{design}', [PaletteController::class, 'apply'])->name('palettes.apply');

    // F06: Prepress Preflight Checks
    Route::get('/orders/{order}/items/{orderItem}/preflight', [ArtworkCheckController::class, 'show'])->name('order-items.preflight.show');
    Route::post('/orders/{order}/items/{orderItem}/versions/{version}/preflight', [ArtworkCheckController::class, 'store'])->name('order-items.preflight.store');

    // F25: Version-Anchored Design Feedback
    Route::get('/orders/{order}/items/{orderItem}/feedback', [FeedbackController::class, 'index'])->name('order-items.feedback.index');
    Route::post('/orders/{order}/items/{orderItem}/versions/{version}/feedback', [FeedbackController::class, 'store'])->name('order-items.feedback.store');
    Route::post('/feedback/{feedback}/comments', [FeedbackController::class, 'reply'])->name('feedback.comments.store');
    Route::patch('/feedback/{feedback}/resolve', [FeedbackController::class, 'resolve'])->name('feedback.resolve');
    Route::patch('/feedback/{feedback}/reopen', [FeedbackController::class, 'reopen'])->name('feedback.reopen');
    Route::patch('/feedback-comments/{comment}', [FeedbackController::class, 'updateComment'])->name('feedback-comments.update');

    // F07: Version-Specific Proof Approval & Production Gate
    Route::get('/orders/{order}/items/{orderItem}/proof', [ProofController::class, 'show'])->name('order-items.proof.show');
    Route::post('/orders/{order}/items/{orderItem}/versions/{version}/proof/send', [ProofController::class, 'send'])->name('order-items.proof.send');
    Route::post('/orders/{order}/items/{orderItem}/versions/{version}/proof/decide', [ProofController::class, 'decide'])->name('order-items.proof.decide');
    Route::post('/orders/{order}/items/{orderItem}/release', [ProofController::class, 'release'])->name('order-items.release');
});
