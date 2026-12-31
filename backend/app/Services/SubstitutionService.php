<?php

namespace App\Services;

use App\Enums\GameMatchStatusEnum;
use App\Models\GameMatch;
use App\Models\Player;
use App\Models\Position;
use App\Models\Substitution;
use App\Models\TeamPlayer;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Suggests and records a match's half-time substitutions.
 *
 * Whoever enters is an available player who is not starting, on either team or
 * none. Entering puts them on the bench of the team they play for, so they can be
 * rated; no longer entering takes them off it.
 */
class SubstitutionService
{
    public function __construct(
        private readonly PlayTimeService $playTimeService,
        private readonly TeamBalanceService $teamBalanceService,
    ) {}

    /**
     * Suggest the half-time substitutions of both teams, without storing them.
     *
     * The candidates enter in the order of TeamBalanceService::queue(). Each one
     * replaces the starter of either team with the most play time; ties go to the
     * closest rating, then to the closest teams, and then to a shared position.
     * The goalkeeper only leaves for another one, or when nobody else is left to
     * leave.
     *
     * @return Collection<int, Substitution>
     *
     * @throws ValidationException when the match is not planned.
     */
    public function suggest(GameMatch $match): Collection
    {
        $this->ensureMatchIsOpen($match);

        $match->load(['teams.teamPlayers.player.positions', 'teams.teamPlayers.position']);
        $starters = $match->teams->toBase()->flatMap->teamPlayers->where('is_starter', true)->keyBy('player_id');
        $halves = $this->playTimeService->halves($starters->keys()->all());

        $available = $this->teamBalanceService->availablePlayers($match);
        $queue = $this->teamBalanceService->queue(
            $available->except($starters->keys()->all()),
            $this->teamBalanceService->lostPlace($match, $available),
        );

        // Kept up to date as players enter, to tell how close the teams get.
        $ratings = $starters->groupBy('game_match_team_id')->map(
            fn (Collection $team): array => ['total' => $team->sum('player.rating'), 'size' => $team->count()],
        );

        return collect($queue)->take($starters->count())->map(function (Player $in) use (&$starters, $halves, $ratings): Substitution {
            $isGoalkeeper = $in->positions->contains('code', Position::GOALKEEPER);
            $out = $starters
                ->sortBy(fn (TeamPlayer $starter): array => [
                    $starter->position?->code === Position::GOALKEEPER && ! $isGoalkeeper ? 1 : 0,
                    -$halves[$starter->player_id],
                    abs($starter->player->rating - $in->rating),
                    $this->ratingGap($ratings, $starter->game_match_team_id, $in->rating - $starter->player->rating),
                    $starter->player->positions->intersect($in->positions)->isEmpty() ? 1 : 0,
                    $starter->id,
                ])
                ->first();

            $starters = $starters->except([$out->player_id]);
            $team = $ratings[$out->game_match_team_id];
            $team['total'] += $in->rating - $out->player->rating;
            $ratings[$out->game_match_team_id] = $team;

            return new Substitution([
                'game_match_team_id' => $out->game_match_team_id,
                'player_in_id' => $in->id,
                'player_out_id' => $out->player_id,
            ]);
        });
    }

    /**
     * Replace the match's substitutions with the given ones.
     *
     * Expected shape: [['player_in_id' => int, 'player_out_id' => int], ...]
     *
     * @param  list<array{player_in_id: int, player_out_id: int}>  $substitutions
     *
     * @throws ValidationException when the match is not planned or a pair is not an
     *                             available player replacing a starter.
     */
    public function save(GameMatch $match, array $substitutions): GameMatch
    {
        $this->ensureMatchIsOpen($match);

        $match->load(['teams.teamPlayers', 'teams.substitutions']);
        $teamIds = $match->teams->modelKeys();
        $starters = $match->teams->toBase()->flatMap->teamPlayers->where('is_starter', true)->keyBy('player_id');
        $previous = $match->teams->toBase()->flatMap->substitutions->pluck('player_in_id');

        // Whoever already enters may stay, even if they could not be chosen today.
        $candidates = collect($this->teamBalanceService->availablePlayers($match)->modelKeys())
            ->merge($previous)
            ->diff($starters->keys());

        $rows = array_map(function (array $substitution) use ($starters, $candidates): array {
            $out = $starters->get($substitution['player_out_id']);

            if ($out === null || ! $candidates->contains($substitution['player_in_id'])) {
                throw ValidationException::withMessages([
                    'substitutions' => __('Each substitution must replace a starter with an available player who is not starting.'),
                ]);
            }

            return ['game_match_team_id' => $out->game_match_team_id, ...$substitution];
        }, $substitutions);

        return DB::transaction(function () use ($match, $teamIds, $previous, $rows): GameMatch {
            Substitution::whereIn('game_match_team_id', $teamIds)->delete();
            TeamPlayer::query()
                ->whereIn('game_match_team_id', $teamIds)
                ->where('is_starter', false)
                ->whereIn('player_id', $previous->diff(array_column($rows, 'player_in_id')))
                ->delete();

            foreach ($rows as $row) {
                Substitution::create($row);
                TeamPlayer::query()
                    ->whereIn('game_match_team_id', $teamIds)
                    ->firstOrNew(['player_id' => $row['player_in_id']])
                    ->fill(['game_match_team_id' => $row['game_match_team_id'], 'is_starter' => false])
                    ->save();
            }

            return $match;
        });
    }

    /**
     * The difference between the teams' average ratings after one of them changes
     * its total, multiplied by both sizes to stay in exact integers.
     *
     * @param  Collection<int, array{total: int, size: int}>  $ratings  by team
     */
    private function ratingGap(Collection $ratings, int $teamId, int $change): int
    {
        $rival = $ratings->except($teamId)->first() ?? ['total' => 0, 'size' => 0];

        return abs(($ratings[$teamId]['total'] + $change) * $rival['size'] - $rival['total'] * $ratings[$teamId]['size']);
    }

    /**
     * A finished match is settled, as its substitutions count as play time, and a
     * cancelled one has none.
     *
     * @throws ValidationException
     */
    private function ensureMatchIsOpen(GameMatch $match): void
    {
        if ($match->status !== GameMatchStatusEnum::Planned) {
            throw ValidationException::withMessages([
                'status' => __('Substitutions cannot be changed on a finished or cancelled match. Reopen it first.'),
            ]);
        }
    }
}
