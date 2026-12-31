<?php

use App\Models\Attendance;
use App\Models\FinancialTransaction;
use App\Models\GameMatch;
use App\Models\Player;
use App\Models\Position;
use App\Models\TeamPlayer;
use App\Models\User;
use App\Services\TeamBalanceService;
use Database\Seeders\PositionSeeder;
use Illuminate\Support\Collection;

beforeEach(function (): void {
    $this->match = GameMatch::factory()->withTeams()->create();
    $this->uri = "/api/v1/matches/{$this->match->id}/teams/generate";
    $this->adminToken = User::factory()->administrator()->create()->createToken('api')->plainTextToken;
});

/** Confirm a new available player with the given rating for the match. */
function confirmPlayer(GameMatch $match, int $rating = 3): Player
{
    $player = Player::factory()->create(['rating' => $rating]);
    Attendance::factory()->forMatch($match)->forPlayer($player)->confirmed()->create();

    return $player;
}

/** The ids of the players rostered on either team of the match. */
function rosteredPlayerIds(GameMatch $match): Collection
{
    return TeamPlayer::whereIn('game_match_team_id', [$match->team_a_id, $match->team_b_id])->pluck('player_id');
}

it('splits the available players into two balanced rosters', function (): void {
    $players = collect([5, 5, 4, 3, 2, 1])->map(fn (int $rating): Player => confirmPlayer($this->match, $rating));

    $teams = $this->withToken($this->adminToken)
        ->postJson($this->uri)
        ->assertOk()
        ->json('data.teams');

    $ratings = collect($teams)->map(fn (array $team) => collect($team['players'])->pluck('player.rating'));

    expect($ratings[0])->toHaveCount(3)
        ->and($ratings[1])->toHaveCount(3)
        ->and($ratings[0]->sum())->toBe(10)
        ->and($ratings[1]->sum())->toBe(10)
        ->and(rosteredPlayerIds($this->match)->sort()->values()->all())->toBe($players->pluck('id')->all());
});

it('rosters only active players confirmed as available for this match', function (): void {
    $expected = [confirmPlayer($this->match)->id, confirmPlayer($this->match)->id];

    Attendance::factory()->forMatch($this->match)->confirmed()->injured()->create();
    Attendance::factory()->forMatch($this->match)->confirmed()->missing()->create();
    Attendance::factory()->forMatch($this->match)->create();
    Attendance::factory()->confirmed()->create();
    confirmPlayer($this->match)->update(['status' => 'inactive']);

    $this->withToken($this->adminToken)->postJson($this->uri)->assertOk();

    expect(rosteredPlayerIds($this->match)->sort()->values()->all())->toBe($expected);
});

it('replaces the previous rosters', function (): void {
    TeamPlayer::factory()->forTeam($this->match->fresh()->teamA)->create();
    $expected = [confirmPlayer($this->match)->id, confirmPlayer($this->match)->id];

    $this->withToken($this->adminToken)->postJson($this->uri)->assertOk();
    $this->withToken($this->adminToken)->postJson($this->uri)->assertOk();

    expect(rosteredPlayerIds($this->match)->sort()->values()->all())->toBe($expected);
});

it('spreads the positions between the teams and lines the players up', function (): void {
    $this->seed(PositionSeeder::class);
    [$goalkeeper, $forward] = [Position::firstWhere('code', 'GK'), Position::firstWhere('code', 'FWD')];
    foreach ([$goalkeeper, $goalkeeper, $forward, $forward] as $position) {
        confirmPlayer($this->match)->positions()->attach($position);
    }

    $teams = $this->withToken($this->adminToken)->postJson($this->uri)->assertOk()->json('data.teams');

    foreach ($teams as $team) {
        expect(collect($team['players'])->pluck('positionId')->sort()->values()->all())
            ->toBe([$goalkeeper->id, $forward->id]);
    }
});

it('keeps sizes within one player and averages close for any group size', function (int $size): void {
    mt_srand($size);
    $players = Player::factory()
        ->count($size)
        ->sequence(fn (): array => ['rating' => mt_rand(1, 5)])
        ->create()
        ->load('positions');

    [$teamA, $teamB] = app(TeamBalanceService::class)->split($players->all());
    $average = fn (array $team): float => collect($team)->avg('rating');

    expect(abs(count($teamA) - count($teamB)))->toBeLessThanOrEqual(1)
        ->and(count($teamA) + count($teamB))->toBe($size)
        ->and(abs($average($teamA) - $average($teamB)))->toBeLessThanOrEqual(0.25);
})->with([10, 11, 14, 15, 22, 23, 30]);

