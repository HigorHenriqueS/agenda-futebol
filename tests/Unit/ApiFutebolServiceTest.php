<?php

namespace Tests\Unit;

use App\Services\ApiFutebolService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class ApiFutebolServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'football.base_url' => 'https://football.example/v4',
            'football.token' => 'token-de-teste',
        ]);
    }

    #[DataProvider('queries')]
    public function test_it_returns_the_expected_list(string $metodo, array $argumentos, string $caminho, string $chave, string $parametros = ''): void
    {
        $url = 'https://football.example/v4/'.$caminho;
        $itens = [['id' => 123]];
        Http::fake([$url.$parametros => Http::response([$chave => $itens])]);

        $this->assertSame($itens, (new ApiFutebolService)->{$metodo}(...$argumentos));

        Http::assertSent(fn (Request $request) => $request->method() === 'GET'
            && $request->url() === $url.$parametros
            && $request->hasHeader('X-Auth-Token', 'token-de-teste')
            && $request->hasHeader('Accept', 'application/json'));
        Http::assertSentCount(1);
    }

    public static function queries(): array
    {
        $parametros = '?dateFrom=2026-11-01&dateTo=2026-12-31';

        return [
            'campeonatos' => ['getCampeonatos', [], 'competitions', 'competitions'],
            'times' => ['getTimes', [2021], 'competitions/2021/teams', 'teams'],
            'partidas por campeonato' => ['getPartidasDoCampeonato', [2021, '2026-11-01', '2026-12-31'], 'competitions/2021/matches', 'matches', $parametros],
            'partidas por time' => ['getPartidasDoTime', [57, '2026-11-01', '2026-12-31'], 'teams/57/matches', 'matches', $parametros],
        ];
    }

    public function test_it_accepts_an_empty_list(): void
    {
        Http::fake(['https://football.example/v4/competitions' => Http::response(['competitions' => []])]);

        $this->assertSame([], (new ApiFutebolService)->getCampeonatos());
    }

    #[DataProvider('invalidResponses')]
    public function test_it_rejects_invalid_responses(string $corpo): void
    {
        Http::fake(['https://football.example/v4/competitions' => Http::response($corpo)]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('A API de futebol retornou uma resposta inválida.');

        (new ApiFutebolService)->getCampeonatos();
    }

    public static function invalidResponses(): array
    {
        return [
            'JSON inválido' => ['<html>Erro</html>'],
            'campo ausente' => ['{"message":"erro"}'],
            'objeto no lugar da lista' => ['{"competitions":{}}'],
        ];
    }

    #[DataProvider('httpErrors')]
    public function test_it_handles_http_errors(int $situacao, string $mensagem): void
    {
        Http::fake(['https://football.example/v4/competitions' => Http::response([], $situacao)]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionCode($situacao);
        $this->expectExceptionMessage($mensagem);

        (new ApiFutebolService)->getCampeonatos();
    }

    public static function httpErrors(): array
    {
        return [
            'token rejeitado' => [403, 'A API de futebol retornou um erro.'],
            'limite atingido' => [429, 'Limite de requisições da API de futebol atingido.'],
            'falha do provedor' => [500, 'A API de futebol retornou um erro.'],
        ];
    }

    public function test_it_handles_connection_failure(): void
    {
        Http::fake(['https://football.example/v4/competitions' => Http::failedConnection()]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Falha de conexão com a API de futebol.');

        (new ApiFutebolService)->getCampeonatos();
    }

    public function test_it_requires_a_token_before_sending_a_request(): void
    {
        config(['football.token' => '']);
        Http::fake(['https://football.example/v4/competitions' => Http::response([])]);

        try {
            (new ApiFutebolService)->getCampeonatos();
            $this->fail('Era esperada uma exceção por falta do token.');
        } catch (RuntimeException $excecao) {
            $this->assertSame('Token da API de futebol ausente.', $excecao->getMessage());
        }

        Http::assertNothingSent();
    }
}
