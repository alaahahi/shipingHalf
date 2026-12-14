<?php

use App\Http\Controllers\Api\VehiclesController;
use App\Http\Controllers\Api\ReleaseApprovalsController;
use Illuminate\Support\Facades\Route;

Route::middleware(\App\Http\Middleware\ApiTokenMiddleware::class)->group(function () {
    Route::get('/vehicles', [VehiclesController::class, 'index']);
    Route::get('/vehicles/release-approvals', [ReleaseApprovalsController::class, 'index']);
});

