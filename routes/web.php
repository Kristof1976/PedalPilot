<?php

use App\Http\Controllers\RouteController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', fn() => Inertia::render('welcome'))->name('welcome');

Route::get('/dashboard', fn() => Inertia::render('dashboard'))->name('dashboard');

Route::get('/planner', fn() => Inertia::render('plannerPage'))->name('planner');

// API Routes
Route::post('/api/plan', [RouteController::class, 'plan'])->name('api.plan');