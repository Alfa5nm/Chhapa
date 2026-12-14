<?php

use App\Http\Controllers\MockupController;
use Illuminate\Support\Facades\Route;

Route::get('/artwork-versions/{version}/mockup', [MockupController::class, 'show'])->name('mockups.show');
Route::put('/artwork-versions/{version}/mockup', [MockupController::class, 'update'])->name('mockups.update');
