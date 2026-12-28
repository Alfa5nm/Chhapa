<?php

use App\Http\Controllers\InventoryController;
use App\Http\Controllers\ReservationController;
use Illuminate\Support\Facades\Route;

Route::get('/inventory', [InventoryController::class, 'index'])->name('inventory.index');
Route::post('/inventory/materials', [InventoryController::class, 'storeMaterial'])->name('inventory.materials.store');
Route::post('/inventory/movements', [InventoryController::class, 'storeMovement'])->name('inventory.movements.store');

Route::get('/reservations', [ReservationController::class, 'index'])->name('reservations.index');
Route::post('/reservations', [ReservationController::class, 'store'])->name('reservations.store');
Route::post('/reservations/{reservation}/release', [ReservationController::class, 'release'])->name('reservations.release');
