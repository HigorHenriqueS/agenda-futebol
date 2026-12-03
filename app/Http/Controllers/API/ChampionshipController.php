<?php

namespace App\Http\Controllers\API;

use App\Championship;
use App\FootballMatch;
use Illuminate\Http\JsonResponse;

class ChampionshipController extends FootballController
{
    public function listar(): JsonResponse
    {
        $dados_em_cache = $this->sincronizacao->sincronizarCampeonatos();

        return response()->json([
            'data' => Championship::whereKey($dados_em_cache['ids'])->orderBy('nome')->get(),
            'meta' => [
                'stale' => $dados_em_cache['stale'],
                'last_synced_at' => $dados_em_cache['last_synced_at'],
            ],
        ]);
    }

    public function proximasPartidas(string $id): JsonResponse
    {
        return $this->partidas($id, true);
    }

    public function resultados(string $id): JsonResponse
    {
        return $this->partidas($id, false);
    }

    private function partidas(string $id, bool $proximas): JsonResponse
    {
        $campeonato = Championship::find($this->validarIdInterno($id));
        abort_if($campeonato === null, 404, 'Campeonato não encontrado.');

        $pagina = $this->paginaDasPartidas();
        $dados_em_cache = $this->sincronizacao->sincronizarPartidasDoCampeonato($campeonato, ...$this->periodoDasPartidas());
        $query = FootballMatch::where('campeonato_id', $campeonato->id);

        return $this->responderComPartidas($query, $dados_em_cache, $proximas, $pagina);
    }
}
