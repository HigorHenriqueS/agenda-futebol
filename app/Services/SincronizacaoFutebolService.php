<?php

namespace App\Services;

use App\Championship;
use App\Exceptions\FootballDataException;
use App\FootballMatch;
use App\Team;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class SincronizacaoFutebolService
{
    public function __construct(private ApiFutebolService $api)
    {
    }

    public function sincronizarCampeonatos(): array
    {
        return $this->ConsultarComCache('championships', config('football.catalog_ttl'), function () {
            $campeonatos = $this->api->getCampeonatos();

            return DB::transaction(function () use ($campeonatos) {
                $ids = [];

                foreach ($campeonatos as $campeonato) {
                    $ids[] = $this->salvarCampeonato($campeonato)->id;
                }

                return $ids;
            });
        });
    }

    public function sincronizarTimes(Championship $campeonato): array
    {
        return $this->ConsultarComCache("championship:{$campeonato->id_externo}:teams", config('football.catalog_ttl'), function () use ($campeonato) {
            $times = $this->api->getTimes($campeonato->id_externo);

            return DB::transaction(function () use ($times) {
                $ids = [];

                foreach ($times as $time) {
                    $ids[] = $this->salvarTime($time)->id;
                }

                return $ids;
            });
        });
    }

    public function sincronizarCatalogoDeTimes(): array
    {
        $catalogo = $this->sincronizarCampeonatos();
        $ids = [];
        $parcial = false;
        $catalogos_disponiveis = 0;
        $desatualizado = $catalogo['stale'];
        $ultima_sincronizacao = $catalogo['last_synced_at'];

        foreach (Championship::whereKey($catalogo['ids'])->orderBy('id')->get() as $campeonato) {
            try {
                $dados_em_cache = $this->sincronizarTimes($campeonato);
            } catch (FootballDataException) {
                $parcial = true;
                continue;
            }

            $catalogos_disponiveis++;
            $ids = array_merge($ids, $dados_em_cache['ids']);
            $desatualizado = $desatualizado || $dados_em_cache['stale'];
            $ultima_sincronizacao = min($ultima_sincronizacao, $dados_em_cache['last_synced_at']);
        }

        if ($parcial && $catalogos_disponiveis === 0) {
            throw new FootballDataException('Catálogo de times indisponível.');
        }

        return [
            'ids' => array_values(array_unique($ids)),
            'stale' => $desatualizado,
            'partial' => $parcial || $desatualizado,
            'last_synced_at' => $ultima_sincronizacao,
        ];
    }

    public function sincronizarPartidasDoCampeonato(Championship $campeonato, string $data_inicial, string $data_final): array
    {
        return $this->ConsultarComCache("championship:{$campeonato->id_externo}:matches", config('football.matches_ttl'), function () use ($campeonato, $data_inicial, $data_final) {
            $partidas = $this->api->getPartidasDoCampeonato($campeonato->id_externo, $data_inicial, $data_final);

            return $this->salvarPartidas($partidas, $campeonato);
        }, [$data_inicial, $data_final]);
    }

    public function sincronizarPartidasDoTime(Team $time, string $data_inicial, string $data_final): array
    {
        return $this->ConsultarComCache("team:{$time->id_externo}:matches", config('football.matches_ttl'), function () use ($time, $data_inicial, $data_final) {
            $partidas = $this->api->getPartidasDoTime($time->id_externo, $data_inicial, $data_final);

            return $this->salvarPartidas($partidas);
        }, [$data_inicial, $data_final]);
    }

    private function ConsultarComCache(string $escopo, int $validade_em_segundos, callable $sincronizar, ?array $periodo = null): array
    {
        $chave = "football:{$escopo}";
        $dados_em_cache = Cache::get($chave);

        if ($this->cacheValido($dados_em_cache, $validade_em_segundos, $periodo)) {
            return $dados_em_cache + ['stale' => false];
        }

        $bloqueio = Cache::lock("{$chave}:lock", config('football.timeout') + 30);

        if ($bloqueio->get()) {
            try {
                $dados_em_cache = Cache::get($chave);

                if ($this->cacheValido($dados_em_cache, $validade_em_segundos, $periodo)) {
                    return $dados_em_cache + ['stale' => false];
                }

                if (!Cache::has("{$chave}:failed")) {
                    try {
                        $ids = $sincronizar();
                    } catch (FootballDataException $excecao) {
                        Cache::put("{$chave}:failed", true, 30);

                        if ($dados_em_cache === null) {
                            throw $excecao;
                        }

                        return $dados_em_cache + ['stale' => true];
                    }

                    $dados_em_cache = [
                        'ids' => array_values(array_unique($ids)),
                        'last_synced_at' => now('UTC')->toIso8601String(),
                        'date_range' => $periodo,
                    ];
                    Cache::forever($chave, $dados_em_cache);

                    return $dados_em_cache + ['stale' => false];
                }
            } finally {
                $bloqueio->release();
            }
        }

        if ($dados_em_cache === null) {
            throw new FootballDataException('Dados de futebol temporariamente indisponíveis.');
        }

        return $dados_em_cache + ['stale' => true];
    }

    private function cacheValido(?array $dados_em_cache, int $validade_em_segundos, ?array $periodo): bool
    {
        return $dados_em_cache !== null
            && $dados_em_cache['date_range'] === $periodo
            && Carbon::parse($dados_em_cache['last_synced_at'])->addSeconds($validade_em_segundos)->isAfter(now('UTC'));
    }

    private function salvarCampeonato(mixed $campeonato): Championship
    {
        $id = $this->obterIdExterno($campeonato);
        $campos = array_filter([
            'codigo' => $campeonato['code'] ?? null,
            'pais' => $campeonato['area']['name'] ?? null,
            'url_escudo' => $campeonato['emblem'] ?? null,
        ], 'is_string');
        $campos['nome'] = $this->obterNome($campeonato);

        return Championship::updateOrCreate(['id_externo' => $id], $campos);
    }

    private function salvarTime(mixed $time): Team
    {
        $id = $this->obterIdExterno($time);
        $campos = array_filter([
            'nome_abreviado' => $time['shortName'] ?? null,
            'url_escudo' => $time['crest'] ?? null,
        ], 'is_string');
        $campos['nome'] = $this->obterNome($time);

        return Team::updateOrCreate(['id_externo' => $id], $campos);
    }

    private function salvarPartidas(array $partidas, ?Championship $campeonato = null): array
    {
        $sincronizado_em = now('UTC');

        return DB::transaction(function () use ($partidas, $campeonato, $sincronizado_em) {
            $ids = [];

            foreach ($partidas as $partida) {
                $ids[] = $this->salvarPartida($partida, $campeonato, $sincronizado_em)->id;
            }

            return $ids;
        });
    }

    private function salvarPartida(array $partida, ?Championship $campeonato, Carbon $sincronizado_em): FootballMatch
    {
        $id = $this->obterIdExterno($partida);
        $situacao = match ($partida['status'] ?? null) {
            'TIMED' => FootballMatch::STATUS_SCHEDULED,
            'SCHEDULED' => FootballMatch::STATUS_UNCONFIRMED,
            'IN_PLAY', 'PAUSED' => FootballMatch::STATUS_IN_PROGRESS,
            'FINISHED' => FootballMatch::STATUS_FINISHED,
            'POSTPONED' => FootballMatch::STATUS_POSTPONED,
            'CANCELLED' => FootballMatch::STATUS_CANCELLED,
            'SUSPENDED' => FootballMatch::STATUS_SUSPENDED,
            default => FootballMatch::STATUS_UNKNOWN,
        };

        $campeonato ??= $this->salvarCampeonato($partida['competition'] ?? []);
        $mandante = $this->salvarTime($partida['homeTeam'] ?? []);
        $visitante = $this->salvarTime($partida['awayTeam'] ?? []);
        $placar = $situacao === FootballMatch::STATUS_FINISHED ? ($partida['score']['fullTime'] ?? []) : [];
        $data = $partida['utcDate'] ?? null;

        if ($data !== null && (!is_string($data) || !preg_match('/^\d{4}-\d{2}-\d{2}T/', $data))) {
            throw new FootballDataException('Partida da API de futebol com data inválida.');
        }

        try {
            $data_hora = $data === null ? null : Carbon::parse($data, 'UTC')->utc();
        } catch (InvalidFormatException) {
            throw new FootballDataException('Partida da API de futebol com data inválida.');
        }

        $campos = [
            'campeonato_id' => $campeonato->id,
            'time_mandante_id' => $mandante->id,
            'time_visitante_id' => $visitante->id,
            'data_hora' => $data_hora,
            'situacao' => $situacao,
            'placar_mandante' => $placar['home'] ?? null,
            'placar_visitante' => $placar['away'] ?? null,
            'sincronizado_em' => $sincronizado_em,
        ];

        if (is_string($partida['venue'] ?? null)) {
            $campos['estadio'] = $partida['venue'];
        }

        return FootballMatch::updateOrCreate(['id_externo' => $id], $campos);
    }

    private function obterIdExterno(mixed $item): int
    {
        $id = is_array($item) ? ($item['id'] ?? null) : null;

        if (!is_int($id) || $id < 1) {
            throw new FootballDataException('Registro da API de futebol sem identificador válido.');
        }

        return $id;
    }

    private function obterNome(array $item): string
    {
        $nome = $item['name'] ?? null;

        if (!is_string($nome) || trim($nome) === '') {
            throw new FootballDataException('Registro da API de futebol sem nome válido.');
        }

        return $nome;
    }
}