it('starts seven players on each team and leaves out those who served the scale fewer times', function (): void {
    $players = collect(range(1, 17))->map(fn (int $index): Player => confirmPlayer($this->match, $index % 5 + 1));
    $players->each(fn (Player $player, int $index) => $player->update([
        'first_half_served' => $index < 3 ? 1 : 2,
        'second_half_served' => 0,
    ]));

    $match = $this->withToken($this->adminToken)->postJson($this->uri)->assertOk()->json('data');

    foreach ($match['teams'] as $team) {
        expect(collect($team['players'])->where('isStarter', true))->toHaveCount(7);
    }
    expect(rosteredPlayerIds($this->match)->sort()->values()->all())->toBe($players->skip(3)->pluck('id')->values()->all())
        ->and($match['drawnOut'])->toBe([]);
});

it('draws only between players in the same situation and keeps the result', function (): void {
    $players = collect(range(1, 16))->map(fn (): Player => confirmPlayer($this->match));
    // The first one is next on the scale; the other place out is drawn.
    $players->skip(1)->each(fn (Player $player) => $player->update(['first_half_served' => 1, 'second_half_served' => 0]));
    $players->first()->update(['first_half_served' => 0, 'second_half_served' => 0]);

    $drawn = collect(range(1, 6))->map(function () use ($players): int {
        $drawnOut = $this->withToken($this->adminToken)->postJson($this->uri)->assertOk()->json('data.drawnOut');
        $out = $players->pluck('id')->diff(rosteredPlayerIds($this->match));

        expect($out)->toHaveCount(2)->toContain($players->first()->id)
            ->and($drawnOut)->toBe($out->reject($players->first()->id)->values()->all());
        $this->getJson("/api/v1/matches/{$this->match->id}")->assertOk()->assertJsonPath('data.drawnOut', $drawnOut);

        return $drawnOut[0];
    });

    expect($drawn->unique()->count())->toBeGreaterThan(1);
});

it('discards the substitutions of the replaced rosters', function (): void {
    $team = $this->match->fresh()->teamA;
    $team->substitutions()->create([
        'player_in_id' => confirmPlayer($this->match)->id,
        'player_out_id' => confirmPlayer($this->match)->id,
    ]);

    $this->withToken($this->adminToken)
        ->postJson($this->uri)
        ->assertOk()
        ->assertJsonPath('data.teams.0.substitutions', []);
});

it('starts one goalkeeper on each team, even from the back of the queue', function (): void {
    $this->seed(PositionSeeder::class);
    $goalkeeper = Position::firstWhere('code', 'GK');
    foreach (range(1, 14) as $index) {
        confirmPlayer($this->match, $index % 5 + 1);
    }
    foreach ([5, 1] as $rating) {
        confirmPlayer($this->match, $rating)->positions()->attach($goalkeeper);
    }

    $teams = $this->withToken($this->adminToken)->postJson($this->uri)->assertOk()->json('data.teams');

    foreach ($teams as $team) {
        $starters = collect($team['players'])->where('isStarter', true);

        expect($starters)->toHaveCount(7)
            ->and($starters->where('positionId', $goalkeeper->id))->toHaveCount(1);
    }
});

it('leaves out late players and those who missed the previous match', function (): void {
    $this->match->update(['date' => '2027-01-09']);
    $previous = GameMatch::factory()->withTeams()->finished()->create(['date' => '2027-01-02'])->fresh();
    $this->travelTo('2027-01-01');
    $late = confirmPlayer($this->match);
    $noShow = confirmPlayer($this->match);
    $absent = confirmPlayer($this->match);
    $others = collect(range(1, 13))->map(fn (): Player => confirmPlayer($this->match));
    $this->travelTo('2027-01-05');
    $newcomer = confirmPlayer($this->match);

    $others->push($late, $noShow)->each(
        fn (Player $player) => TeamPlayer::factory()->forTeam($previous->teamA)->starter()
            ->create(['player_id' => $player->id]),
    );
    Attendance::factory()->forMatch($previous)->forPlayer($noShow)->confirmed()->create(['arrival' => 'absent']);
    Attendance::factory()->forMatch($previous)->forPlayer($absent)->confirmed()->missing()->create();
    $this->match->attendances()->where('player_id', $late->id)->update(['arrival' => 'late']);

    $this->withToken($this->adminToken)->postJson($this->uri)->assertOk();
    $rostered = rosteredPlayerIds($this->match);

    expect($rostered)->toHaveCount(14)
        ->and($rostered->intersect([$late->id, $noShow->id, $absent->id]))->toBeEmpty()
        ->and($rostered)->toContain($newcomer->id);
});

