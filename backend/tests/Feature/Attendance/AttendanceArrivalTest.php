<?php

use App\Enums\AttendanceArrivalEnum;
use App\Enums\AttendanceStatusEnum;
use App\Models\Attendance;
use App\Models\GameMatch;
use App\Models\Player;
use App\Models\User;
use App\Services\AttendanceService;

beforeEach(function (): void {
    $this->match = GameMatch::factory()->create(['date' => '2027-01-02']);
    $this->attendance = Attendance::factory()->forMatch($this->match)->confirmed()->create();
    $this->uri = "/api/v1/matches/{$this->match->id}/attendance/{$this->attendance->id}/arrival";
    $this->admin = User::factory()->administrator()->create();
});

it('marks answers after noon on match day as late', function (string $now, AttendanceArrivalEnum $arrival): void {
    $this->travelTo($now);

    $attendance = app(AttendanceService::class)
        ->confirm(Player::factory()->create(), $this->match, AttendanceStatusEnum::Available);

    expect($attendance->fresh()->arrival)->toBe($arrival);
})->with([
    'at the deadline' => ['2027-01-02 12:00:00', AttendanceArrivalEnum::OnTime],
    'after the deadline' => ['2027-01-02 12:00:01', AttendanceArrivalEnum::Late],
]);

it('only turns late when the answer changes after the deadline', function (): void {
    $this->travelTo('2027-01-02 13:00');
    $confirm = fn (AttendanceStatusEnum $status) => app(AttendanceService::class)
        ->confirm($this->attendance->player, $this->match, $status)->fresh()->arrival;

    expect($confirm(AttendanceStatusEnum::Available))->toBe(AttendanceArrivalEnum::OnTime)
        ->and($confirm(AttendanceStatusEnum::Missing))->toBe(AttendanceArrivalEnum::Late);
});

it('keeps a no-show when the player answers again', function (): void {
    $this->attendance->update(['arrival' => AttendanceArrivalEnum::Absent]);

    $attendance = app(AttendanceService::class)
        ->confirm($this->attendance->player, $this->match, AttendanceStatusEnum::Missing);

    expect($attendance->arrival)->toBe(AttendanceArrivalEnum::Absent);
});

it('lets an administrator mark the arrival', function (): void {
    $this->actingAs($this->admin)
        ->patchJson($this->uri, ['arrival' => 'absent'])
        ->assertOk()
        ->assertJsonPath('data.arrival', 'absent')
        ->assertJsonPath('data.player.id', $this->attendance->player_id);

    expect($this->attendance->fresh()->arrival)->toBe(AttendanceArrivalEnum::Absent);
});

it('validates the arrival', function (): void {
    $this->actingAs($this->admin)
        ->patchJson($this->uri, ['arrival' => 'early'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['arrival']);
});

it('locks the arrivals of a finished match', function (): void {
    $this->match->update(['status' => 'finished']);

    $this->actingAs($this->admin)->patchJson($this->uri, ['arrival' => 'late'])->assertStatus(422);
});

it('does not find the attendance of another match', function (): void {
    $other = GameMatch::factory()->create();

    $this->actingAs($this->admin)
        ->patchJson("/api/v1/matches/{$other->id}/attendance/{$this->attendance->id}/arrival", ['arrival' => 'late'])
        ->assertNotFound();
});

it('forbids players and guests from marking arrivals', function (): void {
    $this->patchJson($this->uri, ['arrival' => 'late'])->assertUnauthorized();

    $this->actingAs(User::factory()->create(['player_id' => $this->attendance->player_id]))
        ->patchJson($this->uri, ['arrival' => 'late'])
        ->assertForbidden();
});

it('confirms a player and marks the arrival in one step, even after the deadline', function (string $arrival): void {
    $this->travelTo('2027-01-02 15:45');
    $player = Player::factory()->create();

    $this->actingAs($this->admin)
        ->postJson("/api/v1/matches/{$this->match->id}/attendance", [
            'player_id' => $player->id,
            'status' => 'available',
            'arrival' => $arrival,
        ])
        ->assertCreated()
        ->assertJsonPath('data.status', 'available')
        ->assertJsonPath('data.confirmed', true)
        ->assertJsonPath('data.arrival', $arrival);
})->with(['on_time', 'late', 'absent']);

it('only takes an arrival together with the available status', function (): void {
    $this->actingAs($this->admin)
        ->postJson("/api/v1/matches/{$this->match->id}/attendance", [
            'player_id' => $this->attendance->player_id,
            'status' => 'injured',
            'arrival' => 'on_time',
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['arrival']);
});

it('forbids players from marking their own arrival when confirming', function (): void {
    $player = Player::factory()->create();

    $this->actingAs(User::factory()->create(['player_id' => $player->id]))
        ->postJson("/api/v1/matches/{$this->match->id}/attendance", ['status' => 'available', 'arrival' => 'on_time'])
        ->assertForbidden();

    expect($this->match->attendances()->whereBelongsTo($player)->exists())->toBeFalse();
});
