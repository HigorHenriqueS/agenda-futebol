<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('times', function (Blueprint $tabela) {
            $tabela->id();
            $tabela->bigInteger('id_externo')->unique();
            $tabela->string('nome');
            $tabela->string('nome_abreviado')->nullable();
            $tabela->text('url_escudo')->nullable();
            $tabela->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('times');
    }
};