it('starts late players when there are not enough others', function (): void {
    confirmPlayer($this->match);
    confirmPlayer($this->match);
    $this->match->attendances()->update(['arrival' => 'late']);

    $teams = $this->withToken($this->adminToken)->postJson($this->uri)->assertOk()->json('data.teams');

    expect(collect($teams)->flatMap(fn (array $team) => $team['players'])->where('isStarter', true))->toHaveCount(2);
});

it('leaves out no-shows', function (): void {
    $expected = [confirmPlayer($this->match)->id, confirmPlayer($this->match)->id];
    $noShow = confirmPlayer($this->match);
    $this->match->attendances()->where('player_id', $noShow->id)->update(['arrival' => 'absent']);

    $this->withToken($this->adminToken)->postJson($this->uri)->assertOk();

    expect(rosteredPlayerIds($this->match)->sort()->values()->all())->toBe($expected);
});

it('leaves out players with an overdue monthly payment', function (): void {
    $expected = [confirmPlayer($this->match)->id, confirmPlayer($this->match)->id];
    FinancialTransaction::factory()->income()->forPlayer(confirmPlayer($this->match))
        ->create(['description' => 'Mensalidade 2020-01']);

    $this->withToken($this->adminToken)->postJson($this->uri)->assertOk();

    expect(rosteredPlayerIds($this->match)->sort()->values()->all())->toBe($expected);
});

it('rejects a match with fewer than two available players', function (): void {
    confirmPlayer($this->match);

    $this->withToken($this->adminToken)
        ->postJson($this->uri)
        ->assertStatus(422)
        ->assertJsonValidationErrors(['players']);
});

it('rejects a finished match and keeps its rosters', function (): void {
    $this->match->update(['status' => 'finished']);
    $rostered = TeamPlayer::factory()->forTeam($this->match->fresh()->teamA)->create();
    confirmPlayer($this->match);
    confirmPlayer($this->match);

    $this->withToken($this->adminToken)
        ->postJson($this->uri)
        ->assertStatus(422)
        ->assertJsonValidationErrors(['status']);

    expect(rosteredPlayerIds($this->match)->all())->toBe([$rostered->player_id]);
});

it('forbids a player from generating the teams', function (): void {
    $this->withToken(User::factory()->create()->createToken('api')->plainTextToken)
        ->postJson($this->uri)
        ->assertForbidden();
});

it('requires authentication to generate the teams', function (): void {
    $this->postJson($this->uri)->assertUnauthorized();
});

it('starts guests only to complete the teams', function (int $members, int $startingGuests): void {
    $this->seed(PositionSeeder::class);
    // Confirmed first, and a goalkeeper: neither brings a guest forward.
    $guests = collect(range(1, 2))->map(fn (): Player => confirmPlayer($this->match));
    $guests->each->update(['is_guest' => true]);
    $guests->first()->positions()->attach(Position::firstWhere('code', 'GK'));
    $late = confirmPlayer($this->match);
    $late->attendances()->update(['arrival' => 'late']);
    collect(range(2, $members))->each(fn (): Player => confirmPlayer($this->match));

    $this->withToken($this->adminToken)->postJson($this->uri)->assertOk();

    $starters = TeamPlayer::where('is_starter', true)->pluck('player_id');
    expect($starters)->toHaveCount(14)
        ->and($starters->intersect($guests->pluck('id')))->toHaveCount($startingGuests)
        ->and($starters)->toContain($late->id);
})->with([
    'enough members' => [14, 0],
    'one member missing' => [13, 1],
]);
