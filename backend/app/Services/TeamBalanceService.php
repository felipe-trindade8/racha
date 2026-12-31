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
 * Up to seven players start on each team; the others stay out of both, as
 * candidates to enter at half time (see SubstitutionService). Guests sit out
 * first, then late players and those who missed the previous match, and then the
 * rotation scale decides (see RotationService). Each team starts with a goalkeeper
 * when two are available, whatever their turn.
 *
 * Team sizes differ by at most one. Within that, the split first gives both teams
 * a goalkeeper, then brings the average ratings as close as it can and then,
 * among equally close splits, spreads the preferred positions between the teams.
 */
class TeamBalanceService
{
    private const MINIMUM_PLAYERS = 2;

    public function __construct(
        private readonly RotationService $rotationService,
        private readonly FinancialTransactionService $financialTransactionService,
        private readonly AttendanceService $attendanceService,
    ) {}

    /**
     * Replace both rosters of a planned match with a balanced split of the
     * starters, discarding its substitutions.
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

        // A new draw every time; only the players tied for the last places depend on it.
        $match->draw_seed = random_int(1, 2 ** 31 - 1);

        $lostPlace = $this->lostPlace($match, $players);
        [$goalkeepers, $outfield, $sitting] = $this->pickStarters($this->queue($match, $players, $lostPlace), $lostPlace);
        $teams = $this->split([...$goalkeepers, ...$outfield]);

        return DB::transaction(function () use ($match, $teams, $outfield, $sitting): GameMatch {
            $match->drawn_out = collect($sitting)
                ->whereIn('turn', array_column($outfield, 'turn'))
                ->pluck('id')
                ->all();
            $match->save();

            foreach ([$match->teamA, $match->teamB] as $side => $team) {
                $this->replaceRoster($team, $teams[$side]);
            }

            return $match;
        });
    }

    /**
     * Who loses the starting place: late players and those who missed the
     * previous match.
     *
     * @param  Collection<int, Player>  $players  from availablePlayers()
     * @return list<int>
     */
    public function lostPlace(GameMatch $match, Collection $players): array
    {
        return [
            ...$players->where('arrival', AttendanceArrivalEnum::Late->value)->modelKeys(),
            ...$this->attendanceService->absentFromPreviousMatch($match, $players->modelKeys()),
        ];
    }

    /**
     * The order in which the players get to play: whoever lost the starting place
     * goes behind, and guests last, as they only complete the teams. Within each
     * group, whose turn to sit out the first half is furthest away goes first, and
     * a draw decides between equal ones.
     *
     * Each player gets a `turn` attribute, equal for those only the draw sets apart.
     *
     * @param  Collection<int, Player>  $players  from availablePlayers()
     * @param  list<int>  $lostPlace
     * @return list<Player>
     */
    public function queue(GameMatch $match, Collection $players, array $lostPlace): array
    {
        $standings = $this->rotationService->standings($players->modelKeys(), $match);

        return $players
            ->each(fn (Player $player) => $player->setAttribute('turn', [
                $player->is_guest ? 0 : 1,
                in_array($player->id, $lostPlace, true) ? 0 : 1,
                ...$standings[$player->id]->turn(RotationService::FIRST_HALF),
            ]))
            ->sortByDesc(fn (Player $player): array => [
                ...$player->turn,
                $this->rotationService->draw($match, RotationService::FIRST_HALF, $player->id),
            ])
            ->values()
            ->all();
    }

    /**
     * Take the starters of both teams from the front of the queue, after one
     * goalkeeper for each, whatever their place in it.
     *
     * A goalkeeper who is a guest or lost the starting place is not brought
     * forward: anyone can fill in.
     *
     * @param  list<Player>  $queue
     * @param  list<int>  $lostPlace
     * @return array{list<Player>, list<Player>, list<Player>} goalkeepers, other starters and who sits out
     */
    private function pickStarters(array $queue, array $lostPlace): array
    {
        $goalkeepers = collect($queue)
            ->filter(fn (Player $player): bool => $this->isGoalkeeper($player)
                && ! $player->is_guest
                && ! in_array($player->id, $lostPlace, true))
            ->take(2);

        // Whoever is not needed in goal competes like everyone else.
        $others = collect($queue)->diffKeys($goalkeepers)->values();
        $places = 2 * GameMatchTeam::MAX_STARTERS - $goalkeepers->count();

        return [$goalkeepers->values()->all(), $others->take($places)->all(), $others->skip($places)->values()->all()];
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
     */
    private function replaceRoster(GameMatchTeam $team, array $starters): void
    {
        $team->substitutions()->delete();
        $team->teamPlayers()->delete();

        $goalkeeper = collect($starters)
            ->filter($this->isGoalkeeper(...))
            ->sortBy(fn (Player $player): int => $player->positions->count())
            ->first();

        foreach ($starters as $player) {
            [$goal, $outfield] = $player->positions->sortBy('id')->partition('code', Position::GOALKEEPER);
            $position = $player === $goalkeeper ? $goal->first() : ($outfield->first() ?? $goal->first());

            $team->teamPlayers()->create([
                'player_id' => $player->id,
                'position_id' => $position?->id,
                'is_starter' => true,
            ]);
        }
    }
}
