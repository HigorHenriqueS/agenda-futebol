<?php

use App\Http\Controllers\API\CampeonatoController;
use App\Http\Controllers\API\FavoritoController;
use App\Http\Controllers\API\TimeController;
use Illuminate\Support\Facades\Route;

Route::get('/championships', [CampeonatoController::class, 'listar']);
Route::get('/championships/{id}/fixtures', [CampeonatoController::class, 'proximasPartidas'])->whereNumber('id');
Route::get('/championships/{id}/results', [CampeonatoController::class, 'resultados'])->whereNumber('id');

Route::get('/teams/search', [TimeController::class, 'buscar']);
Route::get('/teams/{id}/fixtures', [TimeController::class, 'proximasPartidas'])->whereNumber('id');
Route::get('/teams/{id}/results', [TimeController::class, 'resultados'])->whereNumber('id');

Route::get('/favoritos', [FavoritoController::class, 'listar']);
Route::put('/favoritos/{partida}', [FavoritoController::class, 'salvar'])->whereNumber('partida');
Route::delete('/favoritos/{partida}', [FavoritoController::class, 'remover'])->whereNumber('partida');
