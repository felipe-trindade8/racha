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
        private readonly RotationService $rotationService,
        private readonly TeamBalanceService $teamBalanceService,
    ) {}

    /**
     * Suggest the half-time substitutions of both teams, without storing them.
     *
     * As many players enter as possible, in the order of
     * TeamBalanceService::queue(). The rotation scale of the second half decides
     * who leaves among the starters, except for who is in goal, only replaced by
     * someone who plays nowhere else. Each one entering then replaces the closest
     * rating; ties go to the closest teams and then to a shared position.
     *
     * Each suggestion tells in `is_drawn` whether a draw chose who leaves.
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
        [$inGoal, $outfield] = $starters->partition(fn (TeamPlayer $starter): bool => $starter->isInGoal());

        $available = $this->teamBalanceService->availablePlayers($match);
        $queue = collect($this->teamBalanceService->queue(
            $match,
            $available->except($starters->keys()->all()),
            $this->teamBalanceService->lostPlace($match, $available),
        ));
        $goalkeepers = $queue
            ->filter(fn (Player $player): bool => $player->positions->pluck('code')->all() === [Position::GOALKEEPER])
            ->take($inGoal->count());
        $entering = $queue->diffKeys($goalkeepers)->take($outfield->count());

        // Kept up to date as players enter, to tell how close the teams get.
        $ratings = $starters->groupBy('game_match_team_id')->map(
            fn (Collection $team): array => ['total' => $team->sum('player.rating'), 'size' => $team->count()],
        );

        return $this->pair($goalkeepers, $inGoal, $ratings)
            ->concat($this->pair($entering, $this->leaving($match, $outfield, $entering->count()), $ratings));
    }

    /**
     * The starters whose turn it is to sit out the second half, flagged with
     * `is_drawn` when one who stays had an equal turn.
     *
     * @param  Collection<int, TeamPlayer>  $starters
     * @return Collection<int, TeamPlayer>
     */
    private function leaving(GameMatch $match, Collection $starters, int $count): Collection
    {
        $half = RotationService::SECOND_HALF;
        $turns = array_map(
            fn (RotationStanding $standing): array => $standing->turn($half),
            $this->rotationService->standings($starters->pluck('player_id')->all(), $match),
        );
        $sorted = $starters->sortBy(fn (TeamPlayer $starter): array => [
            ...$turns[$starter->player_id],
            $this->rotationService->draw($match, $half, $starter->player_id),
        ]);
        $staying = $sorted->skip($count)->map(fn (TeamPlayer $starter): array => $turns[$starter->player_id]);

        return $sorted->take($count)->each(
            fn (TeamPlayer $starter) => $starter->setAttribute('is_drawn', $staying->contains($turns[$starter->player_id])),
        );
    }

    /**
     * Choose whom each player entering replaces.
     *
     * @param  Collection<int, Player>  $entering
     * @param  Collection<int, TeamPlayer>  $leaving
     * @param  Collection<int, array{total: int, size: int}>  $ratings  by team
     * @return Collection<int, Substitution>
     */
    private function pair(Collection $entering, Collection $leaving, Collection $ratings): Collection
    {
        return $entering->values()->map(function (Player $in) use (&$leaving, $ratings): Substitution {
            $out = $leaving
                ->sortBy(fn (TeamPlayer $starter): array => [
                    abs($starter->player->rating - $in->rating),
                    $this->ratingGap($ratings, $starter->game_match_team_id, $in->rating - $starter->player->rating),
                    $starter->player->positions->intersect($in->positions)->isEmpty() ? 1 : 0,
                    $starter->id,
                ])
                ->first();

            $leaving = $leaving->reject(fn (TeamPlayer $starter): bool => $starter->is($out));
            $team = $ratings[$out->game_match_team_id];
            $team['total'] += $in->rating - $out->player->rating;
            $ratings[$out->game_match_team_id] = $team;

            return (new Substitution([
                'game_match_team_id' => $out->game_match_team_id,
                'player_in_id' => $in->id,
                'player_out_id' => $out->player_id,
            ]))->setAttribute('is_drawn', (bool) $out->is_drawn);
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
