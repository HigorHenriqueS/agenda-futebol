<?php

namespace App\Services;

use App\Exceptions\FootballDataException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class ApiFutebolService
{
    public function getCampeonatos(): array
    {
        return $this->request('competitions', 'competitions');
    }

    public function getTimes(int $campeonato_id): array
    {
        return $this->request("competitions/{$campeonato_id}/teams", 'teams');
    }

    public function getPartidasDoCampeonato(int $campeonato_id, string $data_inicial, string $data_final): array
    {
        return $this->request("competitions/{$campeonato_id}/matches", 'matches', [
            'dateFrom' => $data_inicial,
            'dateTo' => $data_final,
        ]);
    }

    public function getPartidasDoTime(int $time_id, string $data_inicial, string $data_final): array
    {
        return $this->request("teams/{$time_id}/matches", 'matches', [
            'dateFrom' => $data_inicial,
            'dateTo' => $data_final,
        ]);
    }

    private function request(string $caminho, string $chave_da_lista, array $parametros = []): array
    {
        $token = config('football.token');

        if (!is_string($token) || trim($token) === '') {
            throw new FootballDataException('Token da API de futebol ausente.');
        }

        $cliente = Http::baseUrl(config('football.base_url'))
            ->acceptJson()
            ->withHeaders(['X-Auth-Token' => $token])
            ->timeout(config('football.timeout'))
            ->withoutRedirecting();

        // No Windows, o PHP pode usar os certificados confiáveis do sistema.
        if (PHP_OS_FAMILY === 'Windows' && defined('CURLSSLOPT_NATIVE_CA')) {
            $cliente->withOptions(['curl' => [CURLOPT_SSL_OPTIONS => CURLSSLOPT_NATIVE_CA]]);
        }

        try {
            $resposta = $cliente->get($caminho, $parametros);
        } catch (ConnectionException) {
            throw new FootballDataException('Falha de conexão com a API de futebol.');
        }

        if ($resposta->status() === 429) {
            throw new FootballDataException('Limite de requisições da API de futebol atingido.', 429);
        }

        if (!$resposta->successful()) {
            throw new FootballDataException('A API de futebol retornou um erro.', $resposta->status());
        }

        $corpo = $resposta->object();
        $itens = $corpo->{$chave_da_lista} ?? null;

        if (!is_array($itens)) {
            throw new FootballDataException('A API de futebol retornou uma resposta inválida.');
        }

        foreach ($itens as $item) {
            if (!is_object($item)) {
                throw new FootballDataException('A API de futebol retornou uma resposta inválida.');
            }
        }

        return $resposta->json($chave_da_lista);
    }
}
