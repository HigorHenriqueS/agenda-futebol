<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('favoritos', function (Blueprint $tabela) {
            $tabela->string('nome', 80);
            $tabela->foreignId('partida_id')->constrained('partidas')->cascadeOnDelete();
            $tabela->timestampTz('created_at');
            $tabela->primary(['nome', 'partida_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('favoritos');
    }
};
