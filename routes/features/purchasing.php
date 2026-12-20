<?php

use App\Http\Controllers\PurchaseController;
use Illuminate\Support\Facades\Route;

Route::get('/purchasing', [PurchaseController::class, 'index'])->name('purchasing.index');

Route::post('/purchasing/suppliers', [PurchaseController::class, 'storeSupplier'])->name('purchasing.suppliers.store');
Route::put('/purchasing/suppliers/{supplier}', [PurchaseController::class, 'updateSupplier'])->name('purchasing.suppliers.update');

Route::post('/purchasing/orders', [PurchaseController::class, 'storeOrder'])->name('purchasing.orders.store');
Route::put('/purchasing/orders/{purchaseOrder}', [PurchaseController::class, 'updateOrder'])->name('purchasing.orders.update');
Route::post('/purchasing/orders/{purchaseOrder}/submit', [PurchaseController::class, 'submitOrder'])->name('purchasing.orders.submit');
Route::post('/purchasing/orders/{purchaseOrder}/cancel', [PurchaseController::class, 'cancelOrder'])->name('purchasing.orders.cancel');
Route::post('/purchasing/orders/{purchaseOrder}/receive', [PurchaseController::class, 'receiveOrder'])->name('purchasing.orders.receive');

Route::post('/purchasing/requirements', [PurchaseController::class, 'storeRequirement'])->name('purchasing.requirements.store');
Route::delete('/purchasing/requirements/{requirement}', [PurchaseController::class, 'destroyRequirement'])->name('purchasing.requirements.destroy');
