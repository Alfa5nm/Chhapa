<?php

use App\Http\Controllers\ProductionController;
use App\Http\Controllers\QualityController;
use Illuminate\Support\Facades\Route;

Route::get('/production', [ProductionController::class, 'index'])->name('production.index');
Route::post('/production/jobs/{job}/progress', [ProductionController::class, 'recordProgress'])->name('production.progress.store');
Route::post('/production/jobs/{job}/consume', [ProductionController::class, 'consume'])->name('production.consume.store');

Route::get('/quality', [QualityController::class, 'index'])->name('quality.index');
Route::post('/quality/jobs/{job}/checks', [QualityController::class, 'store'])->name('quality.checks.store');
Route::post('/quality/checks/{qualityCheck}/waive', [QualityController::class, 'waive'])->name('quality.checks.waive');
