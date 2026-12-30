<?php

use App\Enums\RoleEnum;
use App\Models\Player;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Hash;

beforeEach(function (): void {
    $this->player = Player::factory()->create(['name' => 'Ana']);
    $this->uri = "/api/v1/players/{$this->player->id}/login";
    $this->adminToken = User::factory()->administrator()->create()->createToken('api')->plainTextToken;
});

it('creates a login the player can sign in with', function (): void {
    $this->withToken($this->adminToken)
        ->putJson($this->uri, ['email' => 'ana@example.com', 'password' => 'first-pass'])
        ->assertCreated()
        ->assertJsonPath('data.playerId', $this->player->id)
        ->assertJsonPath('data.email', 'ana@example.com')
        ->assertJsonMissingPath('data.password');

    $this->postJson('/api/v1/auth/login', ['email' => 'ana@example.com', 'password' => 'first-pass'])
        ->assertOk()
        ->assertJsonPath('data.user.name', 'Ana')
        ->assertJsonPath('data.user.role', RoleEnum::Player->value)
        ->assertJsonPath('data.user.player_id', $this->player->id);
});

it('keeps the password and sessions when only the email changes', function (): void {
    $user = User::factory()->create(['player_id' => $this->player->id]);
    $user->createToken('api');

    $this->withToken($this->adminToken)
        ->putJson($this->uri, ['email' => 'new@example.com'])
        ->assertOk()
        ->assertJsonPath('data.email', 'new@example.com');

    expect(Hash::check('password', $user->fresh()->password))->toBeTrue()
        ->and($user->tokens()->count())->toBe(1)
        ->and(User::where('player_id', $this->player->id)->count())->toBe(1);
});

it('signs the player out everywhere when the password is reset', function (): void {
    $user = User::factory()->create(['player_id' => $this->player->id]);
    $user->createToken('api');

    $this->withToken($this->adminToken)
        ->putJson($this->uri, ['email' => $user->email, 'password' => 'second-pass'])
        ->assertOk();

    expect(Hash::check('second-pass', $user->fresh()->password))->toBeTrue()
        ->and($user->tokens()->count())->toBe(0);
});

it('validates the login', function (array $payload, string $field): void {
    User::factory()->create(['email' => 'taken@example.com']);

    $this->withToken($this->adminToken)
        ->putJson($this->uri, $payload)
        ->assertStatus(422)
        ->assertJsonValidationErrors([$field]);
})->with([
    'email taken' => [['email' => 'taken@example.com', 'password' => 'first-pass'], 'email'],
    'invalid email' => [['email' => 'nope', 'password' => 'first-pass'], 'email'],
    'missing first password' => [['email' => 'ana@example.com'], 'password'],
    'short password' => [['email' => 'ana@example.com', 'password' => 'short'], 'password'],
]);

it('shows the login, or null when there is none', function (): void {
    $this->withToken($this->adminToken)->getJson($this->uri)->assertOk()->assertJsonPath('data', null);

    $user = User::factory()->create(['player_id' => $this->player->id]);

    $this->withToken($this->adminToken)->getJson($this->uri)->assertOk()->assertJsonPath('data.email', $user->email);
});

it('forbids a player from managing logins, even their own', function (string $method): void {
    $user = User::factory()->create(['player_id' => $this->player->id]);

    $this->withToken($user->createToken('api')->plainTextToken)
        ->json($method, $this->uri, ['email' => 'x@example.com', 'password' => 'first-pass'])
        ->assertForbidden();
})->with(['GET', 'PUT']);

it('requires authentication', function (string $method): void {
    $this->json($method, $this->uri)->assertUnauthorized();
})->with(['GET', 'PUT']);

it('allows at most one login per player', function (): void {
    User::factory()->create(['player_id' => $this->player->id]);
    User::factory()->create(['player_id' => $this->player->id]);
})->throws(UniqueConstraintViolationException::class);
