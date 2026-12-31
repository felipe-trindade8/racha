<?php

namespace App\Services;

use App\Enums\GameMatchStatusEnum;
use App\Models\GameMatch;
use App\Models\GameMatchTeam;
use App\Models\Position;
use App\Models\Substitution;
use App\Models\TeamPlayer;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Suggests and records a match's half-time substitutions.
 */
class SubstitutionService
{
    public function __construct(private readonly PlayTimeService $playTimeService) {}

    /**
     * Suggest the half-time substitutions of both teams, without storing them.
     *
     * The bench enters in queue order, less play time first and guests last. Each one replaces
     * the starter with the most play time; ties go to the closest rating, which
     * keeps the teams balanced, and then to a shared position. The goalkeeper
     * only leaves for another one, or when nobody else is left to leave.
     *
     * @return Collection<int, Substitution>
     *
     * @throws ValidationException when the match is not planned.
     */
    public function suggest(GameMatch $match): Collection
    {
        $this->ensureMatchIsOpen($match);

        $match->load(['teams.teamPlayers.player.positions', 'teams.teamPlayers.position']);
        $halves = $this->playTimeService->halves(
            $match->teams->flatMap->teamPlayers->pluck('player_id')->all(),
        );

        return $match->teams
            ->toBase()
            ->flatMap(fn (GameMatchTeam $team): array => $this->suggestForTeam($team, $halves));
    }

    /**
     * Replace the match's substitutions with the given ones.
     *
     * Expected shape: [['player_in_id' => int, 'player_out_id' => int], ...]
     *
     * @param  list<array{player_in_id: int, player_out_id: int}>  $substitutions
     *
     * @throws ValidationException when the match is not planned or a pair is not a
     *                             bench player replacing a starter of their team.
     */
    public function save(GameMatch $match, array $substitutions): GameMatch
    {
        $this->ensureMatchIsOpen($match);

        $match->load('teams.teamPlayers');
        $roster = $match->teams->flatMap->teamPlayers->keyBy('player_id');

        $rows = array_map(function (array $substitution) use ($roster): array {
            $in = $roster->get($substitution['player_in_id']);
            $out = $roster->get($substitution['player_out_id']);

            if (
                $in === null || $in->is_starter
                || $out === null || ! $out->is_starter
                || $in->game_match_team_id !== $out->game_match_team_id
            ) {
                throw ValidationException::withMessages([
                    'substitutions' => __('Each substitution must replace a starter with a bench player of the same team.'),
                ]);
            }

            return [
                'game_match_team_id' => $in->game_match_team_id,
                'player_in_id' => $in->player_id,
                'player_out_id' => $out->player_id,
            ];
        }, $substitutions);

        return DB::transaction(function () use ($match, $rows): GameMatch {
            Substitution::whereIn('game_match_team_id', $match->teams->modelKeys())->delete();

            foreach ($rows as $row) {
                Substitution::create($row);
            }

            return $match;
        });
    }

    /**
     * @param  array<int, int>  $halves
     * @return list<Substitution>
     */
    private function suggestForTeam(GameMatchTeam $team, array $halves): array
    {
        [$starters, $bench] = $team->teamPlayers->partition(
            fn (TeamPlayer $teamPlayer): bool => $teamPlayer->is_starter,
        );

        // Rosters are generated in queue order, so the id breaks the ties.
        $queue = $bench->sortBy(
            fn (TeamPlayer $teamPlayer): array => [$teamPlayer->player->is_guest, $halves[$teamPlayer->player_id], $teamPlayer->id],
        );

        $suggestions = [];
        foreach ($queue->take($starters->count()) as $in) {
            $isGoalkeeper = $in->player->positions->contains('code', Position::GOALKEEPER);
            $out = $starters
                ->sortBy(fn (TeamPlayer $starter): array => [
                    $starter->position?->code === Position::GOALKEEPER && ! $isGoalkeeper ? 1 : 0,
                    -$halves[$starter->player_id],
                    abs($starter->player->rating - $in->player->rating),
                    $starter->player->positions->intersect($in->player->positions)->isEmpty() ? 1 : 0,
                    $starter->id,
                ])
                ->first();

            $starters = $starters->except([$out->id]);
            $suggestions[] = new Substitution([
                'game_match_team_id' => $team->id,
                'player_in_id' => $in->player_id,
                'player_out_id' => $out->player_id,
            ]);
        }

        return $suggestions;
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
