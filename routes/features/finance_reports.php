<?php

use App\Http\Controllers\PaymentController;
use App\Http\Controllers\ReportController;
use Illuminate\Support\Facades\Route;

// F19: Payment & Outstanding Balance Ledger
Route::get('/payments', [PaymentController::class, 'index'])
    ->can('view-payment-ledger')
    ->name('payments.index');
Route::get('/invoices/{invoice}/payments', [PaymentController::class, 'show'])
    ->can('view-invoice-payments', 'invoice')
    ->name('payments.show');
Route::post('/invoices/{invoice}/payments', [PaymentController::class, 'store'])
    ->can('record-payment', 'invoice')
    ->name('payments.store');

// F20: Operational Reports & Exceptions
Route::get('/reports', [ReportController::class, 'index'])
    ->can('view-business-reports')
    ->name('reports.index');
