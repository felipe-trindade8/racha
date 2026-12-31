<?php

use App\Models\Attendance;
use App\Models\GameMatch;
use App\Models\GameMatchTeam;
use App\Models\Player;
use App\Models\Position;
use App\Models\Substitution;
use App\Models\TeamPlayer;
use App\Models\User;
use App\Services\PlayTimeService;
use Database\Seeders\PositionSeeder;

beforeEach(function (): void {
    $this->match = GameMatch::factory()->withTeams()->create()->fresh();
    $this->uri = "/api/v1/matches/{$this->match->id}/substitutions";
    $this->adminToken = User::factory()->administrator()->create()->createToken('api')->plainTextToken;
});

/** Roster a player on the team, by default a new one rated 3. */
function rosterPlayer(GameMatchTeam $team, bool $starter, ?Player $player = null): Player
{
    $player ??= Player::factory()->create(['rating' => 3]);
    TeamPlayer::factory()->forTeam($team)->create(['player_id' => $player->id, 'is_starter' => $starter]);

    return $player;
}

/** Confirm a player, by default a new one rated 3, for the match without rostering them. */
function candidate(?Player $player = null): Player
{
    $player ??= Player::factory()->create(['rating' => 3]);
    Attendance::factory()->forMatch(test()->match)->forPlayer($player)->confirmed()->create();

    return $player;
}

/** Give the player starting counts on the scale. */
function served(Player $player, int $secondHalf, int $firstHalf = 0): Player
{
    $player->update(['first_half_served' => $firstHalf, 'second_half_served' => $secondHalf]);

    return $player;
}

it('counts play time in halves over finished matches only', function (): void {
    $finished = GameMatch::factory()->withTeams()->finished()->create()->fresh();
    [$full, $replaced] = [rosterPlayer($finished->teamA, true), rosterPlayer($finished->teamA, true)];
    [$entered, $benched] = [rosterPlayer($finished->teamA, false), rosterPlayer($finished->teamA, false)];
    $finished->teamA->substitutions()->create([
        'player_in_id' => $entered->id,
        'player_out_id' => $replaced->id,
    ]);
    // A planned match does not count yet.
    rosterPlayer($this->match->teamA, true, $benched);

    expect(app(PlayTimeService::class)->halves([$full->id, $replaced->id, $entered->id, $benched->id]))
        ->toBe([$full->id => 2, $replaced->id => 1, $entered->id => 1, $benched->id => 0]);
});

it('takes off whoever served the second half fewer times', function (): void {
    $starters = collect([2, 0, 1])->map(fn (int $times): Player => served(rosterPlayer($this->match->teamA, true), $times));
    // On the bench or not, everyone available is a candidate.
    $entering = [candidate(rosterPlayer($this->match->teamB, false))->id, candidate()->id];

    $suggestions = $this->withToken($this->adminToken)
        ->getJson("{$this->uri}/suggestion")
        ->assertOk()
        ->assertJsonPath('data.*.gameMatchTeamId', [$this->match->team_a_id, $this->match->team_a_id])
        ->assertJsonPath('data.*.isDrawn', [false, false])
        ->json('data');

    expect(array_column($suggestions, 'playerOutId'))->toEqualCanonicalizing([$starters[1]->id, $starters[2]->id])
        ->and(array_column($suggestions, 'playerInId'))->toEqualCanonicalizing($entering)
        ->and(Substitution::count())->toBe(0);
});

it('draws who leaves between equal turns, always with the same result', function (): void {
    $starters = collect(range(1, 3))->map(fn (): int => rosterPlayer($this->match->teamA, true)->id);
    candidate();
    $suggest = fn (): array => $this->withToken($this->adminToken)->getJson("{$this->uri}/suggestion")->assertOk()->json('data');

    $first = $suggest();
    expect($first)->toHaveCount(1)->and($first[0]['isDrawn'])->toBeTrue()->and($suggest())->toBe($first);

    $leaving = collect(range(1, 20))->map(function (int $seed) use ($suggest): int {
        $this->match->update(['draw_seed' => $seed]);

        return $suggest()[0]['playerOutId'];
    });
    expect($leaving->unique()->sort()->values()->all())->toBe($starters->all());
});

