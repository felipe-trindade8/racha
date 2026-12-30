<?php

use App\Models\Attendance;
use App\Models\FinancialTransaction;
use App\Models\GameMatch;
use App\Models\Player;
use App\Models\User;

beforeEach(function (): void {
    $this->match = GameMatch::factory()->create();
    $this->uri = "/api/v1/matches/{$this->match->id}/attendance";
    $this->debtor = Player::factory()->create();
    FinancialTransaction::factory()->income()->forPlayer($this->debtor)
        ->create(['description' => 'Monthly payment 2020-01']);
    Attendance::factory()->forMatch($this->match)->forPlayer($this->debtor)->confirmed()->create();
});

it('shows an administrator who is overdue', function (): void {
    $this->withToken(User::factory()->administrator()->create()->createToken('api')->plainTextToken)
        ->getJson($this->uri)
        ->assertOk()
        ->assertJsonPath('data.0.isOverdue', true);
});

it('shows players only their own debt', function (): void {
    $other = User::factory()->create(['player_id' => Player::factory()->create()->id]);
    $this->actingAs($other)->getJson($this->uri)->assertOk()->assertJsonMissingPath('data.0.isOverdue');

    $own = User::factory()->create(['player_id' => $this->debtor->id]);
    $this->actingAs($own)->getJson($this->uri)->assertOk()->assertJsonPath('data.0.isOverdue', true);
    $this->actingAs($own)
        ->postJson($this->uri, ['status' => 'available'])
        ->assertOk()
        ->assertJsonPath('data.isOverdue', true);
});
