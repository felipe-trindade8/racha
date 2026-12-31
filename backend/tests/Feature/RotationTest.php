<?php

use App\Models\Attendance;
use App\Models\FinancialTransaction;
use App\Models\GameMatch;
use App\Models\Player;
use App\Models\Position;
use App\Models\TeamPlayer;
use App\Models\User;
use App\Services\RotationService;
use Database\Seeders\PositionSeeder;
use Illuminate\Support\Collection;

const ROTATION_URI = '/api/v1/rotation';

beforeEach(function (): void {
    $this->travelTo('2027-01-01');
    [$this->ana, $this->bia, $this->caio] = collect(['Ana', 'Bia', 'Caio'])
        ->map(fn (string $name): Player => Player::factory()->create(['name' => $name, 'nickname' => null]))
        ->all();
    $this->admin = User::factory()->administrator()->create();
});

/**
 * A match on the given day where the first players start and the others, although
 * available, do not.
 *
 * @param  list<Player>  $starters
 * @param  list<Player>  $sitting
 */
function rotationMatch(string $date, array $starters, array $sitting = [], string $status = 'finished'): GameMatch
{
    $match = GameMatch::factory()->withTeams()->create(['date' => $date, 'status' => $status])->fresh();
    foreach ([...$starters, ...$sitting] as $player) {
        Attendance::factory()->forMatch($match)->forPlayer($player)->confirmed()->create();
    }
    foreach ($starters as $player) {
        TeamPlayer::factory()->forTeam($match->teamA)->starter()->create(['player_id' => $player->id]);
    }

    return $match;
}

function replaceAtHalfTime(GameMatch $match, Player $out, Player $in): void
{
    $match->teamA->substitutions()->create(['player_in_id' => $in->id, 'player_out_id' => $out->id]);
}

/** The dates served in the first and in the second half, by name. */
function servedDates(): Collection
{
    return collect(test()->actingAs(test()->admin)->getJson(ROTATION_URI)->assertOk()->json('data'))
        ->mapWithKeys(fn (array $row): array => [$row['name'] => [$row['firstHalf']['dates'], $row['secondHalf']['dates']]]);
}

it('counts apart who did not start and who was replaced, in finished matches', function (): void {
    replaceAtHalfTime(rotationMatch('2027-01-02', [$this->ana, $this->bia], [$this->caio]), $this->bia, $this->caio);
    rotationMatch('2027-01-09', [$this->bia, $this->caio], [$this->ana]);
    rotationMatch('2027-01-16', [$this->ana], [$this->bia], 'planned');
    rotationMatch('2027-01-16', [$this->ana], [$this->bia], 'cancelled');

    expect(servedDates()->all())->toBe([
        'Ana' => [['2027-01-09'], []],
        'Bia' => [[], ['2027-01-02']],
        'Caio' => [['2027-01-02'], []],
    ]);
});

it('does not count who is absent, late, back from an absence or overdue', function (): void {
    rotationMatch('2027-01-02', [$this->ana]);
    $match = rotationMatch('2027-01-09', [$this->ana], [$this->bia, $this->caio]);
    expect(servedDates()['Bia'])->toBe([[], []]);

    // Missing nothing before, late, no-show and overdue players still do not serve.
    $match = rotationMatch('2027-01-16', [$this->ana], [$this->bia, $this->caio]);
    expect(servedDates()['Bia'][0])->toBe(['2027-01-16']);

    foreach ([['arrival' => 'late'], ['arrival' => 'absent'], ['arrival' => 'on_time', 'was_overdue' => true]] as $change) {
        $match->attendances()->where('player_id', $this->bia->id)->update($change);
        expect(servedDates()['Bia'][0])->toBe([])
            ->and(servedDates()['Caio'][0])->toBe(['2027-01-16']);
    }
});

it('records who was overdue the first time the match is scored', function (): void {
    $match = rotationMatch('2026-12-26', [$this->ana], [$this->bia, $this->caio], 'planned');
    FinancialTransaction::factory()->income()->forPlayer($this->bia)->create(['description' => 'Mensalidade 2026-01']);
    $score = ['team_a_result' => '1', 'team_b_result' => '0'];
    $this->actingAs($this->admin)->patchJson("/api/v1/matches/{$match->id}/score", $score)->assertOk();

    FinancialTransaction::factory()->income()->forPlayer($this->caio)->create(['description' => 'Mensalidade 2026-01']);
    $this->patchJson("/api/v1/matches/{$match->id}/reopen")->assertOk();
    $this->patchJson("/api/v1/matches/{$match->id}/score", $score)->assertOk();

    expect(servedDates()->map(fn (array $dates): array => $dates[0])->all())
        ->toBe(['Ana' => [], 'Bia' => [], 'Caio' => ['2026-12-26']]);
});

it('leaves who is in goal out of the scale', function (): void {
    $this->seed(PositionSeeder::class);
    $match = rotationMatch('2027-01-02', [$this->ana, $this->bia], [$this->caio]);
    replaceAtHalfTime($match, $this->ana, $this->caio);
    $row = $match->teamA->teamPlayers()->where('player_id', $this->ana->id);

    $row->update(['position_id' => Position::firstWhere('code', 'GK')->id]);
    expect(servedDates()['Ana'][1])->toBe([]);

    // The same player, outfield in this match.
    $row->update(['position_id' => Position::firstWhere('code', 'DEF')->id]);
    expect(servedDates()['Ana'][1])->toBe(['2027-01-02']);
});

