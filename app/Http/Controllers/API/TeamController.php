<?php

namespace App\Http\Controllers\API;

use App\FootballMatch;
use App\Team;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TeamController extends FootballController
{
    public function buscar(Request $request): JsonResponse
    {
        $entrada = $request->validate(['q' => ['required', 'string', 'max:100']], [
            'q.required' => 'Informe o nome ou parte do nome do time.',
            'q.string' => 'A busca deve ser um texto.',
            'q.max' => 'A busca deve ter até 100 caracteres.',
        ]);

        $catalogo = $this->sincronizacao->sincronizarCatalogoDeTimes();

        return response()->json([
            'data' => Team::whereKey($catalogo['ids'])->buscarPorNome($entrada['q'])->get(),
            'meta' => [
                'stale' => $catalogo['stale'],
                'partial' => $catalogo['partial'],
                'last_synced_at' => $catalogo['last_synced_at'],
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
        $time = Team::find($this->validarIdInterno($id));
        abort_if($time === null, 404, 'Time não encontrado.');

        $pagina = $this->paginaDasPartidas();
        $dados_em_cache = $this->sincronizacao->sincronizarPartidasDoTime($time, ...$this->periodoDasPartidas());

        return $this->responderComPartidas(FootballMatch::doTime($time->id), $dados_em_cache, $proximas, $pagina);
    }
}
