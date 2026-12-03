<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    public function createApplication()
    {
        $aplicacao = parent::createApplication();
        $configuracao = $aplicacao['config'];

        if ($configuracao->get('database.default') !== 'sqlite'
            || $configuracao->get('database.connections.sqlite.database') !== ':memory:'
            || $configuracao->get('database.connections.sqlite.url')) {
            throw new RuntimeException('Os testes exigem um banco SQLite em memória.');
        }

        $configuracao->set('football.token', null);
        Http::preventStrayRequests();

        return $aplicacao;
    }
}
