<?php

use App\Http\Controllers\API\ChampionshipController;
use App\Http\Controllers\API\FavoritoController;
use App\Http\Controllers\API\TeamController;
use Illuminate\Support\Facades\Route;

Route::get('/championships', [ChampionshipController::class, 'listar']);
Route::get('/championships/{id}/fixtures', [ChampionshipController::class, 'proximasPartidas'])->whereNumber('id');
Route::get('/championships/{id}/results', [ChampionshipController::class, 'resultados'])->whereNumber('id');

Route::get('/teams/search', [TeamController::class, 'buscar']);
Route::get('/teams/{id}/fixtures', [TeamController::class, 'proximasPartidas'])->whereNumber('id');
Route::get('/teams/{id}/results', [TeamController::class, 'resultados'])->whereNumber('id');

Route::get('/favoritos', [FavoritoController::class, 'listar']);
Route::put('/favoritos/{partida}', [FavoritoController::class, 'salvar'])->whereNumber('partida');
Route::delete('/favoritos/{partida}', [FavoritoController::class, 'remover'])->whereNumber('partida');
