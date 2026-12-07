<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Game;
use App\Enums\ServerDriverType;
use Database\Factories\ServerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $slug
 * @property string $name
 * @property Game $game
 * @property ServerDriverType $driver
 * @property string|null $base_url
 * @property string|null $credentials_ref
 * @property string $ingame_prefix
 * @property int $max_players
 * @property bool $planning_paused
 * @property bool $is_active
 * @property Carbon|null $last_seen_at
 * @property array<string, mixed>|null $meta
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['slug', 'name', 'game', 'driver', 'base_url', 'credentials_ref', 'ingame_prefix', 'max_players', 'planning_paused', 'is_active', 'last_seen_at', 'meta'])]
class Server extends Model
{
    /** @use HasFactory<ServerFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'game' => Game::class,
            'driver' => ServerDriverType::class,
            'max_players' => 'integer',
            'planning_paused' => 'boolean',
            'is_active' => 'boolean',
            'last_seen_at' => 'datetime',
            'meta' => 'array',
        ];
    }

    public function capacityFor(?Track $track): int
    {
        return $track === null ? $this->max_players : min($this->max_players, $track->max_pit_slot);
    }

    /**
     * @param  Builder<Server>  $query
     */
    #[Scope]
    protected function primary(Builder $query): void
    {
        $this->activeOf($query, Game::Evo);
    }

    /**
     * @param  Builder<Server>  $query
     */
    #[Scope]
    protected function activeOf(Builder $query, Game $game): void
    {
        $query->where('is_active', true)->where('game', $game)->orderBy('id');
    }

    /**
     * @param  Builder<Server>  $query
     */
    #[Scope]
    protected function ofGame(Builder $query, Game $game): void
    {
        $query->where('game', $game);
    }

    /**
     * @param  Builder<Server>  $query
     */
    #[Scope]
    protected function withWeeklyVoting(Builder $query): void
    {
        $query->whereIn('game', Game::valuesWhere(fn (Game $game): bool => $game->hasWeeklyVoting()));
    }

    /**
     * @param  Builder<Server>  $query
     */
    #[Scope]
    protected function withWeeklyPlan(Builder $query): void
    {
        $query->whereIn('game', Game::valuesWhere(fn (Game $game): bool => $game->hasWeeklyPlan()));
    }

    /**
     * @param  Builder<Server>  $query
     */
    #[Scope]
    protected function withLogIngest(Builder $query): void
    {
        $query->whereIn('game', Game::valuesWhere(fn (Game $game): bool => $game->ingestsLogs()));
    }

    /**
     * @return HasMany<Week, $this>
     */
    public function weeks(): HasMany
    {
        return $this->hasMany(Week::class);
    }

    /**
     * @return HasOne<ServerDefaultConfig, $this>
     */
    public function defaultConfig(): HasOne
    {
        return $this->hasOne(ServerDefaultConfig::class);
    }
}
