<?php

namespace App\Http\Resources;

use App\Models\Substitution;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Substitution
 */
class SubstitutionResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * Carries no id because it also represents suggestions, which are not
     * stored. Keys are camelCase per the API conventions in architecture.md.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'gameMatchTeamId' => $this->game_match_team_id,
            'playerInId' => $this->player_in_id,
            'playerOutId' => $this->player_out_id,
            // Only in suggestions: whether a draw chose who leaves.
            'isDrawn' => $this->whenHas('is_drawn'),
        ];
    }
}