it('enters for the closest rating among those who leave', function (): void {
    $team = $this->match->teamA;
    foreach ([1, 4] as $rating) {
        $starters[$rating] = rosterPlayer($team, true, Player::factory()->create(['rating' => $rating]));
        $entering[$rating] = candidate(Player::factory()->create(['rating' => $rating]));
    }

    $suggestions = $this->withToken($this->adminToken)->getJson("{$this->uri}/suggestion")->assertOk()->json('data');

    expect(array_column($suggestions, 'playerOutId', 'playerInId'))
        ->toEqualCanonicalizing([$entering[1]->id => $starters[1]->id, $entering[4]->id => $starters[4]->id])
        ->and(array_column($suggestions, 'playerOutId', 'playerInId')[$entering[1]->id])->toBe($starters[1]->id);
});

it('keeps the goalkeeper on unless another one enters', function (): void {
    $this->seed(PositionSeeder::class);
    $goalkeeper = Position::firstWhere('code', 'GK');
    $team = $this->match->teamA;
    [$inGoal, $outfield] = [rosterPlayer($team, true), served(rosterPlayer($team, true), 5)];
    $team->teamPlayers()->where('player_id', $inGoal->id)->update(['position_id' => $goalkeeper->id]);
    $entering = candidate();

    $suggestedToLeave = fn () => $this->withToken($this->adminToken)
        ->getJson("{$this->uri}/suggestion")
        ->assertOk()
        ->json('data.0.playerOutId');

    expect($suggestedToLeave())->toBe($outfield->id);

    $entering->positions()->attach($goalkeeper);
    expect($suggestedToLeave())->toBe($inGoal->id);

    // Someone who also plays outfield follows the scale.
    $entering->positions()->attach(Position::firstWhere('code', 'DEF'));
    expect($suggestedToLeave())->toBe($outfield->id);
});

it('never suggests more entries than starters', function (): void {
    rosterPlayer($this->match->teamA, true);
    candidate();
    candidate();

    $this->withToken($this->adminToken)
        ->getJson("{$this->uri}/suggestion")
        ->assertOk()
        ->assertJsonCount(1, 'data');
});

it('saves the substitutions, replacing the previous ones', function (): void {
    $team = $this->match->teamB;
    [$out, $otherOut, $in] = [rosterPlayer($team, true), rosterPlayer($team, true), candidate()];

    foreach ([$out, $otherOut] as $leaving) {
        $this->withToken($this->adminToken)
            ->putJson($this->uri, ['substitutions' => [
                ['player_in_id' => $in->id, 'player_out_id' => $leaving->id],
            ]])
            ->assertOk()
            ->assertJsonPath('data.teams.1.substitutions', [
                ['gameMatchTeamId' => $team->id, 'playerInId' => $in->id, 'playerOutId' => $leaving->id],
            ]);
    }

    $this->withToken($this->adminToken)->putJson($this->uri, ['substitutions' => []])->assertOk();

    expect(Substitution::count())->toBe(0)
        ->and($team->teamPlayers()->pluck('player_id')->all())->toBe([$out->id, $otherOut->id]);
});

it('rejects invalid substitutions', function (Closure $pairs, string $field): void {
    $players = [
        'starter' => rosterPlayer($this->match->teamA, true)->id,
        'other_starter' => rosterPlayer($this->match->teamA, true)->id,
        'bench' => candidate(rosterPlayer($this->match->teamA, false))->id,
        'unavailable' => rosterPlayer($this->match->teamB, false)->id,
        'outsider' => Player::factory()->create()->id,
    ];
    $substitutions = array_map(
        fn (array $pair): array => ['player_in_id' => $players[$pair[0]], 'player_out_id' => $players[$pair[1]]],
        $pairs(),
    );

    $this->withToken($this->adminToken)
        ->putJson($this->uri, ['substitutions' => $substitutions])
        ->assertStatus(422)
        ->assertJsonValidationErrors([$field]);

    expect(Substitution::count())->toBe(0);
})->with([
    'a starter entering' => [fn () => [['other_starter', 'starter']], 'substitutions'],
    'a bench player leaving' => [fn () => [['bench', 'bench']], 'substitutions'],
    'a bench player who is not available' => [fn () => [['unavailable', 'starter']], 'substitutions'],
    'a player who did not confirm' => [fn () => [['outsider', 'starter']], 'substitutions'],
    'the same player entering twice' => [
        fn () => [['bench', 'starter'], ['bench', 'other_starter']],
        'substitutions.0.player_in_id',
    ],
]);

