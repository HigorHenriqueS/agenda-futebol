<?php

namespace Tests\Feature;

use App\Campeonato;
use App\Partida;
use App\Time;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ConsultasFutebolTest extends TestCase
{
    use RefreshDatabase;

    public function test_busca_por_nome_completo_e_abreviado_e_trata_curingas_como_texto(): void
    {
        Time::create(['id_externo' => 1, 'nome' => 'Arsenal FC', 'nome_abreviado' => 'Gunners']);
        Time::create(['id_externo' => 2, 'nome' => 'Arsenal Women']);
        Time::create(['id_externo' => 3, 'nome' => 'Clube 100%']);

        $this->assertSame([1, 2], Time::buscarPorNome(' ARSENAL ')->pluck('id_externo')->all());
        $this->assertSame([1], Time::buscarPorNome('Arsenal FC')->pluck('id_externo')->all());
        $this->assertSame([1], Time::buscarPorNome('gunn')->pluck('id_externo')->all());
        $this->assertSame([3], Time::buscarPorNome('%')->pluck('id_externo')->all());
        $this->assertSame([], Time::buscarPorNome(' ')->pluck('id_externo')->all());
    }

    public function test_filtra_partidas_por_time_situacao_e_data_e_ordena_as_listas(): void
    {
        $this->travelTo(Carbon::parse('2026-12-02 12:00:00', 'UTC'));

        $campeonato = Campeonato::create(['id_externo' => 1, 'nome' => 'Liga']);
        $mandante = Time::create(['id_externo' => 1, 'nome' => 'Mandante']);
        $visitante = Time::create(['id_externo' => 2, 'nome' => 'Visitante']);
        $outro_time = Time::create(['id_externo' => 3, 'nome' => 'Outro']);

        $partidas = [
            [1, Partida::STATUS_SCHEDULED, 3, $mandante->id, $visitante->id],
            [2, Partida::STATUS_SCHEDULED, 1, $visitante->id, $mandante->id],
            [3, Partida::STATUS_SCHEDULED, 1, $visitante->id, $outro_time->id],
            [4, Partida::STATUS_UNCONFIRMED, 1, $mandante->id, $visitante->id],
            [5, Partida::STATUS_FINISHED, -4, $visitante->id, $mandante->id],
            [6, Partida::STATUS_FINISHED, -1, $mandante->id, $visitante->id],
            [7, Partida::STATUS_POSTPONED, -1, $visitante->id, $mandante->id],
            [8, Partida::STATUS_FINISHED, -31, $mandante->id, $visitante->id],
            [9, Partida::STATUS_SCHEDULED, 31, $mandante->id, $visitante->id],
            [10, Partida::STATUS_IN_PROGRESS, -1, $mandante->id, $visitante->id],
            [11, Partida::STATUS_CANCELLED, -1, $mandante->id, $visitante->id],
            [12, Partida::STATUS_SUSPENDED, -1, $mandante->id, $visitante->id],
            [13, Partida::STATUS_UNKNOWN, -1, $mandante->id, $visitante->id],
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

        $this->assertSame([2, 1], Partida::doTime($mandante->id)->proximas()->pluck('id_externo')->all());
        $this->assertSame([6, 5], Partida::doTime($mandante->id)->resultadosRecentes()->pluck('id_externo')->all());
        $this->assertSame([2, 3, 1], $campeonato->partidas()->proximas()->pluck('id_externo')->all());
    }
}
