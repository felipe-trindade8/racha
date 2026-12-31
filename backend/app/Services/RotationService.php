<?php

namespace App\Services;

use App\Enums\AttendanceArrivalEnum;
use App\Enums\AttendanceStatusEnum;
use App\Enums\GameMatchStatusEnum;
use App\Enums\PlayerStatusEnum;
use App\Models\GameMatch;
use App\Models\Player;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The rotation scale: whose turn it is to sit out a half.
 *
 * Serving means being present and sitting out: the first half by not starting,
 * the second one by being replaced at half time. The halves are counted apart,
 * over finished matches, on top of what each player served on paper before.
 *
 * Whoever is in goal never serves, nor does who sits out as a penalty, for being
 * late or having missed the previous match. Players with an overdue payment were
 * not available, so for the scale they were not there.
 *
 * The scale is always worked out from the matches, so correcting one corrects it.
 */
class RotationService
{
    public const FIRST_HALF = 1;

    public const SECOND_HALF = 2;

    public function __construct(private readonly AttendanceService $attendanceService) {}

    /**
     * Where each of the given players stands, considering only the matches before
     * the given one, if any.
     *
     * Whoever is new to the scale starts level with the member who served the
     * fewest times, unless an administrator set their starting counts.
     *
     * @param  list<int>  $playerIds
     * @return array<int, RotationStanding>
     */
    public function standings(array $playerIds, ?GameMatch $before = null): array
    {
        $players = Player::query()
            ->get(['id', 'status', 'is_guest', 'joined_at', 'created_at', 'first_half_served', 'second_half_served'])
            ->keyBy('id');
        $members = $players
            ->where('is_guest', false)
            ->where('status', '!=', PlayerStatusEnum::Inactive)
            ->modelKeys();

        /** @var array<int, RotationStanding> $standings */
        $standings = $players
            ->filter(fn (Player $player): bool => $player->first_half_served !== null || $player->second_half_served !== null)
            ->map(fn (Player $player): RotationStanding => new RotationStanding([
                self::FIRST_HALF => $player->first_half_served ?? 0,
                self::SECOND_HALF => $player->second_half_served ?? 0,
            ]))
            ->all();
        $previous = null;

        foreach ($this->finishedMatches($before) as $match) {
            $attended = array_unique($this->attendanceService->accountedPlayerIds($match, [AttendanceStatusEnum::Available]));
            $rows = $match->teams->toBase()->flatMap->teamPlayers->where('is_starter', true)->keyBy('player_id');

            if ($rows->isNotEmpty()) {
                $newcomer = $this->level($standings, $members);
                $substitutions = $match->teams->toBase()->flatMap->substitutions;
                $late = $match->attendances->where('arrival', AttendanceArrivalEnum::Late)->pluck('player_id');
                $overdue = $match->attendances->where('was_overdue', true)->pluck('player_id')
                    ->diff($rows->keys())
                    ->diff($substitutions->pluck('player_in_id'));
                $replaced = $substitutions->pluck('player_out_id');

                foreach (array_diff($attended, $overdue->all()) as $id) {
                    $standing = $standings[$id] ??= new RotationStanding($newcomer);
                    $row = $rows->get($id);
                    $wasReplaced = $row !== null && $replaced->contains($id);
                    $isPenalty = $late->contains($id) || (
                        $previous !== null
                        && ! in_array($id, $previous['attended'], true)
                        && $players[$id]->hadJoinedBy($previous['date'])
                    );

                    if ($row === null && ! $isPenalty) {
                        $standing->dates[self::FIRST_HALF][] = $match->date->toDateString();
                    } elseif ($wasReplaced && ! $row->isInGoal()) {
                        $standing->dates[self::SECOND_HALF][] = $match->date->toDateString();
                    }

                    $standing->satOutLast = $row === null || $wasReplaced;
                }
            }

            // Nobody misses a match without any record.
            if ($attended !== []) {
                $previous = ['attended' => $attended, 'date' => $match->date];
            }
        }

        $newcomer = $this->level($standings, $members);

        return collect($playerIds)
            ->mapWithKeys(fn (int $id): array => [$id => $standings[$id] ?? new RotationStanding($newcomer)])
            ->all();
    }

