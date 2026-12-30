<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable(['code', 'name'])]
class Position extends Model
{
    /** The code of the goalkeeper position; each team plays with one. */
    public const GOALKEEPER = 'GK';

    /**
     * The players that hold this position.
     *
     * @return BelongsToMany<Player, $this>
     */
    public function players(): BelongsToMany
    {
        return $this->belongsToMany(Player::class, 'player_positions');
    }
}
