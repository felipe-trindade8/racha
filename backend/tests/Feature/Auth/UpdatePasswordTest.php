<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;

const NEW_PASSWORD = ['password' => 'brand-new-pass', 'password_confirmation' => 'brand-new-pass'];

it('changes the own password and signs out the other sessions only', function (): void {
    $user = User::factory()->create();
    $user->createToken('other');
    $current = $user->createToken('api');

    $this->withToken($current->plainTextToken)
        ->putJson('/api/v1/auth/password', ['current_password' => 'password', ...NEW_PASSWORD])
        ->assertOk();

    expect(Hash::check('brand-new-pass', $user->fresh()->password))->toBeTrue()
        ->and($user->tokens()->pluck('id')->all())->toBe([$current->accessToken->id]);
});

it('rejects an invalid password change', function (array $payload, string $field): void {
    $user = User::factory()->create();

    $this->withToken($user->createToken('api')->plainTextToken)
        ->putJson('/api/v1/auth/password', $payload)
        ->assertStatus(422)
        ->assertJsonValidationErrors([$field]);

    expect(Hash::check('password', $user->fresh()->password))->toBeTrue();
})->with([
    'wrong current password' => [['current_password' => 'wrong', ...NEW_PASSWORD], 'current_password'],
    'not confirmed' => [['current_password' => 'password', 'password' => 'brand-new-pass'], 'password'],
    'too short' => [['current_password' => 'password', 'password' => 'short', 'password_confirmation' => 'short'], 'password'],
]);

it('requires authentication to change the password', function (): void {
    $this->putJson('/api/v1/auth/password', NEW_PASSWORD)->assertUnauthorized();
});
