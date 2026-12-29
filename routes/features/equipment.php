<?php

use App\Http\Controllers\MachineController;
use App\Http\Controllers\WorkflowController;
use Illuminate\Support\Facades\Route;

Route::middleware('can:manage-equipment')->group(function () {
    Route::get('workflows', [WorkflowController::class, 'index'])->name('workflows.index');
    Route::post('workflows/{workflow?}', [WorkflowController::class, 'save'])->name('workflows.save');
    Route::get('machines', [MachineController::class, 'index'])->name('machines.index');
    Route::get('machines/availability', [MachineController::class, 'availability'])->name('machines.availability');
    Route::post('machines', [MachineController::class, 'store'])->name('machines.store');
    Route::prefix('machines/{machine}')->middleware('can:manage-equipment,machine')->group(function () {
        Route::patch('/', [MachineController::class, 'status'])->name('machines.status');
        Route::post('capabilities', [MachineController::class, 'capability'])->name('machines.capability');
        Route::patch('maintenance/{window}', [MachineController::class, 'maintenance'])->name('machines.reschedule');
        Route::delete('maintenance/{window}', [MachineController::class, 'cancel'])->name('machines.cancel');
        Route::post('maintenance', [MachineController::class, 'maintenance'])->name('machines.maintenance');
    });
});
