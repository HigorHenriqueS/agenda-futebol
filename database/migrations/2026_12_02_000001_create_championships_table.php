<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campeonatos', function (Blueprint $tabela) {
            $tabela->id();
            $tabela->bigInteger('id_externo')->unique();
            $tabela->string('nome');
            $tabela->string('codigo')->nullable();
            $tabela->string('pais')->nullable();
            $tabela->text('url_escudo')->nullable();
            $tabela->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('campeonatos');
    }
};
