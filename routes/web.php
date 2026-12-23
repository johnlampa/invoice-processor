<?php

use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\InvoiceReviewController;
use App\Http\Controllers\SessionController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/invoices');

Route::middleware('guest')->group(function () {
    Route::get('/login', [SessionController::class, 'create'])->name('login');
    Route::post('/login', [SessionController::class, 'store'])->middleware('throttle:login');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [SessionController::class, 'destroy'])->name('logout');

    Route::get('/invoices', [InvoiceController::class, 'index'])->name('invoices.index');
    Route::post('/invoices', [InvoiceController::class, 'store'])->name('invoices.store');
    Route::get('/invoices/{invoice}', [InvoiceController::class, 'show'])->name('invoices.show');
    Route::get('/invoices/{invoice}/file', [InvoiceController::class, 'file'])->name('invoices.file');
    Route::get('/invoices/{invoice}/preview', [InvoiceController::class, 'preview'])->name('invoices.preview');
    Route::post('/invoices/{invoice}/retry', [InvoiceController::class, 'retry'])->name('invoices.retry');

    Route::post('/invoices/{invoice}/approve', [InvoiceReviewController::class, 'approve'])->name('invoices.approve');
    Route::post('/invoices/{invoice}/reject', [InvoiceReviewController::class, 'reject'])->name('invoices.reject');
    Route::post('/invoices/{invoice}/correct', [InvoiceReviewController::class, 'correct'])->name('invoices.correct');
    Route::post('/invoices/{invoice}/confirm-bank', [InvoiceReviewController::class, 'confirmBank'])->name('invoices.confirm-bank');
});
