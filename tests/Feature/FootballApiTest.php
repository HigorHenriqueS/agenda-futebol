<?php

namespace Tests\Feature;

use App\Championship;
use App\Team;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FootballApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_empty_match_list_remains_available_when_the_provider_fails(): void
    {
        config(['football.base_url' => 'https://football.example/v4', 'football.token' => 'token-de-teste']);
        $this->travelTo(now('UTC')->setDate(2026, 12, 2)->setTime(12, 0));
        $campeonato = Championship::create(['id_externo' => 2021, 'nome' => 'Premier League']);

        Http::fake([
            'https://football.example/v4/competitions/2021/matches?*' => Http::sequence()
                ->push(['matches' => []])
                ->pushStatus(503),
        ]);

        $caminho = "/api/championships/{$campeonato->id}";
        $primeira_resposta = $this->getJson("$caminho/fixtures")->assertOk()
            ->assertJsonPath('data', [])
            ->assertJsonPath('meta.stale', false)
            ->assertJsonPath('meta.date_range', ['2026-11-02', '2027-01-02']);

        $this->travel(16)->minutes();

        $this->getJson("$caminho/results")->assertOk()
            ->assertJsonPath('data', [])
            ->assertJsonPath('meta.stale', true)
            ->assertJsonPath('meta.last_synced_at', $primeira_resposta->json('meta.last_synced_at'));
        Http::assertSentCount(2);
    }

    public function test_team_search_reports_partial_coverage(): void
    {
        config(['football.base_url' => 'https://football.example/v4', 'football.token' => 'token-de-teste']);

        Http::fake([
            'https://football.example/v4/competitions' => Http::response(['competitions' => [
                ['id' => 2021, 'name' => 'Premier League'],
                ['id' => 2016, 'name' => 'Championship'],
            ]]),
            'https://football.example/v4/competitions/2021/teams' => Http::response(['teams' => [
                ['id' => 57, 'name' => 'Arsenal FC'],
                ['id' => 58, 'name' => 'Arsenal Women'],
            ]]),
            'https://football.example/v4/competitions/2016/teams' => Http::response([], 429),
        ]);

        $this->getJson('/api/teams/search?q=ars')->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.nome', 'Arsenal FC')
            ->assertJsonPath('meta.partial', true)
            ->assertJsonPath('meta.stale', false);
        $this->getJson('/api/teams/search?q=xyz')->assertOk()
            ->assertJsonPath('data', [])
            ->assertJsonPath('meta.partial', true);
        Http::assertSentCount(3);
    }

    public function test_the_six_endpoints_return_data_from_the_provider(): void
    {
        config(['football.base_url' => 'https://football.example/v4', 'football.token' => 'token-de-teste']);
        $this->travelTo(now('UTC')->setDate(2026, 12, 2)->setTime(12, 0));

        $campeonato = ['id' => 2021, 'name' => 'Premier League'];
        $mandante = ['id' => 57, 'name' => 'Arsenal FC'];
        $visitante = ['id' => 65, 'name' => 'Manchester City FC'];
        $partida_marcada = [
            'id' => 101, 'status' => 'TIMED', 'utcDate' => '2026-12-05T16:00:00Z',
            'competition' => $campeonato, 'homeTeam' => $mandante, 'awayTeam' => $visitante,
        ];
        $resultado = array_replace($partida_marcada, [
            'id' => 102, 'status' => 'FINISHED', 'utcDate' => '2026-12-01T16:00:00Z',
            'score' => ['fullTime' => ['home' => 0, 'away' => 1]],
        ]);

        Http::fake([
            'https://football.example/v4/competitions' => Http::response(['competitions' => [$campeonato]]),
            'https://football.example/v4/competitions/2021/teams' => Http::response(['teams' => [$mandante, $visitante]]),
            'https://football.example/v4/competitions/2021/matches?*' => Http::response(['matches' => [$partida_marcada, $resultado]]),
            'https://football.example/v4/teams/57/matches?*' => Http::response(['matches' => [$partida_marcada, $resultado]]),
        ]);

        $this->getJson('/api/championships')->assertOk()->assertJsonPath('data.0.nome', 'Premier League');
        $this->getJson('/api/teams/search?q=ars')->assertOk()->assertJsonPath('data.0.nome', 'Arsenal FC');

        $campeonato_id = Championship::sole()->id;
        $time_id = Team::where('id_externo', 57)->sole()->id;
        foreach (["championships/$campeonato_id", "teams/$time_id"] as $escopo) {
            $this->getJson("/api/$escopo/fixtures")->assertOk()->assertJsonCount(1, 'data')
                ->assertJsonPath('data.0.id_externo', 101);
            $this->getJson("/api/$escopo/results")->assertOk()->assertJsonCount(1, 'data')
                ->assertJsonPath('data.0.placar_mandante', 0);
        }

        Http::assertSentCount(4);
    }

    public function test_matches_are_paginated_without_refetching_the_provider(): void
    {
        config(['football.base_url' => 'https://football.example/v4', 'football.token' => 'token-de-teste']);
        $this->travelTo(now('UTC')->setDate(2026, 12, 2)->setTime(12, 0));
        $campeonato = Championship::create(['id_externo' => 2021, 'nome' => 'Premier League']);
        $partidas = array_map(static fn (int $id) => [
            'id' => $id,
            'status' => 'TIMED',
            'utcDate' => '2026-12-05T16:00:00Z',
            'homeTeam' => ['id' => 57, 'name' => 'Arsenal FC'],
            'awayTeam' => ['id' => 65, 'name' => 'Manchester City FC'],
        ], range(101, 111));

        Http::fake([
            'https://football.example/v4/competitions/2021/matches?*' => Http::response(['matches' => $partidas]),
        ]);

        $caminho = "/api/championships/{$campeonato->id}/fixtures";
        $this->getJson("$caminho?page=0")->assertUnprocessable()->assertJsonValidationErrors('page');
        $this->getJson($caminho)->assertOk()->assertJsonCount(10, 'data')
            ->assertJsonPath('data.9.id_externo', 110)
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonPath('meta.per_page', 10)
            ->assertJsonPath('meta.total', 11);
        $this->getJson("$caminho?page=2")->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id_externo', 111)
            ->assertJsonPath('meta.current_page', 2);

        Http::assertSentCount(1);
    }

    public function test_favorites_use_the_normalized_list_name_without_duplicates(): void
    {
        $campeonato = Championship::create(['id_externo' => 2021, 'nome' => 'Premier League']);
        $mandante = Team::create(['id_externo' => 57, 'nome' => 'Arsenal FC']);
        $visitante = Team::create(['id_externo' => 65, 'nome' => 'Manchester City FC']);
        $partida = \App\FootballMatch::create([
            'id_externo' => 101,
            'campeonato_id' => $campeonato->id,
            'time_mandante_id' => $mandante->id,
            'time_visitante_id' => $visitante->id,
            'situacao' => \App\FootballMatch::STATUS_SCHEDULED,
        ]);

        $caminho = "/api/favoritos/{$partida->id}";
        $this->putJson($caminho, ['nome' => '   '])->assertUnprocessable();
        $this->putJson($caminho, ['nome' => '  João  '])->assertNoContent();
        $this->putJson($caminho, ['nome' => 'JOÃO'])->assertNoContent();
        $this->assertDatabaseCount('favoritos', 1);
        $this->assertDatabaseHas('favoritos', ['nome' => 'JOÃO', 'partida_id' => $partida->id]);

        $this->getJson('/api/favoritos?nome=' . urlencode('joão'))->assertOk()
            ->assertJsonPath('data.0.mandante.nome', 'Arsenal FC');
        $this->getJson('/api/favoritos?nome=OUTRA')->assertOk()->assertJsonCount(0, 'data');
        $this->deleteJson($caminho, ['nome' => 'joão'])->assertNoContent();
        $this->assertDatabaseCount('favoritos', 0);
    }

    public function test_api_errors_are_returned_as_json(): void
    {
        config(['football.base_url' => 'https://football.example/v4', 'football.token' => 'token-de-teste']);
        Http::fake(['https://football.example/v4/competitions' => Http::response([], 500)]);

        $this->get('/api/teams/search')->assertUnprocessable()->assertJsonValidationErrors('q');
        $this->get('/api/teams/999999999999999999999/results')->assertNotFound()->assertJsonStructure(['message']);
        $this->get('/api/championships/1/fixtures')->assertNotFound()->assertJsonStructure(['message']);
        $this->get('/api/championships')->assertServiceUnavailable()
            ->assertJsonPath('message', 'Dados de futebol temporariamente indisponíveis.');

        Http::assertSentCount(1);
    }
}
