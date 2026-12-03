<?php

namespace App\Http\Controllers\API;

use App\FootballMatch;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class FavoritoController extends Controller
{
    public function listar(Request $request): JsonResponse
    {
        $nome = $this->validarNome($request);
        $partidas = FootballMatch::query()
            ->join('favoritos', 'favoritos.partida_id', '=', 'partidas.id')
            ->where('favoritos.nome', $nome)
            ->with(['campeonato', 'mandante', 'visitante'])
            ->orderByDesc('favoritos.created_at')
            ->orderBy('partidas.id')
            ->get(['partidas.*']);

        return response()->json(['data' => $partidas]);
    }

    public function salvar(Request $request, FootballMatch $partida): Response
    {
        DB::table('favoritos')->insertOrIgnore([
            'nome' => $this->validarNome($request),
            'partida_id' => $partida->id,
            'created_at' => now('UTC'),
        ]);

        return response()->noContent();
    }

    public function remover(Request $request, FootballMatch $partida): Response
    {
        DB::table('favoritos')->where('nome', $this->validarNome($request))
            ->where('partida_id', $partida->id)->delete();

        return response()->noContent();
    }

    private function validarNome(Request $request): string
    {
        $nome = $request->input('nome');
        if (is_string($nome)) {
            $request->merge(['nome' => mb_strtoupper(trim($nome), 'UTF-8')]);
        }

        return $request->validate(['nome' => ['required', 'string', 'max:80']], [
            'nome.required' => 'Informe o nome da lista.',
            'nome.string' => 'O nome da lista deve ser um texto.',
            'nome.max' => 'O nome da lista deve ter até 80 caracteres.',
        ])['nome'];
    }
}
