<?php

use App\Http\Controllers\Api\VehiclesController;
use Illuminate\Support\Facades\Route;

Route::get('/vehicles', [VehiclesController::class, 'index']);

