<?php

use App\Http\Controllers\PaletteController;
use Illuminate\Support\Facades\Route;

Route::get('/palettes', [PaletteController::class, 'index'])->name('palettes.index');
Route::post('/palettes', [PaletteController::class, 'store'])->name('palettes.store');
Route::post('/palettes/extract', [PaletteController::class, 'extract'])->name('palettes.extract');
Route::put('/palettes/{palette}', [PaletteController::class, 'update'])->name('palettes.update');
Route::delete('/palettes/{palette}', [PaletteController::class, 'destroy'])->name('palettes.destroy');
Route::post('/palettes/{palette}/apply/{design}', [PaletteController::class, 'apply'])->name('palettes.apply');
