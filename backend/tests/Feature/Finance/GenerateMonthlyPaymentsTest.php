<?php

use App\Models\FinancialTransaction;
use App\Models\Player;
use App\Models\User;

it('lets an administrator generate monthly payments', function (): void {
    $admin = User::factory()->administrator()->create();
    Player::factory()->count(2)->create();

    $this->withToken($admin->createToken('api')->plainTextToken)
        ->postJson('/api/v1/financial-transactions/monthly-payments', [
            'date' => '2026-06-14',
            'amount' => 50,
        ])
        ->assertCreated()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.date', '2026-06-14')
        ->assertJsonStructure(['data' => [['id', 'playerId', 'description', 'amount', 'type', 'date', 'status']]]);

    expect(FinancialTransaction::count())->toBe(2);
});

it('does not duplicate when an administrator re-runs the same month', function (): void {
    $admin = User::factory()->administrator()->create();
    Player::factory()->count(2)->create();
    $token = $admin->createToken('api')->plainTextToken;
    $payload = ['date' => '2026-06-14', 'amount' => 50];

    $this->withToken($token)->postJson('/api/v1/financial-transactions/monthly-payments', $payload)->assertCreated();
    $this->withToken($token)->postJson('/api/v1/financial-transactions/monthly-payments', $payload)
        ->assertCreated()
        ->assertJsonCount(2, 'data');

    expect(FinancialTransaction::count())->toBe(2);
});

it('forbids a player from generating monthly payments', function (): void {
    $player = Player::factory()->create();
    $user = User::factory()->create(['player_id' => $player->id]);

    $this->withToken($user->createToken('api')->plainTextToken)
        ->postJson('/api/v1/financial-transactions/monthly-payments', [
            'date' => '2026-06-14',
            'amount' => 50,
        ])
        ->assertStatus(403);

    expect(FinancialTransaction::count())->toBe(0);
});

it('requires authentication to generate monthly payments', function (): void {
    $this->postJson('/api/v1/financial-transactions/monthly-payments', [
        'date' => '2026-06-14',
        'amount' => 50,
    ])->assertStatus(401);
});

it('validates the payload', function (): void {
    $admin = User::factory()->administrator()->create();

    $this->withToken($admin->createToken('api')->plainTextToken)
        ->postJson('/api/v1/financial-transactions/monthly-payments', [
            'date' => '2026-06',
            'amount' => 0,
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['date', 'amount']);
});

it('does not charge guests', function (): void {
    $member = Player::factory()->create();
    Player::factory()->guest()->create();
    Player::factory()->guest()->injured()->create();

    $this->actingAs(User::factory()->administrator()->create())
        ->postJson('/api/v1/financial-transactions/monthly-payments', ['date' => '2026-06-14', 'amount' => 50])
        ->assertCreated();

    expect(FinancialTransaction::pluck('player_id')->all())->toBe([$member->id]);
});
