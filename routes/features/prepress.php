<?php

use App\Http\Controllers\ArtworkCheckController;
use App\Http\Controllers\FeedbackController;
use App\Http\Controllers\ProofController;
use Illuminate\Support\Facades\Route;

// F06: Prepress Preflight Checks
Route::get('/orders/{order}/items/{orderItem}/preflight', [ArtworkCheckController::class, 'show'])->name('order-items.preflight.show');
Route::post('/orders/{order}/items/{orderItem}/versions/{version}/preflight', [ArtworkCheckController::class, 'store'])->name('order-items.preflight.store');

// F25: Version-Anchored Design Feedback
Route::get('/orders/{order}/items/{orderItem}/feedback', [FeedbackController::class, 'index'])->name('order-items.feedback.index');
Route::post('/orders/{order}/items/{orderItem}/versions/{version}/feedback', [FeedbackController::class, 'store'])->name('order-items.feedback.store');
Route::post('/feedback/{feedback}/comments', [FeedbackController::class, 'reply'])->name('feedback.comments.store');
Route::patch('/feedback/{feedback}/resolve', [FeedbackController::class, 'resolve'])->name('feedback.resolve');
Route::patch('/feedback/{feedback}/reopen', [FeedbackController::class, 'reopen'])->name('feedback.reopen');
Route::patch('/feedback-comments/{comment}', [FeedbackController::class, 'updateComment'])->name('feedback-comments.update');

// F07: Version-Specific Proof Approval & Production Gate
Route::get('/orders/{order}/items/{orderItem}/proof', [ProofController::class, 'show'])->name('order-items.proof.show');
Route::post('/orders/{order}/items/{orderItem}/versions/{version}/proof/send', [ProofController::class, 'send'])->name('order-items.proof.send');
Route::post('/orders/{order}/items/{orderItem}/versions/{version}/proof/decide', [ProofController::class, 'decide'])->name('order-items.proof.decide');
Route::post('/orders/{order}/items/{orderItem}/release', [ProofController::class, 'release'])->name('order-items.release');
