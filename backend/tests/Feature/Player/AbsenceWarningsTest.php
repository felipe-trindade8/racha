<?php

use App\Models\Attendance;
use App\Models\GameMatch;
use App\Models\Player;
use App\Models\TeamPlayer;
use App\Models\User;
use Illuminate\Support\Collection;

const ABSENCE_WARNINGS_URI = '/api/v1/players/absence-warnings';

beforeEach(function (): void {
    $this->travelTo('2027-01-01 12:00');
    $this->regular = Player::factory()->create();
    $this->player = Player::factory()->create();
    $this->admin = User::factory()->administrator()->create();
});

/** Finish weekly matches attended by the regular player, the first one a week after the given date. */
function playWeeklyMatches(Player $regular, int $count, string $after = '2027-01-02'): Collection
{
    return collect(range(1, $count))->map(function (int $week) use ($regular, $after): GameMatch {
        $match = GameMatch::factory()->withTeams()->finished()
            ->create(['date' => now()->parse($after)->addWeeks($week)])->fresh();
        Attendance::factory()->forMatch($match)->forPlayer($regular)->confirmed()->create();

        return $match;
    });
}

/** The ids of the players the administrator is warned about. */
function warnedPlayerIds(): array
{
    return test()->actingAs(test()->admin)->getJson(ABSENCE_WARNINGS_URI)->assertOk()->json('data.*.id');
}

it('warns about players who missed the last four matches without notice', function (): void {
    playWeeklyMatches($this->regular, 3);
    expect(warnedPlayerIds())->toBe([]);

    playWeeklyMatches($this->regular, 1, '2027-02-06');
    expect(warnedPlayerIds())->toBe([$this->player->id])
        ->and($this->player->fresh()->status->value)->toBe('active');
});

it('counts a no-show as missing without notice', function (): void {
    $match = playWeeklyMatches($this->regular, 4)->last();
    TeamPlayer::factory()->forTeam($match->teamA)->starter()->create(['player_id' => $this->player->id]);
    expect(warnedPlayerIds())->toBe([]);

    Attendance::factory()->forMatch($match)->forPlayer($this->player)->confirmed()->create(['arrival' => 'absent']);
    expect(warnedPlayerIds())->toBe([$this->player->id]);
});

it('accepts any answer as notice', function (string $status): void {
    $match = playWeeklyMatches($this->regular, 4)->first();
    Attendance::factory()->forMatch($match)->forPlayer($this->player)->confirmed()->create(['status' => $status]);

    expect(warnedPlayerIds())->toBe([]);
})->with(['available', 'injured', 'missing']);

it('ignores cancelled, planned and unrecorded matches', function (): void {
    playWeeklyMatches($this->regular, 5)->take(2)
        ->zip(['cancelled', 'planned'])
        ->eachSpread(fn (GameMatch $match, string $status) => $match->update(['status' => $status]));
    GameMatch::factory()->withTeams()->finished()->create(['date' => '2027-03-06']);

    expect(warnedPlayerIds())->toBe([]);
});

it('does not warn about recent or inactive players', function (): void {
    $this->player->update(['status' => 'inactive']);
    playWeeklyMatches($this->regular, 4);
    $this->travelTo('2027-01-12');
    Player::factory()->create();

    expect(warnedPlayerIds())->toBe([]);
});

it('is restricted to administrators', function (): void {
    $this->getJson(ABSENCE_WARNINGS_URI)->assertUnauthorized();
    $this->actingAs(User::factory()->create(['player_id' => $this->player->id]))
        ->getJson(ABSENCE_WARNINGS_URI)
        ->assertForbidden();
});

it('does not warn about guests', function (): void {
    $this->player->update(['is_guest' => true]);
    playWeeklyMatches($this->regular, 4);

    expect(warnedPlayerIds())->toBe([]);
});

it('counts absences from the joining date, not from when the player was registered', function (): void {
    playWeeklyMatches($this->regular, 4);

    $this->player->update(['joined_at' => '2027-01-10']);
    expect(warnedPlayerIds())->toBe([]);

    $this->player->update(['joined_at' => '2027-01-09']);
    $this->player->forceFill(['created_at' => '2027-03-01'])->save();
    expect(warnedPlayerIds())->toBe([$this->player->id]);
});
