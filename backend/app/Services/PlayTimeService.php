<?php

namespace App\Services;

use App\Enums\GameMatchStatusEnum;
use App\Models\Substitution;
use App\Models\TeamPlayer;

/**
 * Measures how much each player has played, in halves over finished matches.
 *
 * A starter plays both halves, or one when replaced at half time; a substitute
 * who enters plays one; whoever stays on the bench plays none.
 */
class PlayTimeService
{
    private const HALVES_PER_MATCH = 2;

    /**
     * The halves played by each of the given players, keyed by player id.
     *
     * @param  list<int>  $playerIds
     * @return array<int, int>
     */
    public function halves(array $playerIds): array
    {
        $starts = TeamPlayer::query()
            ->join('game_match_teams', 'game_match_teams.id', '=', 'team_players.game_match_team_id')
            ->join('game_matches', 'game_matches.id', '=', 'game_match_teams.game_match_id')
            ->where('game_matches.status', GameMatchStatusEnum::Finished)
            ->where('team_players.is_starter', true)
            ->whereIn('team_players.player_id', $playerIds)
            ->groupBy('team_players.player_id')
            ->selectRaw('team_players.player_id, count(*) as total')
            ->pluck('total', 'player_id');

        $entered = $this->substitutions('player_in_id', $playerIds);
        $left = $this->substitutions('player_out_id', $playerIds);

        $halves = [];
        foreach ($playerIds as $id) {
            $halves[$id] = self::HALVES_PER_MATCH * (int) ($starts[$id] ?? 0)
                + ($entered[$id] ?? 0)
                - ($left[$id] ?? 0);
        }

        return $halves;
    }

    /**
     * How many times each player entered or left at half time.
     *
     * @param  'player_in_id'|'player_out_id'  $column
     * @param  list<int>  $playerIds
     * @return array<int, int>
     */
    private function substitutions(string $column, array $playerIds): array
    {
        return Substitution::query()
            ->join('game_match_teams', 'game_match_teams.id', '=', 'substitutions.game_match_team_id')
            ->join('game_matches', 'game_matches.id', '=', 'game_match_teams.game_match_id')
            ->where('game_matches.status', GameMatchStatusEnum::Finished)
            ->whereIn("substitutions.{$column}", $playerIds)
            ->groupBy("substitutions.{$column}")
            ->selectRaw("substitutions.{$column}, count(*) as total")
            ->pluck('total', $column)
            ->map(fn (int|string $total): int => (int) $total)
            ->all();
    }
}
