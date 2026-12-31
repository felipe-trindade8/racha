<?php

use App\Models\GameMatch;
use App\Models\User;

beforeEach(function (): void {
    $this->match = GameMatch::factory()->withTeams()->create();
    $this->uri = "/api/v1/matches/{$this->match->id}/notes";
    $this->admin = User::factory()->administrator()->create();
});

it('lets an administrator write, change and clear the notes at any status', function (string $status): void {
    $this->match->update(['status' => $status]);
    $this->actingAs($this->admin);

    foreach (["Cancelada:\nchuva forte", 'Campo alagado', null] as $notes) {
        $this->putJson($this->uri, ['notes' => $notes])
            ->assertOk()
            ->assertJsonPath('data.notes', $notes)
            ->assertJsonPath('data.status', $status)
            ->assertJsonCount(2, 'data.teams');
    }

    expect($this->match->fresh()->notes)->toBeNull();
})->with(['planned', 'finished', 'cancelled']);

it('shows the notes to players, who cannot change them', function (): void {
    $this->match->update(['notes' => 'Chuva']);
    $this->actingAs(User::factory()->create());

    $this->getJson("/api/v1/matches/{$this->match->id}")->assertOk()->assertJsonPath('data.notes', 'Chuva');
    $this->putJson($this->uri, ['notes' => 'Sol'])->assertForbidden();
    expect($this->match->fresh()->notes)->toBe('Chuva');
});

it('rejects notes that are missing or too long', function (array $payload): void {
    $this->actingAs($this->admin)
        ->putJson($this->uri, $payload)
        ->assertStatus(422)
        ->assertJsonValidationErrors(['notes']);
})->with([[[]], [['notes' => str_repeat('a', 2001)]]]);

it('requires authentication to write notes', function (): void {
    $this->putJson($this->uri, ['notes' => 'x'])->assertUnauthorized();
});
