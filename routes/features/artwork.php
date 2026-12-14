<?php

use App\Http\Controllers\ArtworkController;
use Illuminate\Support\Facades\Route;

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
