<?php

namespace App\Services;

use App\Enums\AttendanceArrivalEnum;
use App\Enums\AttendanceStatusEnum;
use App\Enums\GameMatchStatusEnum;
use App\Enums\PlayerStatusEnum;
use App\Models\Attendance;
use App\Models\GameMatch;
use App\Models\GameMatchTeam;
use App\Models\Player;
use App\Models\TeamPlayer;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Encapsulates the attendance business rules: confirming (or updating) a player's
 * attendance for a match.
 *
 * Confirming is an upsert — a player has at most one attendance record per match
 * (the unique `(player_id, game_match_id)` constraint), so confirming again
 * overwrites the prior status rather than adding a row. The two rules this
 * service owns are checked before the transaction opens, so a rejected input
 * never writes: only a planned match takes attendance, and only an active
 * player may confirm. Both surface as a `422` through the global handler.
 */
class AttendanceService
{
    public function __construct(private readonly FinancialTransactionService $financialTransactionService) {}

    /** The attendance list closes at this hour on match day. */
    private const DEADLINE_HOUR = 12;

    /** Consecutive absences without notice that administrators are warned about. */
    private const ABSENCES_TO_WARN = 4;

    /**
     * The attendance columns selected by default when listing.
     *
     * Qualified with the table name because the listing query joins `players`
     * to order by name; `player_id` must be present so the player relationship
     * can be eager-loaded.
     *
     * @var list<string>
     */
    private const DEFAULT_COLUMNS = [
        'attendances.id',
        'attendances.player_id',
        'attendances.game_match_id',
        'attendances.status',
        'attendances.confirmed',
        'attendances.arrival',
        'attendances.created_at',
        'attendances.updated_at',
    ];

    /**
     * Return a paginated list of a match's attendance records with each player
     * eager-loaded, ordered by player name.
     *
     * The `players` join is used only for the ordering; the selected columns are
     * qualified to `attendances` so the hydrated models stay attendance records.
     *
     * @param  list<string>  $columns
     * @return LengthAwarePaginator<int, Attendance>
     */
    public function paginate(GameMatch $match, int $perPage = 15, array $columns = self::DEFAULT_COLUMNS): LengthAwarePaginator
    {
        $attendances = $match->attendances()
            ->join('players', 'players.id', '=', 'attendances.player_id')
            ->with('player')
            ->orderBy('players.name')
            ->orderBy('attendances.id')
            ->paginate($perPage, $columns);

        $this->flagOverdue($attendances->items());

        return $attendances;
    }

    /**
     * Confirm (or update) a player's attendance for a match.
     *
     * Always marks the record confirmed; the status reflects the player's
     * availability (available / injured / missing) for this match. An answer
     * given or changed after the list closed counts as a late arrival, unless the
     * arrival is given too.
     *
     * @throws ValidationException when the match is not planned or the player
     *                             is not active.
     */
    public function confirm(
        Player $player,
        GameMatch $match,
        AttendanceStatusEnum $status,
        ?AttendanceArrivalEnum $arrival = null,
    ): Attendance {
        $this->ensureMatchIsOpen($match);
        $this->ensurePlayerIsActive($player);

        $attendance = DB::transaction(function () use ($player, $match, $status, $arrival): Attendance {
            $attendance = Attendance::firstOrNew(['player_id' => $player->id, 'game_match_id' => $match->id]);
            $answered = $attendance->confirmed && $attendance->status === $status;

            if ($arrival !== null) {
                $attendance->arrival = $arrival;
            } elseif (! $answered && $attendance->arrival !== AttendanceArrivalEnum::Absent) {
                $attendance->arrival = now()->greaterThan($match->date->setTime(self::DEADLINE_HOUR, 0))
                    ? AttendanceArrivalEnum::Late
                    : AttendanceArrivalEnum::OnTime;
            }

            $attendance->fill(['status' => $status, 'confirmed' => true])->save();

            return $attendance;
        });

        $this->flagOverdue([$attendance]);

        return $attendance;
    }

    /**
     * Mark whether the player arrived on time, late or not at all.
     *
     * @throws ValidationException when the match is not planned.
     */
    public function updateArrival(GameMatch $match, Attendance $attendance, AttendanceArrivalEnum $arrival): Attendance
    {
        $this->ensureMatchIsOpen($match);

        $attendance->update(['arrival' => $arrival]);
        $this->flagOverdue([$attendance]);

        return $attendance;
    }

