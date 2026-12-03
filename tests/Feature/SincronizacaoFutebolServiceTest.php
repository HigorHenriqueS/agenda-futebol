<?php

namespace Tests\Feature;

use App\Championship;
use App\Exceptions\FootballDataException;
use App\FootballMatch;
use App\Services\SincronizacaoFutebolService;
use App\Team;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class SincronizacaoFutebolServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_empty_matches_are_reused_and_refreshed_after_fifteen_minutes(): void
    {
        config(['football.base_url' => 'https://football.example/v4', 'football.token' => 'token-de-teste']);
        $this->freezeSecond();

        $time = Team::create(['id_externo' => 57, 'nome' => 'Arsenal FC']);
        Http::fake([
            'https://football.example/v4/teams/57/matches?*' => Http::sequence()
                ->push(['matches' => []])
                ->push(['matches' => []]),
        ]);

        $servico = app(SincronizacaoFutebolService::class);
        $primeira_resposta = $servico->sincronizarPartidasDoTime($time, '2026-12-01', '2026-12-10');
        $this->assertSame([], $primeira_resposta['ids']);
        $this->assertFalse($primeira_resposta['stale']);

        $this->travel(14)->minutes();
        $this->assertSame($primeira_resposta, $servico->sincronizarPartidasDoTime($time, '2026-12-01', '2026-12-10'));
        Http::assertSentCount(1);

        $this->travel(1)->minute();
        $dados_renovados = $servico->sincronizarPartidasDoTime($time, '2026-12-01', '2026-12-10');
        $this->assertSame([], $dados_renovados['ids']);
        $this->assertFalse($dados_renovados['stale']);
        $this->assertNotSame($primeira_resposta['last_synced_at'], $dados_renovados['last_synced_at']);
        Http::assertSentCount(2);
    }

    public function test_failure_without_a_valid_snapshot_signals_unavailability(): void
    {
        config(['football.base_url' => 'https://football.example/v4', 'football.token' => 'token-de-teste']);
        Http::fake(['https://football.example/v4/competitions' => Http::response([], 503)]);

        $servico = app(SincronizacaoFutebolService::class);
        try {
            $servico->sincronizarCampeonatos();
            $this->fail('Esperava uma falha de disponibilidade.');
        } catch (FootballDataException $excecao) {
            $this->assertSame(503, $excecao->getCode());
        }

        $this->assertSame(0, Championship::count());
        Http::assertSentCount(1);
        $this->expectException(FootballDataException::class);
        $this->expectExceptionMessage('Dados de futebol temporariamente indisponíveis.');
        $servico->sincronizarCampeonatos();
    }

    public function test_catalog_reuses_the_last_valid_snapshot_after_expiration(): void
    {
        config(['football.base_url' => 'https://football.example/v4', 'football.token' => 'token-de-teste']);
        Http::fake([
            'https://football.example/v4/competitions' => Http::sequence()
                ->push(['competitions' => [['id' => 2021, 'name' => 'Premier League']]])
                ->pushStatus(500),
        ]);

        $servico = app(SincronizacaoFutebolService::class);
        $primeira_resposta = $servico->sincronizarCampeonatos();
        $this->assertFalse($primeira_resposta['stale']);
        $this->assertSame([Championship::sole()->id], $primeira_resposta['ids']);
        $this->assertSame($primeira_resposta, $servico->sincronizarCampeonatos());
        Http::assertSentCount(1);

        $this->travel(25)->hours();
        $dados_desatualizados = $servico->sincronizarCampeonatos();
        $this->assertTrue($dados_desatualizados['stale']);
        $this->assertSame($primeira_resposta['ids'], $dados_desatualizados['ids']);
        $this->assertSame($primeira_resposta['last_synced_at'], $dados_desatualizados['last_synced_at']);
        $this->assertSame($dados_desatualizados, $servico->sincronizarCampeonatos());
        Http::assertSentCount(2);
    }

    public function test_sync_updates_the_same_match_without_duplicates(): void
    {
        config(['football.base_url' => 'https://football.example/v4', 'football.token' => 'token-de-teste']);

        $mandante = ['id' => 57, 'name' => 'Arsenal FC', 'shortName' => 'Arsenal'];
        $visitante = ['id' => 65, 'name' => 'Manchester City FC'];
        $partida = [
            'id' => 101,
            'utcDate' => '2026-12-05T16:00:00Z',
            'status' => 'TIMED',
            'competition' => ['id' => 2021, 'name' => 'Premier League'],
            'homeTeam' => ['id' => 57, 'name' => 'Arsenal FC'],
            'awayTeam' => $visitante,
            'venue' => 'Emirates Stadium',
        ];

        $resultado = $partida;
        $resultado['utcDate'] = '2026-12-05T14:00:00-03:00';
        $resultado['status'] = 'FINISHED';
        $resultado['score']['fullTime'] = ['home' => 2, 'away' => 0];
        unset($resultado['venue']);

        Http::fake([
            'https://football.example/v4/competitions' => Http::response([
                'competitions' => [['id' => 2021, 'name' => 'Premier League', 'code' => 'PL']],
            ]),
            'https://football.example/v4/competitions/2021/teams' => Http::response(['teams' => [$mandante, $visitante]]),
            'https://football.example/v4/competitions/2021/matches?*' => Http::response(['matches' => [$partida]]),
            'https://football.example/v4/teams/57/matches?*' => Http::response(['matches' => [$resultado]]),
        ]);

        $servico = app(SincronizacaoFutebolService::class);
        $servico->sincronizarCampeonatos();
        $campeonato = Championship::sole();
        $servico->sincronizarTimes($campeonato);
        $servico->sincronizarPartidasDoCampeonato($campeonato, '2026-12-01', '2026-12-10');

        $partida_salva = FootballMatch::sole();
        $this->assertSame(FootballMatch::STATUS_SCHEDULED, $partida_salva->situacao);
        $this->assertNull($partida_salva->placar_visitante);

        $servico->sincronizarPartidasDoTime($partida_salva->mandante, '2026-12-01', '2026-12-10');

        $partida_atualizada = FootballMatch::sole();
        $this->assertSame($partida_salva->id, $partida_atualizada->id);
        $this->assertSame(FootballMatch::STATUS_FINISHED, $partida_atualizada->situacao);
        $this->assertSame('2026-12-05 17:00:00', $partida_atualizada->data_hora->toDateTimeString());
        $this->assertSame(2, $partida_atualizada->placar_mandante);
        $this->assertSame(0, $partida_atualizada->placar_visitante);
        $this->assertSame('Emirates Stadium', $partida_atualizada->estadio);
        $this->assertSame('Arsenal', $partida_atualizada->mandante->nome_abreviado);
        $this->assertSame('PL', $partida_atualizada->campeonato->codigo);
        $this->assertSame(2, Team::count());
        $this->assertSame(1, Championship::count());
    }

    public function test_sync_rolls_back_the_batch_if_a_record_is_invalid(): void
    {
        config(['football.base_url' => 'https://football.example/v4', 'football.token' => 'token-de-teste']);
        Http::fake([
            'https://football.example/v4/competitions' => Http::response([
                'competitions' => [['id' => 2021, 'name' => 'Premier League'], ['name' => 'Sem ID']],
            ]),
        ]);

        try {
            app(SincronizacaoFutebolService::class)->sincronizarCampeonatos();
            $this->fail('A sincronização deveria rejeitar o registro sem ID.');
        } catch (RuntimeException $excecao) {
            $this->assertSame('Registro da API de futebol sem identificador válido.', $excecao->getMessage());
        }

        $this->assertSame(0, Championship::count());
    }
}
