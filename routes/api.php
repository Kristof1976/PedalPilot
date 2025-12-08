<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\RouteController;

Route::post('/plan', [RouteController::class, 'plan']);
Route::get('/geocode/reverse', [RouteController::class, 'reverseGeocode']);
Route::post('/export/gpx', [RouteController::class, 'exportGpx']);
