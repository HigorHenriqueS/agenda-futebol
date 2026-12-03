<?php

use App\Http\Controllers\HomeController;
use Illuminate\Support\Facades\Route;

Route::get('/', [HomeController::class, 'exibir'])->name('inicio');
Route::get('/campeonatos', [HomeController::class, 'exibir'])->name('campeonatos');
Route::get('/times', [HomeController::class, 'exibir'])->name('times');
