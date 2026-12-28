<?php

use App\Http\Controllers\FulfillmentController;
use App\Http\Controllers\InvoiceController;
use Illuminate\Support\Facades\Route;

Route::get('/dispatch', [FulfillmentController::class, 'index'])
    ->can('access-dispatch')->name('dispatch.index');

Route::prefix('orders/{order}')->group(function () {
    Route::get('fulfillments', [FulfillmentController::class, 'show'])
        ->can('view-handover', 'order')->name('fulfillments.show');
    Route::post('fulfillments', [FulfillmentController::class, 'store'])
        ->can('confirm-handover', 'order')->name('fulfillments.store');
    Route::get('fulfillments/{line}/proof', [FulfillmentController::class, 'download'])
        ->can('view-handover', 'order')->name('fulfillments.proof');

    Route::get('invoice', [InvoiceController::class, 'show'])
        ->can('view-invoice', 'order')->name('invoices.show');
    Route::post('invoice', [InvoiceController::class, 'store'])
        ->can('issue-invoice', 'order')->name('invoices.store');
    Route::post('invoice/adjustments', [InvoiceController::class, 'adjust'])
        ->can('issue-invoice', 'order')->name('invoices.adjust');
});
