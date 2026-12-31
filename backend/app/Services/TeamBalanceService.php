<?php

namespace App\Services;

use App\Enums\AttendanceArrivalEnum;
use App\Enums\AttendanceStatusEnum;
use App\Enums\GameMatchStatusEnum;
use App\Enums\PlayerStatusEnum;
use App\Models\GameMatch;
use App\Models\GameMatchTeam;
use App\Models\Player;
use App\Models\Position;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Generates a match's two rosters from the players who confirmed they are
 * available. Players with an overdue monthly payment do not play.
 *
 * The players with less play time start, up to seven per team; the others wait on
 * the bench. Whoever is late or missed the previous match goes behind everyone
 * else, and guests behind them. Each team starts with a goalkeeper when two are available.
 *
 * Starters and bench are split separately, so the teams are balanced from the
 * first half on. Team sizes differ by at most one. Within that, each split first
 * gives both teams a goalkeeper, then brings the average ratings as close as it
 * can and then, among equally close splits, spreads the preferred positions
 * between the teams.
 */
class TeamBalanceService
{
    private const MINIMUM_PLAYERS = 2;

    public function __construct(
        private readonly PlayTimeService $playTimeService,
        private readonly FinancialTransactionService $financialTransactionService,
        private readonly AttendanceService $attendanceService,
    ) {}

    /**
     * Replace both rosters of a planned match with a balanced split,
     * discarding its substitutions.
     *
     * @throws ValidationException when the match is not planned or fewer than
     *                             two players are available.
     */
    public function generate(GameMatch $match): GameMatch
    {
        if ($match->status !== GameMatchStatusEnum::Planned) {
            throw ValidationException::withMessages([
                'status' => __('Teams cannot be generated for a finished or cancelled match.'),
            ]);
        }

        $players = $this->availablePlayers($match);

        if ($players->count() < self::MINIMUM_PLAYERS) {
            throw ValidationException::withMessages([
                'players' => __('At least two available players are needed to generate the teams.'),
            ]);
        }

        // Whoever lost the starting place goes behind, and guests last: they only
        // complete the teams. Within each group, less play time first; equal play time keeps the confirmation order.
        $halves = $this->playTimeService->halves($players->modelKeys());
        $lostPlace = [
            ...$players->where('arrival', AttendanceArrivalEnum::Late->value)->modelKeys(),
            ...$this->attendanceService->absentFromPreviousMatch($match, $players->modelKeys()),
        ];
        $queue = $players
            ->sortBy(fn (Player $player): array => [
                $player->is_guest,
                in_array($player->id, $lostPlace, true) ? 1 : 0,
                $halves[$player->id],
            ])
            ->values()
            ->all();

        [$first, $rest] = $this->pickStarters($queue, $lostPlace);
        $starters = $this->split($first);
        $bench = $this->split($rest);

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
     * Take the starters of both teams from the front of the queue, bringing
     * forward waiting goalkeepers until there is one per team.
     *
     * A goalkeeper who is a guest or lost the starting place is not brought forward: anyone
     * can fill in.
     *
     * @param  list<Player>  $queue
     * @param  list<int>  $lostPlace
     * @return array{list<Player>, list<Player>} starters and bench
     */
    private function pickStarters(array $queue, array $lostPlace): array
    {
        $starters = array_slice($queue, 0, 2 * GameMatchTeam::MAX_STARTERS);
        $bench = array_slice($queue, count($starters));

        $missing = 2 - count(array_filter($starters, $this->isGoalkeeper(...)));
        $waiting = array_filter(
            $bench,
            fn (Player $player): bool => $this->isGoalkeeper($player)
                && ! $player->is_guest
                && ! in_array($player->id, $lostPlace, true),
        );

        foreach (array_slice($waiting, 0, max(0, $missing)) as $goalkeeper) {
            // The last outfield starter in the queue gives up the place.
            $outfield = array_filter($starters, fn (Player $player): bool => ! $this->isGoalkeeper($player));
            $index = array_key_last($outfield);

            $bench[array_search($goalkeeper, $bench, true)] = $starters[$index];
            $starters[$index] = $goalkeeper;
        }

        return [$starters, $bench];
    }

    private function isGoalkeeper(Player $player): bool
    {
        return $player->positions->contains('code', Position::GOALKEEPER);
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
     * How unbalanced the teams are, as [teams without a goalkeeper, rating gap,
     * position gap]; PHP compares them in that order, so a goalkeeper on each
     * team comes first and ratings take precedence over positions.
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

        $withoutGoalkeeper = count(array_filter(
            $teams,
            fn (array $team): bool => ! array_any($team, $this->isGoalkeeper(...)),
        ));

        return [$withoutGoalkeeper, $ratingGap, array_sum(array_map(abs(...), $positions))];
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
     * The active players confirmed as available for the match, except no-shows
     * and those with an overdue monthly payment, in the order they confirmed.
     * Each carries the `arrival` of their attendance.
     *
     * @return Collection<int, Player>
     */
    public function availablePlayers(GameMatch $match): Collection
    {
        $players = Player::query()
            ->join('attendances', 'attendances.player_id', '=', 'players.id')
            ->where('attendances.game_match_id', $match->id)
            ->where('attendances.confirmed', true)
            ->where('attendances.status', AttendanceStatusEnum::Available)
            ->where('attendances.arrival', '!=', AttendanceArrivalEnum::Absent)
            ->where('players.status', PlayerStatusEnum::Active)
            ->with('positions')
            ->orderBy('attendances.id')
            ->get(['players.id', 'players.rating', 'players.is_guest', 'attendances.arrival']);

        return $players->except($this->financialTransactionService->overduePlayerIds($players->modelKeys()));
    }

    /**
     * Replace a team's roster. One starter lines up as goalkeeper, preferably
     * who plays nowhere else; the others in their first preferred position,
     * outfield when they have one.
     *
     * @param  list<Player>  $starters
     * @param  list<Player>  $bench
     */
    private function replaceRoster(GameMatchTeam $team, array $starters, array $bench): void
    {
        $team->substitutions()->delete();
        $team->teamPlayers()->delete();

        $goalkeeper = collect($starters)
            ->filter($this->isGoalkeeper(...))
            ->sortBy(fn (Player $player): int => $player->positions->count())
            ->first();

        foreach ([...$starters, ...$bench] as $index => $player) {
            [$goal, $outfield] = $player->positions->sortBy('id')->partition('code', Position::GOALKEEPER);
            $position = $player === $goalkeeper ? $goal->first() : ($outfield->first() ?? $goal->first());

            $team->teamPlayers()->create([
                'player_id' => $player->id,
                'position_id' => $position?->id,
                'is_starter' => $index < count($starters),
            ]);
        }
    }
}
