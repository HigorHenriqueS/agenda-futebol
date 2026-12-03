<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('partidas', function (Blueprint $tabela) {
            $tabela->id();
            $tabela->bigInteger('id_externo')->unique();
            $tabela->foreignId('campeonato_id')->constrained('campeonatos');
            $tabela->foreignId('time_mandante_id')->constrained('times');
            $tabela->foreignId('time_visitante_id')->constrained('times');
            $tabela->timestampTz('data_hora')->nullable();
            $tabela->string('situacao');
            $tabela->smallInteger('placar_mandante')->nullable();
            $tabela->smallInteger('placar_visitante')->nullable();
            $tabela->string('estadio')->nullable();
            $tabela->timestampTz('sincronizado_em')->nullable();

            $tabela->index(['campeonato_id', 'data_hora']);
            $tabela->index(['time_mandante_id', 'data_hora']);
            $tabela->index(['time_visitante_id', 'data_hora']);
            $tabela->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('partidas');
    }
};
