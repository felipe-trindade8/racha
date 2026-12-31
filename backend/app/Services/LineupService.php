<?php

namespace App\Services;

use App\Enums\FormationEnum;
use App\Enums\GameMatchStatusEnum;
use App\Models\GameMatch;
use App\Models\GameMatchTeam;
use App\Models\Position;
use App\Models\TeamPlayer;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Records how an administrator lines both teams of a match up.
 */
class LineupService
{
    public function __construct(private readonly TeamBalanceService $teamBalanceService) {}

    /**
     * Replace the formations and rosters of both teams.
     *
     * A player with a slot starts, in the position the formation gives it; the
     * others wait on the bench. Players left out leave the match, and
     * substitutions the new lineup makes impossible are removed.
     *
     * Expected shape:
     *   [
     *     ['id' => int, 'formation' => string, 'players' => [
     *       ['player_id' => int, 'slot' => ?int],
     *       ...
     *     ]],
     *     ['id' => int, 'formation' => string, 'players' => [...]],
     *   ]
     *
     * @param  list<array{id: int, formation: string, players: list<array{player_id: int, slot: int|null}>}>  $teams
     *
     * @throws ValidationException when the match is not planned, the teams are not
     *                             its own, two players share a slot or an added
     *                             player cannot play.
     */
    public function save(GameMatch $match, array $teams): GameMatch
    {
        if ($match->status !== GameMatchStatusEnum::Planned) {
            throw ValidationException::withMessages([
                'status' => __('The lineup of a finished or cancelled match cannot be changed. Reopen it first.'),
            ]);
        }

        $match->load(['teams.teamPlayers', 'teams.substitutions']);
        $roster = $match->teams->toBase()->flatMap(fn (GameMatchTeam $team) => $team->teamPlayers)->keyBy('player_id');

        $this->validate($match, $teams, $roster);

        $positions = Position::query()->pluck('id', 'code');

        return DB::transaction(function () use ($match, $teams, $roster, $positions): GameMatch {
            $kept = array_merge(...array_map(fn (array $team): array => array_column($team['players'], 'player_id'), $teams));
            TeamPlayer::query()->whereKey($roster->except($kept)->pluck('id'))->delete();

            foreach ($teams as $team) {
                $formation = FormationEnum::from($team['formation']);
                $match->teams->find($team['id'])->update(['formation' => $formation]);

                foreach ($team['players'] as $player) {
                    $slot = $player['slot'];

                    // Existing rows are kept, as they may hold a match rating.
                    ($roster->get($player['player_id']) ?? new TeamPlayer(['player_id' => $player['player_id']]))
                        ->fill([
                            'game_match_team_id' => $team['id'],
                            'position_id' => $slot === null ? null : $positions->get($formation->positionCode($slot)),
                            'slot' => $slot,
                            'is_starter' => $slot !== null,
                        ])
                        ->save();
                }

                $this->removeImpossibleSubstitutions($match->teams->find($team['id']), $team['players']);
            }

            return $match;
        });
    }

    /**
     * @param  list<array{id: int, formation: string, players: list<array{player_id: int, slot: int|null}>}>  $teams
     * @param  Collection<int, TeamPlayer>  $roster
     *
     * @throws ValidationException
     */
    private function validate(GameMatch $match, array $teams, Collection $roster): void
    {
        if (array_diff($match->teams->modelKeys(), array_column($teams, 'id')) !== []) {
            throw ValidationException::withMessages(['teams' => __('The teams must be the two of this match.')]);
        }

        foreach ($teams as $team) {
            $slots = array_filter(array_column($team['players'], 'slot'), fn (?int $slot): bool => $slot !== null);

            if (count($slots) !== count(array_unique($slots))) {
                throw ValidationException::withMessages(['teams' => __('Two players of a team cannot share a slot.')]);
            }
        }

        $added = collect($teams)
            ->flatMap(fn (array $team): array => array_column($team['players'], 'player_id'))
            ->diff($roster->keys());

        if ($added->diff($this->teamBalanceService->availablePlayers($match)->modelKeys())->isNotEmpty()) {
            throw ValidationException::withMessages([
                'teams' => __('Only active players confirmed as available, without an overdue monthly payment, can be added.'),
            ]);
        }
    }

    /**
     * Remove the team's substitutions that no longer bring a bench player on for
     * a starter.
     *
     * @param  list<array{player_id: int, slot: int|null}>  $players
     */
    private function removeImpossibleSubstitutions(GameMatchTeam $team, array $players): void
    {
        [$starters, $bench] = collect($players)
            ->partition(fn (array $player): bool => $player['slot'] !== null)
            ->map(fn (Collection $group): Collection => $group->pluck('player_id'));

        $team->substitutions()
            ->where(fn ($query) => $query
                ->whereNotIn('player_in_id', $bench)
                ->orWhereNotIn('player_out_id', $starters))
            ->delete();
    }
}
