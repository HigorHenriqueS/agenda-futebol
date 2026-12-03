<?php

namespace App;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Team extends Model
{
    protected $table = 'times';

    protected $fillable = [
        'id_externo', 'nome', 'nome_abreviado', 'url_escudo',
    ];

    public function scopeBuscarPorNome(Builder $query, string $nome): Builder
    {
        $termo = trim($nome);

        if ($termo === '') {
            return $query->whereRaw('1 = 0');
        }

        $padrao = '%'.strtr($termo, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';

        return $query->where(function (Builder $query) use ($padrao) {
            $query->whereRaw("lower(nome) like lower(?) escape '!'", [$padrao])
                ->orWhereRaw("lower(nome_abreviado) like lower(?) escape '!'", [$padrao]);
        })->orderBy('nome')->orderBy('id');
    }

    public function partidasComoMandante(): HasMany
    {
        return $this->hasMany(FootballMatch::class, 'time_mandante_id');
    }

    public function partidasComoVisitante(): HasMany
    {
        return $this->hasMany(FootballMatch::class, 'time_visitante_id');
    }
}
