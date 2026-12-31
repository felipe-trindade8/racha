<?php

use App\Models\Player;
use App\Models\User;

it('lets an administrator update any player', function (): void {
    $player = Player::factory()->create(['name' => 'Old Name']);
    $admin = User::factory()->administrator()->create();

    $this->withToken($admin->createToken('api')->plainTextToken)
        ->putJson("/api/v1/players/{$player->id}", ['name' => 'New Name'])
        ->assertOk()
        ->assertJsonPath('data.name', 'New Name');

    expect($player->fresh()->name)->toBe('New Name');
});

it('lets a player update their own linked record', function (): void {
    $player = Player::factory()->create(['nickname' => 'Old']);
    $user = User::factory()->create(['player_id' => $player->id]);

    $this->withToken($user->createToken('api')->plainTextToken)
        ->putJson("/api/v1/players/{$player->id}", ['nickname' => 'New'])
        ->assertOk()
        ->assertJsonPath('data.nickname', 'New');
});

it('forbids a player from updating another player record', function (): void {
    $own = Player::factory()->create();
    $other = Player::factory()->create();
    $user = User::factory()->create(['player_id' => $own->id]);

    $this->withToken($user->createToken('api')->plainTextToken)
        ->putJson("/api/v1/players/{$other->id}", ['nickname' => 'Hacked'])
        ->assertStatus(403);
});

it('validates the payload when updating a player', function (): void {
    $player = Player::factory()->create();
    $admin = User::factory()->administrator()->create();

    $this->withToken($admin->createToken('api')->plainTextToken)
        ->putJson("/api/v1/players/{$player->id}", [
            'rating' => 9,
            'status' => 'unknown',
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['rating', 'status']);
});

it('requires authentication to update a player', function (): void {
    $player = Player::factory()->create();

    $this->putJson("/api/v1/players/{$player->id}", ['name' => 'X'])
        ->assertStatus(401);
});

it('lets only administrators change who is a guest', function (): void {
    $player = Player::factory()->guest()->create();

    $this->actingAs(User::factory()->create(['player_id' => $player->id]))
        ->putJson("/api/v1/players/{$player->id}", ['is_guest' => false])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['is_guest']);
    expect($player->fresh()->is_guest)->toBeTrue();

    $this->actingAs(User::factory()->administrator()->create())
        ->putJson("/api/v1/players/{$player->id}", ['is_guest' => false])
        ->assertOk()
        ->assertJsonPath('data.isGuest', false);
});

it('forbids a player from changing their own rating or status', function (string $field, int|string $value): void {
    $player = Player::factory()->create(['name' => 'Ana', 'rating' => 3]);
    $user = User::factory()->create(['player_id' => $player->id]);

    $this->actingAs($user)
        ->putJson("/api/v1/players/{$player->id}", ['name' => 'Bia', $field => $value])
        ->assertStatus(422)
        ->assertJsonValidationErrors([$field]);

    expect($player->fresh())
        ->name->toBe('Ana')
        ->rating->toBe(3)
        ->status->value->toBe('active');
})->with([
    'rating' => ['rating', 5],
    'status' => ['status', 'inactive'],
]);

it('lets an administrator change the rating and status', function (): void {
    $player = Player::factory()->create(['rating' => 3]);

    $this->actingAs(User::factory()->administrator()->create())
        ->putJson("/api/v1/players/{$player->id}", ['rating' => 5, 'status' => 'injured'])
        ->assertOk()
        ->assertJsonPath('data.rating', 5)
        ->assertJsonPath('data.status', 'injured');
});

it('lets only administrators change the joining date', function (): void {
    $player = Player::factory()->create();

    $this->actingAs(User::factory()->create(['player_id' => $player->id]))
        ->putJson("/api/v1/players/{$player->id}", ['joined_at' => '2004-05-01'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['joined_at']);

    $this->actingAs(User::factory()->administrator()->create())
        ->putJson("/api/v1/players/{$player->id}", ['joined_at' => '2004-05-01'])
        ->assertOk()
        ->assertJsonPath('data.joinedAt', '2004-05-01');

    $this->putJson("/api/v1/players/{$player->id}", ['joined_at' => null])
        ->assertOk()
        ->assertJsonPath('data.joinedAt', null);
});

it('refuses a joining date in the future', function (): void {
    $player = Player::factory()->create();
    $this->actingAs(User::factory()->administrator()->create());

    $this->putJson("/api/v1/players/{$player->id}", ['joined_at' => today()->addDay()->toDateString()])
        ->assertStatus(422)
        ->assertJsonPath('errors.joined_at.0', 'O campo data de entrada deve ser uma data igual ou anterior a hoje.');

    $this->putJson("/api/v1/players/{$player->id}", ['joined_at' => today()->toDateString()])->assertOk();
});
