<?php

use App\Http\Controllers\Api\InvoiceUploadController;
use App\Http\Controllers\Api\SummaryController;
use App\Http\Controllers\Api\WorkflowErrorController;
use App\Http\Middleware\VerifyApiToken;
use Illuminate\Support\Facades\Route;

Route::middleware(['throttle:api', VerifyApiToken::class])->group(function () {
    Route::post('/invoices', InvoiceUploadController::class);
    Route::get('/summary', SummaryController::class);
    Route::post('/workflow-errors', WorkflowErrorController::class);
});
