<?php

use App\Http\Controllers\Api\VehiclesController;
use Illuminate\Support\Facades\Route;

Route::middleware('api.token')->group(function () {
    Route::get('/vehicles', [VehiclesController::class, 'index']);
});
