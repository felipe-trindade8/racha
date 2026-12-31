<?php

use App\Models\Attendance;
use App\Models\FinancialTransaction;
use App\Models\GameMatch;
use App\Models\GameMatchTeam;
use App\Models\Player;
use App\Models\TeamPlayer;
use App\Models\User;

beforeEach(function (): void {
    $this->travelTo('2027-01-20 12:00');
    $this->admin = User::factory()->administrator()->create();
    [$this->ana, $this->bia] = [
        Player::factory()->create(['name' => 'Ana', 'nickname' => null, 'created_at' => '2026-01-01']),
        Player::factory()->create(['name' => 'Bia', 'nickname' => 'Bi', 'created_at' => '2026-01-01']),
    ];
});

/** A finished match with the given score. */
function finishedMatch(string $date, string $resultA, string $resultB): GameMatch
{
    $match = GameMatch::factory()->withTeams()->finished()->create(['date' => $date])->fresh();
    $match->teamA->update(['result' => $resultA]);
    $match->teamB->update(['result' => $resultB]);

    return $match;
}

/** Roster the player as a starter with an optional match rating. */
function lineUp(GameMatchTeam $team, Player $player, ?int $rating = null): void
{
    TeamPlayer::factory()->forTeam($team)->starter()->create(['player_id' => $player->id, 'game_rating' => $rating]);
}

it('reports the open monthly payments by player', function (): void {
    $charge = fn (Player $player, string $description, string $amount) => FinancialTransaction::factory()
        ->income()->forPlayer($player)->create(['description' => $description, 'amount' => $amount]);
    $charge($this->ana, 'Mensalidade 2027-02', '50.00');
    $charge($this->bia, 'Mensalidade 2027-01', '50.10');
    $charge($this->bia, 'Mensalidade 2026-12', '25.05');
    $charge($this->ana, 'Mensalidade 2026-12', '50.00')->update(['status' => 'paid']);
    $charge($this->ana, 'Barbecue', '30.00');

    $this->actingAs($this->admin)->getJson('/api/v1/reports/monthly-payments')
        ->assertOk()
        ->assertExactJson(['data' => [
            'total' => '125.15',
            'overdueTotal' => '75.15',
            'players' => [
                [
                    'playerId' => $this->bia->id, 'name' => 'Bia', 'nickname' => 'Bi',
                    'months' => ['2026-12', '2027-01'], 'total' => '75.15', 'isOverdue' => true,
                ],
                [
                    'playerId' => $this->ana->id, 'name' => 'Ana', 'nickname' => null,
                    'months' => ['2027-02'], 'total' => '50.00', 'isOverdue' => false,
                ],
            ],
        ]]);
});

it('reports attendance, play time and rating by player', function (): void {
    $first = finishedMatch('2026-11-07', '1', '0');
    lineUp($first->teamA, $this->ana, 4);
    lineUp($first->teamB, $this->bia);
    Attendance::factory()->forMatch($first)->forPlayer($this->bia)->confirmed()->create(['arrival' => 'absent']);
    $second = finishedMatch('2026-12-05', '1', '0');
    lineUp($second->teamA, $this->ana, 3);
    TeamPlayer::factory()->forTeam($second->teamA)->create(['player_id' => $this->bia->id]);
    $second->teamA->substitutions()->create(['player_in_id' => $this->bia->id, 'player_out_id' => $this->ana->id]);
    // Neither counts: no records, and not finished.
    finishedMatch('2026-12-12', '1', '0');
    lineUp(GameMatch::factory()->withTeams()->create(['date' => '2026-12-19'])->fresh()->teamA, $this->ana);
    Player::factory()->create(['name' => 'Newcomer', 'nickname' => null]);
    Player::factory()->inactive()->create();
    Player::factory()->guest()->create();

    $rows = $this->actingAs($this->admin)->getJson('/api/v1/reports/players')->assertOk()->json('data');

    expect($rows)->toHaveCount(3)
        ->and($rows[0])->toMatchArray(['name' => 'Ana', 'attended' => 2, 'missed' => 0, 'halves' => 3, 'averageRating' => 3.5])
        ->and($rows[1])->toMatchArray(['name' => 'Bia', 'attended' => 1, 'missed' => 1, 'averageRating' => null])
        ->and($rows[2])->toMatchArray(['name' => 'Newcomer', 'attended' => 0, 'missed' => 0, 'halves' => 0]);

    $this->getJson('/api/v1/reports/players?from=2026-12&to=2026-12')
        ->assertOk()
        ->assertJsonPath('data.0.attended', 1)
        ->assertJsonPath('data.0.halves', 1)
        ->assertJsonPath('data.1.halves', 1)
        ->assertJsonPath('data.1.missed', 0);
});

