<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Services\SincronizacaoFutebolService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

abstract class FootballController extends Controller
{
    public function __construct(protected SincronizacaoFutebolService $sincronizacao)
    {
    }

    protected function validarIdInterno(string $id): int
    {
        $numero = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($numero === false, 404, 'Registro não encontrado.');

        return $numero;
    }

    protected function periodoDasPartidas(): array
    {
        $now = now('UTC')->toImmutable();

        // O limite superior de dateTo é exclusivo no provedor.
        return [$now->subDays(30)->toDateString(), $now->addDays(31)->toDateString()];
    }

    protected function paginaDasPartidas(): int
    {
        $entrada = request()->validate(['page' => ['sometimes', 'required', 'integer', 'between:1,214748364']]);

        return (int) ($entrada['page'] ?? 1);
    }

    protected function responderComPartidas(Builder $query, array $dados_em_cache, bool $proximas, int $pagina): JsonResponse
    {
        $query->whereKey($dados_em_cache['ids'])->with(['campeonato', 'mandante', 'visitante']);

        if ($proximas) {
            $query->proximas();
        } else {
            $query->resultadosRecentes();
        }

        $partidas = $query->paginate(10, ['*'], 'page', $pagina);

        return response()->json([
            'data' => $partidas->items(),
            'meta' => [
                'stale' => $dados_em_cache['stale'],
                'last_synced_at' => $dados_em_cache['last_synced_at'],
                'date_range' => $dados_em_cache['date_range'],
                'current_page' => $partidas->currentPage(),
                'last_page' => $partidas->lastPage(),
                'per_page' => $partidas->perPage(),
                'total' => $partidas->total(),
            ],
        ]);
    }
}
