<?php

use App\Enums\FormationEnum;
use App\Models\Attendance;
use App\Models\FinancialTransaction;
use App\Models\GameMatch;
use App\Models\Player;
use App\Models\TeamPlayer;
use App\Models\User;
use Database\Seeders\PositionSeeder;

beforeEach(function (): void {
    $this->seed(PositionSeeder::class);
    $this->match = GameMatch::factory()->withTeams()->create()->fresh();
    $this->uri = "/api/v1/matches/{$this->match->id}/lineup";
    $this->admin = User::factory()->administrator()->create();
});

/** A player who can be added to the match. */
function availablePlayer(array $attributes = []): Player
{
    $player = Player::factory()->create($attributes);
    Attendance::factory()->forMatch(test()->match)->forPlayer($player)->confirmed()->create();

    return $player;
}

/**
 * The payload with each team's players as [player id => slot or null].
 *
 * @param  array<int, int|null>  $teamA
 * @param  array<int, int|null>  $teamB
 */
function lineupPayload(array $teamA = [], array $teamB = [], string $formation = '2-3-1'): array
{
    $players = fn (array $team): array => array_map(
        fn (int $id, ?int $slot): array => ['player_id' => $id, 'slot' => $slot],
        array_keys($team),
        $team,
    );

    return ['teams' => [
        ['id' => test()->match->team_a_id, 'formation' => $formation, 'players' => $players($teamA)],
        ['id' => test()->match->team_b_id, 'formation' => '2-3-1', 'players' => $players($teamB)],
    ]];
}

it('gives each slot of a formation its position', function (string $formation, array $codes): void {
    expect(array_map(FormationEnum::from($formation)->positionCode(...), range(0, 6)))->toBe($codes);
})->with([
    ['2-3-1', ['GK', 'DEF', 'DEF', 'MID', 'MID', 'MID', 'FWD']],
    ['4-1-1', ['GK', 'DEF', 'DEF', 'DEF', 'DEF', 'MID', 'FWD']],
]);

it('saves the formations, starters and benches', function (): void {
    [$keeper, $forward, $bench, $rival] = [availablePlayer(), availablePlayer(), availablePlayer(), availablePlayer()];

    $teams = $this->actingAs($this->admin)
        ->putJson($this->uri, lineupPayload([$keeper->id => 0, $forward->id => 5, $bench->id => null], [$rival->id => 1], '2-2-2'))
        ->assertOk()
        ->assertJsonPath('data.teams.0.formation', '2-2-2')
        ->assertJsonPath('data.teams.1.formation', '2-3-1')
        ->json('data.teams');

    $rows = array_map(
        fn (array $row): array => [$row['playerId'], $row['slot'], $row['position']['code'] ?? null, $row['isStarter']],
        [...$teams[0]['players'], ...$teams[1]['players']],
    );
    expect($rows)->toBe([
        [$keeper->id, 0, 'GK', true],
        [$forward->id, 5, 'FWD', true],
        [$bench->id, null, null, false],
        [$rival->id, 1, 'DEF', true],
    ]);
});

it('moves players between the teams, keeping their rating, and drops who was left out', function (): void {
    $moved = TeamPlayer::factory()->forTeam($this->match->teamA)->starter()->create(['game_rating' => 4]);
    TeamPlayer::factory()->forTeam($this->match->teamA)->create();

    $this->actingAs($this->admin)->putJson($this->uri, lineupPayload([], [$moved->player_id => 6]))->assertOk();

    expect(TeamPlayer::count())->toBe(1)
        ->and($moved->fresh())
        ->game_match_team_id->toBe($this->match->team_b_id)
        ->game_rating->toBe(4);
});

it('removes only the substitutions that became impossible', function (): void {
    [$out, $otherOut] = TeamPlayer::factory()->forTeam($this->match->teamA)->starter()->count(2)->create()->pluck('player_id');
    [$in, $otherIn] = TeamPlayer::factory()->forTeam($this->match->teamA)->count(2)->create()->pluck('player_id');
    $this->match->teamA->substitutions()->create(['player_in_id' => $in, 'player_out_id' => $out]);
    $this->match->teamA->substitutions()->create(['player_in_id' => $otherIn, 'player_out_id' => $otherOut]);

    $this->actingAs($this->admin)
        ->putJson($this->uri, lineupPayload([$out => 1, $otherOut => null, $in => null, $otherIn => 2]))
        ->assertOk()
        ->assertJsonCount(1, 'data.teams.0.substitutions')
        ->assertJsonPath('data.teams.0.substitutions.0.playerInId', $in);
});

it('rejects players who cannot be added', function (Closure $player): void {
    $this->actingAs($this->admin)
        ->putJson($this->uri, lineupPayload([$player()->id => 1]))
        ->assertStatus(422)
        ->assertJsonValidationErrors(['teams']);

    expect(TeamPlayer::count())->toBe(0);
})->with([
    'not confirmed' => fn (): Player => Player::factory()->create(),
    'inactive' => fn (): Player => availablePlayer(['status' => 'inactive']),
    'no-show' => function (): Player {
        $player = availablePlayer();
        $player->attendances()->update(['arrival' => 'absent']);

        return $player;
    },
    'overdue' => function (): Player {
        $player = availablePlayer();
        FinancialTransaction::factory()->income()->forPlayer($player)
            ->create(['description' => 'Monthly payment 2020-01']);

        return $player;
    },
]);

it('rejects an invalid lineup', function (Closure $payload, string $field): void {
    [$first, $second] = [availablePlayer()->id, availablePlayer()->id];

    $this->actingAs($this->admin)
        ->putJson($this->uri, $payload($first, $second))
        ->assertStatus(422)
        ->assertJsonValidationErrors([$field]);
})->with([
    'shared slot' => [fn (int $a, int $b): array => lineupPayload([$a => 1, $b => 1]), 'teams'],
    'player on both teams' => [fn (int $a): array => lineupPayload([$a => 1], [$a => 1]), 'teams.0.players.0.player_id'],
    'unknown slot' => [fn (int $a): array => lineupPayload([$a => 7]), 'teams.0.players.0.slot'],
    'unknown formation' => [fn (): array => lineupPayload(formation: '5-5-5'), 'teams.0.formation'],
    'team of another match' => [
        fn (): array => array_replace_recursive(lineupPayload(), ['teams' => [['id' => GameMatch::factory()->withTeams()->create()->fresh()->team_a_id]]]),
        'teams',
    ],
]);

it('locks the lineup of a finished match', function (): void {
    $this->match->update(['status' => 'finished']);

    $this->actingAs($this->admin)->putJson($this->uri, lineupPayload())->assertStatus(422)->assertJsonValidationErrors(['status']);
});

it('restricts the lineup to administrators', function (): void {
    $this->putJson($this->uri, lineupPayload())->assertUnauthorized();
    $this->actingAs(User::factory()->create())->putJson($this->uri, lineupPayload())->assertForbidden();
});
