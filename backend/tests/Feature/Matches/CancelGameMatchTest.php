<?php

use App\Enums\GameMatchStatusEnum;
use App\Models\Attendance;
use App\Models\GameMatch;
use App\Models\Player;
use App\Models\User;
use App\Services\AttendanceService;

beforeEach(function (): void {
    $this->match = GameMatch::factory()->withTeams()->create()->fresh();
    $this->uri = "/api/v1/matches/{$this->match->id}";
    $this->admin = User::factory()->administrator()->create();
});

it('cancels a planned match and reopens it', function (): void {
    $this->actingAs($this->admin)
        ->patchJson("{$this->uri}/cancel")
        ->assertOk()
        ->assertJsonPath('data.status', 'cancelled')
        ->assertJsonCount(2, 'data.teams');

    $this->patchJson("{$this->uri}/reopen")->assertOk()->assertJsonPath('data.status', 'planned');
});

it('only cancels a planned match', function (string $status): void {
    $this->match->update(['status' => $status]);

    $this->actingAs($this->admin)
        ->patchJson("{$this->uri}/cancel")
        ->assertStatus(422)
        ->assertJsonValidationErrors(['status']);

    expect($this->match->fresh()->status->value)->toBe($status);
})->with(['finished', 'cancelled']);

it('locks a cancelled match', function (string $method, string $path, array $payload): void {
    $attendance = Attendance::factory()->forMatch($this->match)->confirmed()->create();
    $this->match->update(['status' => GameMatchStatusEnum::Cancelled]);

    $this->actingAs($this->admin)
        ->json($method, $this->uri.str_replace('{attendance}', (string) $attendance->id, $path), [
            ...$payload,
            'player_id' => $attendance->player_id,
        ])
        ->assertStatus(422);

    expect($this->match->fresh()->status)->toBe(GameMatchStatusEnum::Cancelled);
})->with([
    'attendance' => ['POST', '/attendance', ['status' => 'available']],
    'arrival' => ['PATCH', '/attendance/{attendance}/arrival', ['arrival' => 'late']],
    'teams' => ['POST', '/teams/generate', []],
    'substitution suggestion' => ['GET', '/substitutions/suggestion', []],
    'substitutions' => ['PUT', '/substitutions', ['substitutions' => []]],
    'score' => ['PATCH', '/score', ['team_a_result' => '1', 'team_b_result' => '0']],
]);

it('does not count a cancelled match as missed', function (): void {
    $this->travelTo('2027-01-01');
    $player = Player::factory()->create();
    $played = GameMatch::factory()->finished()->create(['date' => '2027-01-02']);
    Attendance::factory()->forMatch($played)->forPlayer($player)->confirmed()->create();
    GameMatch::factory()->create(['date' => '2027-01-09', 'status' => GameMatchStatusEnum::Cancelled]);
    $this->match->update(['date' => '2027-01-16']);

    expect(app(AttendanceService::class)->absentFromPreviousMatch($this->match, [$player->id]))->toBe([]);
});

it('forbids players and guests from cancelling', function (): void {
    $this->patchJson("{$this->uri}/cancel")->assertUnauthorized();
    $this->actingAs(User::factory()->create())->patchJson("{$this->uri}/cancel")->assertForbidden();

    expect($this->match->fresh()->status)->toBe(GameMatchStatusEnum::Planned);
});
