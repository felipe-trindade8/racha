<?php

namespace App\Services;

use App\Enums\AttendanceStatusEnum;
use App\Enums\GameMatchStatusEnum;
use App\Enums\PlayerStatusEnum;
use App\Models\GameMatch;
use App\Models\GameMatchTeam;
use App\Models\Player;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Generates a match's two rosters from the players who confirmed they are
 * available. Players with an overdue monthly payment do not play.
 *
 * The players with less play time start, up to seven per team; the others wait on
 * the bench. Starters and bench are split separately, so the teams are balanced
 * from the first half on. Team sizes differ by at most one. Within that, each
 * split first brings the average ratings as close as it can and then, among
 * equally close splits, spreads the preferred positions between the teams.
 */
class TeamBalanceService
{
    private const MINIMUM_PLAYERS = 2;

    public function __construct(
        private readonly PlayTimeService $playTimeService,
        private readonly FinancialTransactionService $financialTransactionService,
    ) {}

    /**
     * Replace both rosters of a planned match with a balanced split,
     * discarding its substitutions.
     *
     * @throws ValidationException when the match is finished or fewer than two
     *                             players are available.
     */
    public function generate(GameMatch $match): GameMatch
    {
        if ($match->status === GameMatchStatusEnum::Finished) {
            throw ValidationException::withMessages([
                'status' => 'Teams cannot be generated for a finished match.',
            ]);
        }

        $players = $this->availablePlayers($match);

        if ($players->count() < self::MINIMUM_PLAYERS) {
            throw ValidationException::withMessages([
                'players' => 'At least two available players are needed to generate the teams.',
            ]);
        }

        // Less play time first; equal play time keeps the confirmation order.
        $halves = $this->playTimeService->halves($players->modelKeys());
        $queue = $players->sortBy(fn (Player $player): int => $halves[$player->id])->values()->all();

        $startersCount = 2 * GameMatchTeam::MAX_STARTERS;
        $starters = $this->split(array_slice($queue, 0, $startersCount));
        $bench = $this->split(array_slice($queue, $startersCount));

        // Hand each bench to the team that leaves the full rosters closer.
        if ($this->fullImbalance($starters, array_reverse($bench)) < $this->fullImbalance($starters, $bench)) {
            $bench = array_reverse($bench);
        }

        return DB::transaction(function () use ($match, $starters, $bench, $queue): GameMatch {
            foreach ([$match->teamA, $match->teamB] as $side => $team) {
                // Stored in queue order, which breaks ties at half time.
                $benchInOrder = array_values(array_filter(
                    $queue,
                    fn (Player $player): bool => in_array($player, $bench[$side], true),
                ));

                $this->replaceRoster($team, $starters[$side], $benchInOrder);
            }

            return $match;
        });
    }

    /**
     * Split the players into two balanced teams.
     *
     * Deals them by rating in A-B-B-A order, then keeps applying the swap that
     * improves the balance the most until none does. Each swap strictly lowers
     * the imbalance, so the search always ends, and the same input always gives
     * the same teams.
     *
     * @param  list<Player>  $players
     * @return array{list<Player>, list<Player>}
     */
    public function split(array $players): array
    {
        usort($players, fn (Player $a, Player $b): int => [$b->rating, $a->id] <=> [$a->rating, $b->id]);

        $teams = [[], []];
        foreach ($players as $index => $player) {
            $teams[in_array($index % 4, [0, 3], true) ? 0 : 1][] = $player;
        }

        while (($improved = $this->bestSwap($teams)) !== null) {
            $teams = $improved;
        }

        return $teams;
    }

    /**
     * The teams after the single swap that improves the balance the most, or
     * null when no swap improves it.
     *
     * @param  array{list<Player>, list<Player>}  $teams
     * @return array{list<Player>, list<Player>}|null
     */
    private function bestSwap(array $teams): ?array
    {
        $best = null;
        $lowest = $this->imbalance($teams);

        foreach ($teams[0] as $a => $playerA) {
            foreach ($teams[1] as $b => $playerB) {
                $candidate = $teams;
                $candidate[0][$a] = $playerB;
                $candidate[1][$b] = $playerA;

                $imbalance = $this->imbalance($candidate);

                if ($imbalance < $lowest) {
                    $best = $candidate;
                    $lowest = $imbalance;
                }
            }
        }

        return $best;
    }

    /**
     * How unbalanced the teams are, as [rating gap, position gap]; PHP compares
     * the pairs in that order, so ratings always take precedence.
     *
     * The rating gap is the difference between the averages multiplied by both
     * team sizes, which keeps the comparison in exact integers.
     *
     * @param  array{list<Player>, list<Player>}  $teams
     * @return array{int, int}
     */
    private function imbalance(array $teams): array
    {
        [$teamA, $teamB] = $teams;

        $ratingGap = abs(
            $this->totalRating($teamA) * count($teamB) - $this->totalRating($teamB) * count($teamA),
        );

        $positions = [];
        foreach ([[$teamA, 1], [$teamB, -1]] as [$team, $sign]) {
            foreach ($team as $player) {
                foreach ($player->positions as $position) {
                    $positions[$position->id] = ($positions[$position->id] ?? 0) + $sign;
                }
            }
        }

        return [$ratingGap, array_sum(array_map(abs(...), $positions))];
    }

    /**
     * The imbalance of the full rosters, starters and bench together.
     *
     * @param  array{list<Player>, list<Player>}  $starters
     * @param  array{list<Player>, list<Player>}  $bench
     * @return array{int, int}
     */
    private function fullImbalance(array $starters, array $bench): array
    {
        return $this->imbalance([
            [...$starters[0], ...$bench[0]],
            [...$starters[1], ...$bench[1]],
        ]);
    }

    /**
     * @param  list<Player>  $team
     */
    private function totalRating(array $team): int
    {
        return array_sum(array_map(fn (Player $player): int => $player->rating, $team));
    }

    /**
     * The active players confirmed as available for the match and without an
     * overdue monthly payment, in the order they confirmed.
     *
     * @return Collection<int, Player>
     */
    private function availablePlayers(GameMatch $match): Collection
    {
        $players = Player::query()
            ->join('attendances', 'attendances.player_id', '=', 'players.id')
            ->where('attendances.game_match_id', $match->id)
            ->where('attendances.confirmed', true)
            ->where('attendances.status', AttendanceStatusEnum::Available)
            ->where('players.status', PlayerStatusEnum::Active)
            ->with('positions')
            ->orderBy('attendances.id')
            ->get(['players.id', 'players.rating']);

        return $players->except($this->financialTransactionService->overduePlayerIds($players->modelKeys()));
    }

    /**
     * Replace a team's roster, lining each player up in their first preferred
     * position.
     *
     * @param  list<Player>  $starters
     * @param  list<Player>  $bench
     */
    private function replaceRoster(GameMatchTeam $team, array $starters, array $bench): void
    {
        $team->substitutions()->delete();
        $team->teamPlayers()->delete();

        foreach ([...$starters, ...$bench] as $index => $player) {
            $team->teamPlayers()->create([
                'player_id' => $player->id,
                'position_id' => $player->positions->min('id'),
                'is_starter' => $index < count($starters),
            ]);
        }
    }
}
