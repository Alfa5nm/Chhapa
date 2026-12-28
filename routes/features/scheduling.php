<?php

use App\Http\Controllers\ScheduleController;
use Illuminate\Support\Facades\Route;

Route::get('/scheduling', [ScheduleController::class, 'index'])->name('scheduling.index');
Route::post('/scheduling/jobs', [ScheduleController::class, 'store'])->name('scheduling.jobs.store');
Route::patch('/scheduling/jobs/{job}/advance', [ScheduleController::class, 'advance'])->name('scheduling.jobs.advance');
Route::post('/scheduling/jobs/{job}/cancel', [ScheduleController::class, 'cancel'])->name('scheduling.jobs.cancel');
