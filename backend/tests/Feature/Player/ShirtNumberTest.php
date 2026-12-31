<?php

use App\Models\Player;
use App\Models\User;

beforeEach(function (): void {
    $this->admin = User::factory()->administrator()->create();
});

it('saves a player with or without a shirt number', function (array $number, ?int $saved): void {
    $this->actingAs($this->admin)
        ->postJson('/api/v1/players', ['name' => 'Ana', 'rating' => 3, 'status' => 'active', ...$number])
        ->assertCreated()
        ->assertJsonPath('data.shirtNumber', $saved);
})->with([[['shirt_number' => 10], 10], [['shirt_number' => null], null], [[], null]]);

it('rejects numbers outside 1 to 99', function (mixed $number): void {
    $player = Player::factory()->create();

    $this->actingAs($this->admin)
        ->putJson("/api/v1/players/{$player->id}", ['shirt_number' => $number])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['shirt_number']);
})->with([0, 100, 'dez']);

it('lets two players share a number and lists who wears it', function (): void {
    [$ana, $bia] = Player::factory()->count(2)->create();
    Player::factory()->create(['shirt_number' => 7]);
    $this->actingAs($this->admin);

    foreach ([$ana, $bia] as $player) {
        $this->putJson("/api/v1/players/{$player->id}", ['shirt_number' => 10])->assertOk();
    }

    $ids = $this->getJson('/api/v1/players?shirt_number=10')->assertOk()->json('data.*.id');
    expect($ids)->toEqualCanonicalizing([$ana->id, $bia->id]);
});

it('does not let players change their own number', function (): void {
    $player = Player::factory()->create(['shirt_number' => 7]);
    $user = User::factory()->create(['player_id' => $player->id]);

    $this->actingAs($user)
        ->putJson("/api/v1/players/{$player->id}", ['shirt_number' => 10])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['shirt_number']);
    expect($player->fresh()->shirt_number)->toBe(7);
});
