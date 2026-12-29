<?php

use App\Http\Controllers\CatalogueController;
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
Route::pattern('job', '[0-9]+');
Route::pattern('qualityCheck', '[0-9]+');
Route::pattern('material', '[0-9]+');
Route::pattern('reservation', '[0-9]+');
Route::pattern('supplier', '[0-9]+');
Route::pattern('purchaseOrder', '[0-9]+');
Route::pattern('requirement', '[0-9]+');
Route::pattern('orderChange', '[0-9]+');
Route::pattern('invoice', '[0-9]+');
Route::pattern('payment', '[0-9]+');

Route::middleware(['auth', 'cache.headers:private;no_store'])->group(function () {
    Route::post('/logout', [SessionController::class, 'destroy'])->name('logout');
    Route::patch('workspace/{product}/status', [WorkspaceController::class, 'status'])->name('workspace.status');
    Route::resource('workspace', WorkspaceController::class)
        ->parameters(['workspace' => 'product'])
        ->except('destroy');

    require __DIR__.'/features/equipment.php';
    require __DIR__.'/features/fulfillment_invoicing.php';
    require __DIR__.'/features/whiteboard.php';
    require __DIR__.'/features/artwork.php';
    require __DIR__.'/features/mockup.php';
    require __DIR__.'/features/palettes.php';
    require __DIR__.'/features/prepress.php';
    require __DIR__.'/features/inventory.php';
    require __DIR__.'/features/scheduling.php';
    require __DIR__.'/features/production.php';
    require __DIR__.'/features/purchasing.php';
    require __DIR__.'/features/orders.php';
    require __DIR__.'/features/finance_reports.php';
});
