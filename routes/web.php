<?php

use App\Http\Controllers\InicioController;
use Illuminate\Support\Facades\Route;

Route::get('/', [InicioController::class, 'exibir'])->name('inicio');
Route::get('/campeonatos', [InicioController::class, 'exibir'])->name('campeonatos');
Route::get('/times', [InicioController::class, 'exibir'])->name('times');
