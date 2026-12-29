<?php

use App\Http\Controllers\ChangeRequestController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OrderController;
use Illuminate\Support\Facades\Route;

Route::get('/orders', [OrderController::class, 'index'])->name('orders.index');
Route::get('/orders/create', [OrderController::class, 'create'])->name('orders.create');
Route::post('/orders', [OrderController::class, 'store'])->name('orders.store');
Route::get('/orders/{order}', [OrderController::class, 'show'])->name('orders.show');

Route::get('/orders/{order}/changes', [ChangeRequestController::class, 'index'])->name('orders.changes.index');
Route::post('/orders/{order}/changes', [ChangeRequestController::class, 'store'])->name('orders.changes.store');

Route::get('/order-changes', [ChangeRequestController::class, 'queue'])->name('order-changes.index');
Route::post('/order-changes/{orderChange}/decide', [ChangeRequestController::class, 'decide'])->name('order-changes.decide');

Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead'])->name('notifications.read-all');
Route::post('/notifications/{notification}/read', [NotificationController::class, 'markRead'])->name('notifications.read');
