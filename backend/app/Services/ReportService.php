<?php

namespace App\Services;

use App\Enums\AttendanceArrivalEnum;
use App\Enums\AttendanceStatusEnum;
use App\Enums\GameMatchStatusEnum;
use App\Enums\PlayerStatusEnum;
use App\Models\GameMatch;
use App\Models\GameMatchTeam;
use App\Models\Player;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

/**
 * Builds the player and match reports over finished matches, optionally limited
 * to an inclusive range of months (`Y-m` strings).
 */
class ReportService
{
    private const POINTS_PER_WIN = 3;

    public function __construct(
        private readonly AttendanceService $attendanceService,
        private readonly PlayTimeService $playTimeService,
    ) {}

    /**
     * Attendance, play time and average match rating of the current roster,
     * without guests.
     *
     * Attending follows AttendanceService: rostered or confirmed as available,
     * except no-shows. Matches played before the player joined are not missed,
     * nor are those without any attendance or roster.
     *
     * @return list<array{playerId: int, name: string, nickname: string|null, attended: int, missed: int, halves: int, averageRating: float|null}>
     */
    public function players(?string $from = null, ?string $to = null): array
    {
        $players = Player::query()
            ->where('status', '!=', PlayerStatusEnum::Inactive)
            ->where('is_guest', false)
            ->orderBy('name')
            ->get(['id', 'name', 'nickname', 'joined_at', 'created_at']);
        [$start, $end] = $this->range($from, $to);

        $matches = $this->finishedMatches($start, $end)->filter(
            fn (GameMatch $match): bool => $match->attendances->isNotEmpty()
                || $match->teams->contains(fn (GameMatchTeam $team): bool => $team->teamPlayers->isNotEmpty()),
        );
        $attendees = $matches->mapWithKeys(fn (GameMatch $match): array => [
            $match->id => array_flip(
                $this->attendanceService->accountedPlayerIds($match, [AttendanceStatusEnum::Available]),
            ),
        ]);
        $ratings = $matches
            ->flatMap(fn (GameMatch $match) => $match->teams->flatMap->teamPlayers)
            ->whereNotNull('game_rating')
            ->groupBy('player_id');
        $halves = $this->playTimeService->halves($players->modelKeys(), $start, $end);

        return $players->map(function (Player $player) use ($matches, $attendees, $ratings, $halves): array {
            [$attended, $absent] = $matches->partition(
                fn (GameMatch $match): bool => isset($attendees[$match->id][$player->id]),
            );
            $average = $ratings->get($player->id)?->avg('game_rating');

            return [
                ...$this->identify($player),
                'attended' => $attended->count(),
                'missed' => $absent
                    ->filter(fn (GameMatch $match): bool => $player->hadJoinedBy($match->date))
                    ->count(),
                'halves' => $halves[$player->id],
                'averageRating' => $average === null ? null : round($average, 1),
            ];
        })->all();
    }

    /**
     * Results of every player who played a match, best points first.
     *
     * No-shows and whoever stayed on the bench get no result, and matches whose score is not numeric are left
     * out. The points rate is the percentage of the possible points won, with 3
     * for a win and 1 for a draw.
     *
     * @return list<array{playerId: int, name: string, nickname: string|null, matches: int, wins: int, draws: int, losses: int, pointsRate: int}>
     */
    public function matches(?string $from = null, ?string $to = null): array
    {
        /** @var array<int, array{wins: int, draws: int, losses: int}> $results */
        $results = [];

        foreach ($this->finishedMatches(...$this->range($from, $to)) as $match) {
            $noShows = $match->attendances->where('arrival', AttendanceArrivalEnum::Absent)->pluck('player_id');
            [$teamA, $teamB] = [
                $match->teams->firstWhere('id', $match->team_a_id),
                $match->teams->firstWhere('id', $match->team_b_id),
            ];

            if (! is_numeric($teamA?->result) || ! is_numeric($teamB?->result)) {
                continue;
            }

            foreach ([[$teamA, $teamB], [$teamB, $teamA]] as [$team, $rival]) {
                $outcome = match ((float) $team->result <=> (float) $rival->result) {
                    1 => 'wins',
                    0 => 'draws',
                    -1 => 'losses',
                };

                $played = $team->teamPlayers->where('is_starter', true)->pluck('player_id')
                    ->merge($team->substitutions->pluck('player_in_id'))
                    ->unique()
                    ->diff($noShows);

                foreach ($played as $playerId) {
                    $results[$playerId] ??= ['wins' => 0, 'draws' => 0, 'losses' => 0];
                    $results[$playerId][$outcome]++;
                }
            }
        }

        return Player::query()
            ->whereIn('id', array_keys($results))
            ->orderBy('name')
            ->get(['id', 'name', 'nickname'])
            ->sortByDesc(fn (Player $player): int => $this->points($results[$player->id]))
            ->values()
            ->map(function (Player $player) use ($results): array {
                $result = $results[$player->id];
                $matches = array_sum($result);

                return [
                    ...$this->identify($player),
                    'matches' => $matches,
                    ...$result,
                    'pointsRate' => (int) round(100 * $this->points($result) / (self::POINTS_PER_WIN * $matches)),
                ];
            })
            ->all();
    }

    /**
     * @param  array{wins: int, draws: int, losses: int}  $result
     */
    private function points(array $result): int
    {
        return self::POINTS_PER_WIN * $result['wins'] + $result['draws'];
    }

    /**
     * @return array{playerId: int, name: string, nickname: string|null}
     */
    private function identify(Player $player): array
    {
        return ['playerId' => $player->id, 'name' => $player->name, 'nickname' => $player->nickname];
    }

    /**
     * The first and last day of the range of months; null leaves a side open.
     *
     * @return array{CarbonImmutable|null, CarbonImmutable|null}
     */
    private function range(?string $from, ?string $to): array
    {
        return [
            $from === null ? null : CarbonImmutable::createFromFormat('!Y-m', $from)->startOfMonth(),
            $to === null ? null : CarbonImmutable::createFromFormat('!Y-m', $to)->endOfMonth(),
        ];
    }

    /**
     * @return Collection<int, GameMatch>
     */
    private function finishedMatches(?CarbonImmutable $start, ?CarbonImmutable $end): Collection
    {
        return GameMatch::query()
            ->with([
                'attendances:id,player_id,game_match_id,status,confirmed,arrival',
                'teams:id,game_match_id,result',
                'teams.teamPlayers:id,game_match_team_id,player_id,game_rating,is_starter',
                'teams.substitutions:id,game_match_team_id,player_in_id',
            ])
            ->where('status', GameMatchStatusEnum::Finished)
            ->when($start !== null, fn ($query) => $query->whereDate('date', '>=', $start))
            ->when($end !== null, fn ($query) => $query->whereDate('date', '<=', $end))
            ->get(['id', 'date', 'team_a_id', 'team_b_id']);
    }
}
