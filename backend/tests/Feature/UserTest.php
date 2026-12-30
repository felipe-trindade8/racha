<?php

use App\Enums\PlayerStatusEnum;
use App\Enums\RoleEnum;
use App\Models\Player;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;

it('defaults a factory user to the player role with no player_id', function (): void {
    $user = User::factory()->create();

    expect($user->role)->toBe(RoleEnum::Player)
        ->and($user->player_id)->toBeNull();
});

it('casts the role attribute to the RoleEnum', function (): void {
    $user = User::factory()->create();

    expect($user->role)->toBeInstanceOf(RoleEnum::class);
});

it('hashes the password instead of storing it in plain text', function (): void {
    $user = User::factory()->create();

    expect($user->password)->not->toBe('password')
        ->and(Hash::check('password', $user->password))->toBeTrue();
});

it('creates an administrator through the factory state', function (): void {
    $user = User::factory()->administrator()->create();

    expect($user->role)->toBe(RoleEnum::Administrator);
});

it('seeds a player user linked to an active player', function (): void {
    $this->seed(DatabaseSeeder::class);

    $user = User::where('email', 'player@example.com')->sole();

    expect($user->role)->toBe(RoleEnum::Player)
        ->and(Player::findOrFail($user->player_id)->status)->toBe(PlayerStatusEnum::Active);
});

it('seeds a single administrator user', function (): void {
    $this->seed(DatabaseSeeder::class);

    expect(User::where('role', RoleEnum::Administrator->value)->count())->toBe(1);
});