    /**
     * The place of a player in the draw between equal turns. It stays the same
     * until the teams are generated again.
     */
    public function draw(GameMatch $match, int $half, int $playerId): int
    {
        return hexdec(hash('xxh32', ($match->draw_seed ?? $match->id)."-{$half}-{$playerId}"));
    }

    /**
     * The scale of the current members, by name, like the paper sheet.
     *
     * `starting` is what an administrator set and `base` what counts before the
     * recorded matches, which differs for who joined later.
     *
     * @return list<array{playerId: int, name: string, nickname: string|null, firstHalf: array{starting: int|null, base: int, total: int, dates: list<string>}, secondHalf: array{starting: int|null, base: int, total: int, dates: list<string>}}>
     */
    public function sheet(): array
    {
        $players = Player::query()
            ->where('status', '!=', PlayerStatusEnum::Inactive)
            ->where('is_guest', false)
            ->orderBy('name')
            ->get(['id', 'name', 'nickname', 'first_half_served', 'second_half_served']);
        $standings = $this->standings($players->modelKeys());
        $half = fn (RotationStanding $standing, int $half, ?int $starting): array => [
            'starting' => $starting,
            'base' => $standing->base[$half],
            'total' => $standing->served($half),
            'dates' => $standing->dates[$half],
        ];

        return $players->map(fn (Player $player): array => [
            'playerId' => $player->id,
            'name' => $player->name,
            'nickname' => $player->nickname,
            'firstHalf' => $half($standings[$player->id], self::FIRST_HALF, $player->first_half_served),
            'secondHalf' => $half($standings[$player->id], self::SECOND_HALF, $player->second_half_served),
        ])->all();
    }

    /**
     * Set how many times players served each half before the recorded matches;
     * null in both halves makes the player start level with the fewest.
     *
     * @param  list<array{player_id: int, first_half: int|null, second_half: int|null}>  $counts
     */
    public function saveStartingCounts(array $counts): void
    {
        DB::transaction(function () use ($counts): void {
            foreach ($counts as $count) {
                Player::query()->whereKey($count['player_id'])->update([
                    'first_half_served' => $count['first_half'],
                    'second_half_served' => $count['second_half'],
                ]);
            }
        });
    }

    /**
     * The fewest times a member served each half, where newcomers start.
     *
     * @param  array<int, RotationStanding>  $standings
     * @param  list<int>  $members
     * @return array<int, int>
     */
    private function level(array $standings, array $members): array
    {
        $members = collect($standings)->only($members);
        $fewest = fn (int $half): int => $members->min(fn (RotationStanding $standing): int => $standing->served($half)) ?? 0;

        return [self::FIRST_HALF => $fewest(self::FIRST_HALF), self::SECOND_HALF => $fewest(self::SECOND_HALF)];
    }

    /**
     * @return Collection<int, GameMatch>
     */
    private function finishedMatches(?GameMatch $before): Collection
    {
        return GameMatch::query()
            ->with([
                'attendances:id,player_id,game_match_id,status,confirmed,arrival,was_overdue',
                'teams:id,game_match_id',
                'teams.teamPlayers:id,game_match_team_id,player_id,position_id,slot,is_starter',
                'teams.teamPlayers.position:id,code',
                'teams.substitutions:id,game_match_team_id,player_in_id,player_out_id',
            ])
            ->where('status', GameMatchStatusEnum::Finished)
            ->when($before !== null, fn ($query) => $query->whereDate('date', '<', $before->date))
            ->orderBy('date')
            ->orderBy('id')
            ->get(['id', 'date']);
    }
}
