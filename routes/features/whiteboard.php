<?php

use App\Http\Controllers\DesignController;
use Illuminate\Support\Facades\Route;

Route::get('/designs', [DesignController::class, 'index'])->name('designs.index');
Route::post('/designs', [DesignController::class, 'store'])->name('designs.store');
Route::get('/designs/{design}', [DesignController::class, 'show'])->name('designs.show');
Route::put('/designs/{design}', [DesignController::class, 'update'])->name('designs.update');