it('locks the substitutions of a finished match', function (string $method, string $path): void {
    $this->match->update(['status' => 'finished']);

    $this->withToken($this->adminToken)
        ->json($method, $this->uri.$path, $method === 'PUT' ? ['substitutions' => []] : [])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['status']);
})->with([['GET', '/suggestion'], ['PUT', '']]);

it('forbids players from managing substitutions', function (string $method, string $path): void {
    $this->withToken(User::factory()->create()->createToken('api')->plainTextToken)
        ->json($method, $this->uri.$path, ['substitutions' => []])
        ->assertForbidden();
})->with([['GET', '/suggestion'], ['PUT', '']]);

it('requires authentication to manage substitutions', function (string $method, string $path): void {
    $this->json($method, $this->uri.$path)->assertUnauthorized();
})->with([['GET', '/suggestion'], ['PUT', '']]);

it('limits a team to seven starters', function (int $starters, int $status): void {
    $players = Player::factory()->count($starters)->create()
        ->map(fn (Player $player): array => ['player_id' => $player->id, 'is_starter' => true]);

    $this->withToken($this->adminToken)
        ->postJson('/api/v1/matches', ['date' => '2027-01-02', 'teams' => [
            ['team_name' => 'Reds', 'players' => $players->all()],
            ['team_name' => 'Blues'],
        ]])
        ->assertStatus($status);
})->with([[7, 201], [8, 422]]);

it('brings guests on after late players, and them after the others', function (): void {
    foreach (range(1, 3) as $ignored) {
        rosterPlayer($this->match->teamA, true);
    }
    $guest = candidate(Player::factory()->guest()->create());
    $late = candidate();
    $this->match->attendances()->where('player_id', $late->id)->update(['arrival' => 'late']);
    $member = candidate();

    $this->withToken($this->adminToken)
        ->getJson("{$this->uri}/suggestion")
        ->assertOk()
        ->assertJsonPath('data.*.playerInId', [$member->id, $late->id, $guest->id]);
});

it('keeps the teams balanced when the starters are otherwise equal', function (): void {
    foreach ([[$this->match->teamA, [3, 2]], [$this->match->teamB, [3, 1]]] as [$team, $ratings]) {
        foreach ($ratings as $rating) {
            $starters[$team->id][$rating] = rosterPlayer($team, true, Player::factory()->create(['rating' => $rating]));
        }
    }
    served($starters[$this->match->team_a_id][2], 5);
    served($starters[$this->match->team_b_id][1], 5);
    foreach ([4, 2] as $rating) {
        $entering[$rating] = candidate(Player::factory()->create(['rating' => $rating]));
    }
    served($entering[4], 0, 1);
    served($entering[2], 0);

    // The one rated 4 enters first, as close to either 3; only the second team gets level.
    $this->withToken($this->adminToken)
        ->getJson("{$this->uri}/suggestion")
        ->assertOk()
        ->assertJsonPath('data.0', [
            'gameMatchTeamId' => $this->match->team_b_id,
            'playerInId' => $entering[4]->id,
            'playerOutId' => $starters[$this->match->team_b_id][3]->id,
            'isDrawn' => false,
        ]);
});

it('moves a bench player to the team they enter', function (): void {
    $out = rosterPlayer($this->match->teamA, true);
    $in = candidate(rosterPlayer($this->match->teamB, false));

    $this->withToken($this->adminToken)
        ->putJson($this->uri, ['substitutions' => [['player_in_id' => $in->id, 'player_out_id' => $out->id]]])
        ->assertOk();

    expect(TeamPlayer::where('player_id', $in->id)->sole()->game_match_team_id)->toBe($this->match->team_a_id);
});

it('keeps who already enters even when no longer available', function (): void {
    [$out, $in] = [rosterPlayer($this->match->teamA, true), rosterPlayer($this->match->teamA, false)];
    $this->match->teamA->substitutions()->create(['player_in_id' => $in->id, 'player_out_id' => $out->id]);

    $this->withToken($this->adminToken)
        ->putJson($this->uri, ['substitutions' => [['player_in_id' => $in->id, 'player_out_id' => $out->id]]])
        ->assertOk();

    expect(Substitution::count())->toBe(1);
});