    /**
     * Which of the given players missed the last match finished before this one,
     * whatever the reason.
     *
     * Being on a roster or having confirmed as available counts as present,
     * unless marked as a no-show. Players who joined the group after that match
     * did not miss it.
     *
     * @param  list<int>  $playerIds
     * @return list<int>
     */
    public function absentFromPreviousMatch(GameMatch $match, array $playerIds): array
    {
        $previous = GameMatch::query()
            ->where('status', GameMatchStatusEnum::Finished)
            ->whereDate('date', '<', $match->date)
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->first(['id', 'date']);

        if ($previous === null) {
            return [];
        }

        return Player::query()
            ->whereIn('id', $playerIds)
            ->whereNotIn('id', $this->accountedPlayerIds($previous, [AttendanceStatusEnum::Available]))
            ->where('created_at', '<', $previous->date->endOfDay())
            ->pluck('id')
            ->all();
    }

    /**
     * The active members, not guests, who missed each of the last matches without notice, so
     * that administrators can decide whether they stay in the group.
     *
     * Not answering the list and not showing up are absences without notice; any
     * other answer interrupts the sequence. Only finished matches with some
     * attendance or roster count, and only players who had joined by the first.
     *
     * @return Collection<int, Player>
     */
    public function absenceWarnings(): Collection
    {
        $matches = GameMatch::query()
            ->where('status', GameMatchStatusEnum::Finished)
            ->where(fn ($query) => $query
                ->whereIn('id', Attendance::query()->select('game_match_id'))
                ->orWhereIn('id', TeamPlayer::query()
                    ->join('game_match_teams', 'game_match_teams.id', '=', 'team_players.game_match_team_id')
                    ->select('game_match_teams.game_match_id')))
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->limit(self::ABSENCES_TO_WARN)
            ->get(['id', 'date']);

        if ($matches->count() < self::ABSENCES_TO_WARN) {
            return new Collection;
        }

        $accounted = $matches->flatMap(
            fn (GameMatch $match): array => $this->accountedPlayerIds($match, AttendanceStatusEnum::cases()),
        );

        return Player::query()
            ->with('positions')
            ->where('status', PlayerStatusEnum::Active)
            ->where('is_guest', false)
            ->whereNotIn('id', $accounted->unique())
            ->where('created_at', '<', $matches->last()->date->endOfDay())
            ->orderBy('name')
            ->get(['id', 'name', 'nickname', 'rating', 'status', 'is_guest', 'phone', 'created_at', 'updated_at']);
    }

    /**
     * The players rostered on the match or who answered its list with one of the
     * given statuses, except those marked as no-shows.
     *
     * @param  list<AttendanceStatusEnum>  $statuses
     * @return list<int>
     */
    public function accountedPlayerIds(GameMatch $match, array $statuses): array
    {
        $match->loadMissing(['attendances', 'teams.teamPlayers']);

        return $match->teams
            ->toBase()
            ->flatMap(fn (GameMatchTeam $team) => $team->teamPlayers->pluck('player_id'))
            ->merge($match->attendances
                ->where('confirmed', true)
                ->whereIn('status', $statuses)
                ->pluck('player_id'))
            ->diff($match->attendances->where('arrival', AttendanceArrivalEnum::Absent)->pluck('player_id'))
            ->values()
            ->all();
    }

    /**
     * Set a transient `is_overdue` on each record: whether its player has an
     * overdue monthly payment and so cannot play.
     *
     * @param  array<int, Attendance>  $attendances
     */
    private function flagOverdue(array $attendances): void
    {
        $overdue = $this->financialTransactionService->overduePlayerIds(array_column($attendances, 'player_id'));

        foreach ($attendances as $attendance) {
            $attendance->setAttribute('is_overdue', in_array($attendance->player_id, $overdue, true));
        }
    }

    /**
     * A finished or cancelled match no longer takes attendance.
     *
     * @throws ValidationException
     */
    private function ensureMatchIsOpen(GameMatch $match): void
    {
        if ($match->status !== GameMatchStatusEnum::Planned) {
            throw ValidationException::withMessages([
                'game_match_id' => __('Attendance cannot be changed on a finished or cancelled match.'),
            ]);
        }
    }

    /**
     * Only an active player may confirm attendance.
     *
     * @throws ValidationException
     */
    private function ensurePlayerIsActive(Player $player): void
    {
        if ($player->status !== PlayerStatusEnum::Active) {
            throw ValidationException::withMessages([
                'player_id' => __('Only active players can confirm attendance.'),
            ]);
        }
    }
}
