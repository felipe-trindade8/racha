<?php

use App\Enums\GameMatchStatusEnum;
use App\Models\GameMatch;
use App\Models\TeamPlayer;
use App\Models\User;

it('reopens a finished match keeping its results and ratings', function (): void {
    $match = GameMatch::factory()->withTeams()->finished()->create();
    $match->refresh()->teamA->update(['result' => '3']);
    $teamPlayer = TeamPlayer::factory()->forTeam($match->teamA)->create(['game_rating' => 4]);
    $admin = User::factory()->administrator()->create();

    $this->withToken($admin->createToken('api')->plainTextToken)
        ->patchJson("/api/v1/matches/{$match->id}/reopen")
        ->assertOk()
        ->assertJsonPath('data.status', GameMatchStatusEnum::Planned->value)
        ->assertJsonPath('data.teams.0.result', '3')
        ->assertJsonPath('data.teams.0.players.0.gameRating', 4)
        ->assertJsonPath('data.teams.0.players.0.player.id', $teamPlayer->player_id);

    expect($match->fresh()->status)->toBe(GameMatchStatusEnum::Planned);
});

it('rejects reopening a planned match', function (): void {
    $match = GameMatch::factory()->withTeams()->create();
    $admin = User::factory()->administrator()->create();

    $this->withToken($admin->createToken('api')->plainTextToken)
        ->patchJson("/api/v1/matches/{$match->id}/reopen")
        ->assertStatus(422)
        ->assertJsonValidationErrors(['status']);
});

it('forbids a player from reopening a match', function (): void {
    $match = GameMatch::factory()->withTeams()->finished()->create();

    $this->withToken(User::factory()->create()->createToken('api')->plainTextToken)
        ->patchJson("/api/v1/matches/{$match->id}/reopen")
        ->assertForbidden();

    expect($match->fresh()->status)->toBe(GameMatchStatusEnum::Finished);
});

it('requires authentication to reopen a match', function (): void {
    $match = GameMatch::factory()->withTeams()->finished()->create();

    $this->patchJson("/api/v1/matches/{$match->id}/reopen")->assertUnauthorized();
});
