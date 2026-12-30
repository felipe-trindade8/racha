<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A half-time substitution: one player enters a team in place of another.
 */
#[Fillable(['game_match_team_id', 'player_in_id', 'player_out_id'])]
class Substitution extends Model
{
    /**
     * The team the substitution belongs to.
     *
     * @return BelongsTo<GameMatchTeam, $this>
     */
    public function gameMatchTeam(): BelongsTo
    {
        return $this->belongsTo(GameMatchTeam::class);
    }
}
