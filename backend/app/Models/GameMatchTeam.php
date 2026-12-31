<?php

namespace App\Models;

use App\Enums\FormationEnum;
use Database\Factories\GameMatchTeamFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['game_match_id', 'team_name', 'formation', 'result'])]
class GameMatchTeam extends Model
{
    /** @use HasFactory<GameMatchTeamFactory> */
    use HasFactory;

    /** How many players start the match on each team. */
    public const MAX_STARTERS = 7;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'formation' => FormationEnum::class,
        ];
    }

    /**
     * The match this team belongs to.
     *
     * @return BelongsTo<GameMatch, $this>
     */
    public function gameMatch(): BelongsTo
    {
        return $this->belongsTo(GameMatch::class);
    }

    /**
     * The players rostered on this team for the match.
     *
     * @return HasMany<TeamPlayer, $this>
     */
    public function teamPlayers(): HasMany
    {
        return $this->hasMany(TeamPlayer::class);
    }

    /**
     * The team's half-time substitutions.
     *
     * @return HasMany<Substitution, $this>
     */
    public function substitutions(): HasMany
    {
        return $this->hasMany(Substitution::class);
    }
}