it('orders the turns by who sat out last, times served and how long ago', function (): void {
    [$dora, $edu] = Player::factory()->count(2)->create()->all();
    $everyone = [$this->ana, $this->bia, $this->caio, $dora, $edu];
    $sitting = fn (Player ...$out): array => [array_udiff($everyone, $out, fn ($a, $b) => $a->id <=> $b->id), $out];

    rotationMatch('2027-01-02', ...$sitting($this->ana));
    rotationMatch('2027-01-09', ...$sitting($this->bia));
    rotationMatch('2027-01-16', ...$sitting($this->caio));
    $next = rotationMatch('2027-01-23', [], $everyone, 'planned');

    $turns = array_map(
        fn ($standing): array => $standing->turn(RotationService::FIRST_HALF),
        app(RotationService::class)->standings(array_column($everyone, 'id'), $next),
    );
    asort($turns);

    expect(array_keys($turns))->toBe([$dora->id, $edu->id, $this->ana->id, $this->bia->id, $this->caio->id])
        ->and($turns[$dora->id])->toBe($turns[$edu->id]);
});

it('never sits a player out twice in a row while others can, and keeps the counts close', function (): void {
    $players = Player::factory()->count(17)->create(['rating' => 3]);
    $previouslyOut = collect();

    foreach (range(0, 11) as $week) {
        $match = GameMatch::factory()->withTeams()->create(['date' => today()->addWeeks($week)])->fresh();
        $players->each(fn (Player $player) => Attendance::factory()->forMatch($match)->forPlayer($player)->confirmed()->create());
        $this->actingAs($this->admin)->postJson("/api/v1/matches/{$match->id}/teams/generate")->assertOk();
        $suggestion = $this->getJson("/api/v1/matches/{$match->id}/substitutions/suggestion")->assertOk()->json('data');
        $this->putJson("/api/v1/matches/{$match->id}/substitutions", ['substitutions' => array_map(
            fn (array $row): array => ['player_in_id' => $row['playerInId'], 'player_out_id' => $row['playerOutId']],
            $suggestion,
        )])->assertOk();

        $starting = TeamPlayer::whereIn('game_match_team_id', [$match->team_a_id, $match->team_b_id])->where('is_starter', true)->pluck('player_id');
        $out = $players->pluck('id')->diff($starting)->merge(array_column($suggestion, 'playerOutId'));
        expect($out)->toHaveCount(6)->and($out->intersect($previouslyOut))->toBeEmpty();
        $previouslyOut = $out;
        $match->update(['status' => 'finished']);
    }

    $standings = collect(app(RotationService::class)->standings($players->modelKeys()));
    foreach ([RotationService::FIRST_HALF, RotationService::SECOND_HALF] as $half) {
        $served = $standings->map->served($half);
        expect($served->max() - $served->min())->toBeLessThanOrEqual(2);
    }
});

it('adds the starting counts and starts newcomers level with the fewest', function (): void {
    $this->actingAs($this->admin)
        ->putJson(ROTATION_URI.'/starting-counts', ['players' => [
            ['player_id' => $this->ana->id, 'first_half' => 4, 'second_half' => 2],
            ['player_id' => $this->bia->id, 'first_half' => 3, 'second_half' => 5],
        ]])
        ->assertOk();
    rotationMatch('2027-01-02', [$this->bia], [$this->ana, $this->caio]);

    $this->getJson(ROTATION_URI)->assertOk()->assertExactJson(['data' => [
        [
            'playerId' => $this->ana->id, 'name' => 'Ana', 'nickname' => null,
            'firstHalf' => ['starting' => 4, 'base' => 4, 'total' => 5, 'dates' => ['2027-01-02']],
            'secondHalf' => ['starting' => 2, 'base' => 2, 'total' => 2, 'dates' => []],
        ],
        [
            'playerId' => $this->bia->id, 'name' => 'Bia', 'nickname' => null,
            'firstHalf' => ['starting' => 3, 'base' => 3, 'total' => 3, 'dates' => []],
            'secondHalf' => ['starting' => 5, 'base' => 5, 'total' => 5, 'dates' => []],
        ],
        [
            'playerId' => $this->caio->id, 'name' => 'Caio', 'nickname' => null,
            'firstHalf' => ['starting' => null, 'base' => 3, 'total' => 4, 'dates' => ['2027-01-02']],
            'secondHalf' => ['starting' => null, 'base' => 2, 'total' => 2, 'dates' => []],
        ],
    ]]);
});

it('lists the current members only', function (): void {
    Player::factory()->guest()->create();
    $this->bia->update(['status' => 'inactive']);

    expect(servedDates()->keys()->all())->toBe(['Ana', 'Caio']);
});

it('validates the starting counts', function (): void {
    $this->actingAs($this->admin)
        ->putJson(ROTATION_URI.'/starting-counts', ['players' => [['player_id' => 0, 'first_half' => -1]]])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['players.0.player_id', 'players.0.first_half', 'players.0.second_half']);
});

it('shows the scale to every role but lets only administrators change it', function (): void {
    $this->getJson(ROTATION_URI)->assertUnauthorized();
    $this->putJson(ROTATION_URI.'/starting-counts')->assertUnauthorized();

    $this->actingAs(User::factory()->create(['player_id' => $this->ana->id]));
    $this->getJson(ROTATION_URI)->assertOk();
    $this->putJson(ROTATION_URI.'/starting-counts', ['players' => [
        ['player_id' => $this->ana->id, 'first_half' => 9, 'second_half' => 9],
    ]])->assertForbidden();
});