it('reports the results by player', function (): void {
    $win = finishedMatch('2026-11-07', '10', '9');
    lineUp($win->teamA, $this->bia);
    lineUp($win->teamB, $this->ana);
    $draw = finishedMatch('2026-12-05', '2', '2');
    lineUp($draw->teamA, $this->bia);
    lineUp($draw->teamB, $this->ana);
    $noShow = finishedMatch('2026-12-12', '1', '0');
    lineUp($noShow->teamA, $this->ana);
    Attendance::factory()->forMatch($noShow)->forPlayer($this->ana)->confirmed()->create(['arrival' => 'absent']);
    lineUp(finishedMatch('2026-12-19', 'W.O.', '0')->teamA, $this->ana);

    $this->actingAs($this->admin)->getJson('/api/v1/reports/matches')
        ->assertOk()
        ->assertExactJson(['data' => [
            [
                'playerId' => $this->bia->id, 'name' => 'Bia', 'nickname' => 'Bi',
                'matches' => 2, 'wins' => 1, 'draws' => 1, 'losses' => 0, 'pointsRate' => 67,
            ],
            [
                'playerId' => $this->ana->id, 'name' => 'Ana', 'nickname' => null,
                'matches' => 2, 'wins' => 0, 'draws' => 1, 'losses' => 1, 'pointsRate' => 17,
            ],
        ]]);

    $this->getJson('/api/v1/reports/matches?from=2026-12')->assertOk()->assertJsonPath('data.0.wins', 0);
    $this->getJson('/api/v1/reports/matches?to=2026-10')->assertOk()->assertJsonPath('data', []);
});

it('rejects an invalid range', function (string $report): void {
    $this->actingAs($this->admin)
        ->getJson("/api/v1/reports/{$report}?from=2026-12&to=2026-11")
        ->assertStatus(422)
        ->assertJsonValidationErrors(['to']);
})->with(['players', 'matches']);

it('restricts the reports to administrators', function (string $report): void {
    $this->getJson("/api/v1/reports/{$report}")->assertUnauthorized();
    $this->actingAs(User::factory()->create(['player_id' => $this->ana->id]))
        ->getJson("/api/v1/reports/{$report}")
        ->assertForbidden();
})->with(['monthly-payments', 'players', 'matches']);

it('misses no match from before the player joined', function (?string $joinedAt, int $missed): void {
    lineUp(finishedMatch('2026-11-07', '1', '0')->teamA, $this->ana);
    $this->bia->update(['joined_at' => $joinedAt]);

    $players = $this->actingAs($this->admin)->getJson('/api/v1/reports/players')->assertOk()->json('data');

    expect(collect($players)->firstWhere('playerId', $this->bia->id)['missed'])->toBe($missed);
})->with([
    'no date, registered before' => [null, 1],
    'joined on match day' => ['2026-11-07', 1],
    'joined the day after' => ['2026-11-08', 0],
]);

it('counts results only for who played', function (): void {
    $match = finishedMatch('2026-11-07', '1', '0');
    lineUp($match->teamA, $this->ana);
    TeamPlayer::factory()->forTeam($match->teamA)->create(['player_id' => $this->bia->id]);
    $report = fn (): array => $this->actingAs($this->admin)->getJson('/api/v1/reports/matches')->assertOk()->json('data.*.playerId');

    expect($report())->toBe([$this->ana->id]);

    $match->teamA->substitutions()->create(['player_in_id' => $this->bia->id, 'player_out_id' => $this->ana->id]);
    expect($report())->toBe([$this->ana->id, $this->bia->id]);
});
