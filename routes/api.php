<?php

use App\Http\Controllers\ApiEnrollmentController;
use App\Http\Controllers\EnrollmentWebhookController;
use Illuminate\Support\Facades\Route;

Route::post('/v1/enrollments', ApiEnrollmentController::class)
    ->middleware('throttle:120,1')
    ->name('api.enrollments.store');

Route::post('/v1/webhooks/enrollment/{key}', EnrollmentWebhookController::class)
    ->middleware('throttle:120,1')
    ->name('api.enrollment-webhooks.store');
