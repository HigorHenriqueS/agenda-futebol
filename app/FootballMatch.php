<?php

namespace App;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FootballMatch extends Model
{
    public const STATUS_SCHEDULED = 'scheduled';
    public const STATUS_UNCONFIRMED = 'unconfirmed';
    public const STATUS_IN_PROGRESS = 'in_progress';
    public const STATUS_FINISHED = 'finished';
    public const STATUS_POSTPONED = 'postponed';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_SUSPENDED = 'suspended';
    public const STATUS_UNKNOWN = 'unknown';

    protected $table = 'partidas';

    protected $fillable = [
        'id_externo', 'campeonato_id', 'time_mandante_id', 'time_visitante_id',
        'data_hora', 'situacao', 'placar_mandante', 'placar_visitante', 'estadio', 'sincronizado_em',
    ];

    protected $casts = [
        'data_hora' => 'datetime',
        'sincronizado_em' => 'datetime',
        'placar_mandante' => 'integer',
        'placar_visitante' => 'integer',
    ];

    public function scopeDoTime(Builder $query, int $time_id): Builder
    {
        return $query->where(function (Builder $query) use ($time_id) {
            $query->where('time_mandante_id', $time_id)
                ->orWhere('time_visitante_id', $time_id);
        });
    }

    public function scopeProximas(Builder $query): Builder
    {
        $now = now('UTC')->toImmutable();

        return $query->where('situacao', self::STATUS_SCHEDULED)
            ->where('data_hora', '>', $now)
            ->where('data_hora', '<=', $now->addDays(30))
            ->orderBy('data_hora')
            ->orderBy('id');
    }

    public function scopeResultadosRecentes(Builder $query): Builder
    {
        $now = now('UTC')->toImmutable();

        return $query->where('situacao', self::STATUS_FINISHED)
            ->whereBetween('data_hora', [$now->subDays(30), $now])
            ->orderByDesc('data_hora')
            ->orderBy('id');
    }

    public function campeonato(): BelongsTo
    {
        return $this->belongsTo(Championship::class, 'campeonato_id');
    }

    public function mandante(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'time_mandante_id');
    }

    public function visitante(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'time_visitante_id');
    }
}
