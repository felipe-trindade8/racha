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

/** Give the player the halves of that many finished matches as a starter. */
function playFullMatches(Player $player, int $matches): void
{
    foreach (range(1, $matches) as $ignored) {
        rosterPlayer(GameMatch::factory()->withTeams()->finished()->create()->fresh()->teamA, true, $player);
    }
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

it('suggests the available players by less play time for the starters with the most', function (): void {
    $team = $this->match->teamA;
    [$rested, $tired] = [rosterPlayer($team, true), rosterPlayer($team, true)];
    // On the bench or not, everyone available is a candidate.
    [$second, $first] = [candidate(rosterPlayer($team, false)), candidate()];
    playFullMatches($tired, 2);
    playFullMatches($second, 1);

    $this->withToken($this->adminToken)
        ->getJson("{$this->uri}/suggestion")
        ->assertOk()
        ->assertExactJson(['data' => [
            ['gameMatchTeamId' => $team->id, 'playerInId' => $first->id, 'playerOutId' => $tired->id],
            ['gameMatchTeamId' => $team->id, 'playerInId' => $second->id, 'playerOutId' => $rested->id],
        ]]);

    expect(Substitution::count())->toBe(0);
});

it('replaces the closest rating when play time is equal', function (): void {
    $team = $this->match->teamA;
    foreach ([1, 4, 2] as $rating) {
        $starters[$rating] = rosterPlayer($team, true, Player::factory()->create(['rating' => $rating]));
    }
    candidate(Player::factory()->create(['rating' => 5]));

    $this->withToken($this->adminToken)
        ->getJson("{$this->uri}/suggestion")
        ->assertOk()
        ->assertJsonPath('data.0.playerOutId', $starters[4]->id);
});

it('keeps the goalkeeper on unless another one enters', function (): void {
    $this->seed(PositionSeeder::class);
    $goalkeeper = Position::firstWhere('code', 'GK');
    $team = $this->match->teamA;
    [$inGoal, $outfield] = [rosterPlayer($team, true), rosterPlayer($team, true)];
    $team->teamPlayers()->where('player_id', $inGoal->id)->update(['position_id' => $goalkeeper->id]);
    playFullMatches($inGoal, 2);
    $entering = candidate();

    $suggestedToLeave = fn () => $this->withToken($this->adminToken)
        ->getJson("{$this->uri}/suggestion")
        ->assertOk()
        ->json('data.0.playerOutId');

    expect($suggestedToLeave())->toBe($outfield->id);

    $entering->positions()->attach($goalkeeper);
    expect($suggestedToLeave())->toBe($inGoal->id);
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

it('suggests guests after the other substitutes', function (): void {
    $team = $this->match->teamA;
    rosterPlayer($team, true);
    rosterPlayer($team, true);
    $guest = candidate(Player::factory()->guest()->create());
    $member = candidate();
    playFullMatches($member, 1);

    $suggestions = $this->withToken($this->adminToken)
        ->getJson("{$this->uri}/suggestion")
        ->assertOk()
        ->json('data');

    expect(array_column($suggestions, 'playerInId'))->toBe([$member->id, $guest->id]);
});

it('suggests one queue for both teams, late players behind', function (): void {
    [$tired, $rested] = [rosterPlayer($this->match->teamB, true), rosterPlayer($this->match->teamA, true)];
    playFullMatches($tired, 1);
    [$late, $first] = [candidate(), candidate()];
    $this->match->attendances()->where('player_id', $late->id)->update(['arrival' => 'late']);

    $this->withToken($this->adminToken)
        ->getJson("{$this->uri}/suggestion")
        ->assertOk()
        ->assertExactJson(['data' => [
            ['gameMatchTeamId' => $this->match->team_b_id, 'playerInId' => $first->id, 'playerOutId' => $tired->id],
            ['gameMatchTeamId' => $this->match->team_a_id, 'playerInId' => $late->id, 'playerOutId' => $rested->id],
        ]]);
});

it('keeps the teams balanced when the starters are otherwise equal', function (): void {
    foreach ([[$this->match->teamA, [3, 2]], [$this->match->teamB, [3, 1]]] as [$team, $ratings]) {
        foreach ($ratings as $rating) {
            $starters[$team->id][$rating] = rosterPlayer($team, true, Player::factory()->create(['rating' => $rating]));
        }
    }
    candidate(Player::factory()->create(['rating' => 4]));

    // As close to the 3 of either team, but only the second one gets level.
    $this->withToken($this->adminToken)
        ->getJson("{$this->uri}/suggestion")
        ->assertOk()
        ->assertJsonPath('data.0.playerOutId', $starters[$this->match->team_b_id][3]->id);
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
