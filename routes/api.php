<?php

use App\Http\Controllers\ApiEnrollmentController;
use Illuminate\Support\Facades\Route;

Route::post('/v1/enrollments', ApiEnrollmentController::class)
    ->middleware('throttle:120,1')
    ->name('api.enrollments.store');
