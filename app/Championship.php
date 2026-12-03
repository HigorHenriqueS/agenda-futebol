<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Championship extends Model
{
    protected $table = 'campeonatos';

    protected $fillable = [
        'id_externo', 'nome', 'codigo', 'pais', 'url_escudo',
    ];

    public function partidas(): HasMany
    {
        return $this->hasMany(FootballMatch::class, 'campeonato_id');
    }
}
