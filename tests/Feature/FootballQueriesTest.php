<?php

namespace Tests\Feature;

use App\Championship;
use App\FootballMatch;
use App\Team;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class FootballQueriesTest extends TestCase
{
    use RefreshDatabase;

    public function test_search_matches_full_and_short_names_and_treats_wildcards_as_text(): void
    {
        Team::create(['id_externo' => 1, 'nome' => 'Arsenal FC', 'nome_abreviado' => 'Gunners']);
        Team::create(['id_externo' => 2, 'nome' => 'Arsenal Women']);
        Team::create(['id_externo' => 3, 'nome' => 'Clube 100%']);

        $this->assertSame([1, 2], Team::buscarPorNome(' ARSENAL ')->pluck('id_externo')->all());
        $this->assertSame([1], Team::buscarPorNome('Arsenal FC')->pluck('id_externo')->all());
        $this->assertSame([1], Team::buscarPorNome('gunn')->pluck('id_externo')->all());
        $this->assertSame([3], Team::buscarPorNome('%')->pluck('id_externo')->all());
        $this->assertSame([], Team::buscarPorNome(' ')->pluck('id_externo')->all());
    }

    public function test_match_queries_filter_by_team_status_and_date_and_sort_the_lists(): void
    {
        $this->travelTo(Carbon::parse('2026-12-02 12:00:00', 'UTC'));

        $campeonato = Championship::create(['id_externo' => 1, 'nome' => 'Liga']);
        $mandante = Team::create(['id_externo' => 1, 'nome' => 'Mandante']);
        $visitante = Team::create(['id_externo' => 2, 'nome' => 'Visitante']);
        $outro_time = Team::create(['id_externo' => 3, 'nome' => 'Outro']);

        $partidas = [
            [1, FootballMatch::STATUS_SCHEDULED, 3, $mandante->id, $visitante->id],
            [2, FootballMatch::STATUS_SCHEDULED, 1, $visitante->id, $mandante->id],
            [3, FootballMatch::STATUS_SCHEDULED, 1, $visitante->id, $outro_time->id],
            [4, FootballMatch::STATUS_UNCONFIRMED, 1, $mandante->id, $visitante->id],
            [5, FootballMatch::STATUS_FINISHED, -4, $visitante->id, $mandante->id],
            [6, FootballMatch::STATUS_FINISHED, -1, $mandante->id, $visitante->id],
            [7, FootballMatch::STATUS_POSTPONED, -1, $visitante->id, $mandante->id],
            [8, FootballMatch::STATUS_FINISHED, -31, $mandante->id, $visitante->id],
            [9, FootballMatch::STATUS_SCHEDULED, 31, $mandante->id, $visitante->id],
            [10, FootballMatch::STATUS_IN_PROGRESS, -1, $mandante->id, $visitante->id],
            [11, FootballMatch::STATUS_CANCELLED, -1, $mandante->id, $visitante->id],
            [12, FootballMatch::STATUS_SUSPENDED, -1, $mandante->id, $visitante->id],
            [13, FootballMatch::STATUS_UNKNOWN, -1, $mandante->id, $visitante->id],
        ];

        foreach ($partidas as [$id, $situacao, $dias, $mandante_id, $visitante_id]) {
            $campeonato->partidas()->create([
                'id_externo' => $id,
                'time_mandante_id' => $mandante_id,
                'time_visitante_id' => $visitante_id,
                'situacao' => $situacao,
                'data_hora' => now('UTC')->addDays($dias),
            ]);
        }

        $this->assertSame([2, 1], FootballMatch::doTime($mandante->id)->proximas()->pluck('id_externo')->all());
        $this->assertSame([6, 5], FootballMatch::doTime($mandante->id)->resultadosRecentes()->pluck('id_externo')->all());
        $this->assertSame([2, 3, 1], $campeonato->partidas()->proximas()->pluck('id_externo')->all());
    }
}
