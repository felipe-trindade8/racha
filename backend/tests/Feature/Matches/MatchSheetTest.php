<?php

use App\Models\Attendance;
use App\Models\GameMatch;
use App\Models\Player;
use App\Models\User;
use App\Services\MatchSheetService;
use Illuminate\Testing\TestResponse;

beforeEach(function (): void {
    $this->match = GameMatch::factory()->withTeams()->create(['date' => '2027-01-02'])->fresh();
    $this->match->teamA->update(['team_name' => 'Azul']);
    $this->match->teamB->update(['team_name' => 'Vermelho']);
    $this->admin = User::factory()->administrator()->create();
});

/** Confirm a new player with the given name for the match. */
function sheetPlayer(string $name, array $attendance = []): Player
{
    $player = Player::factory()->create(['name' => $name, 'nickname' => null, 'joined_at' => '2020-01-01']);
    Attendance::factory()->forMatch(test()->match)->forPlayer($player)->confirmed()->create($attendance);

    return $player;
}

function downloadSheet(): TestResponse
{
    return test()->actingAs(test()->admin)->get('/api/v1/matches/'.test()->match->id.'/sheet');
}

/** How many pages the PDF has. */
function pageCount(string $pdf): int
{
    return preg_match_all('#/Type\s*/Page\b(?!s)#', $pdf);
}

it('shows who starts, enters, came and is missing, without private data', function (): void {
    [$joao, $ines, $rui] = [sheetPlayer('João'), sheetPlayer('Inês', ['arrival' => 'late']), sheetPlayer('Rui')];
    sheetPlayer('Téo', ['arrival' => 'absent']);
    sheetPlayer('Lia', ['status' => 'injured']);
    sheetPlayer('Ivo', ['status' => 'missing']);
    Player::factory()->create(['name' => 'Zeca', 'nickname' => null, 'joined_at' => '2020-01-01']);
    Player::factory()->create(['name' => 'Novato', 'joined_at' => '2027-01-03']);
    Player::factory()->guest()->create(['joined_at' => '2020-01-01']);
    $this->match->teamA->teamPlayers()->create(['player_id' => $joao->id, 'is_starter' => true, 'slot' => 0]);
    $this->match->teamA->teamPlayers()->create(['player_id' => $rui->id, 'is_starter' => false]);
    $this->match->teamA->substitutions()->create(['player_in_id' => $rui->id, 'player_out_id' => $joao->id]);
    $this->match->teamA->update(['result' => '3']);
    $this->match->update(['status' => 'finished', 'notes' => 'Campo molhado']);

    $data = app(MatchSheetService::class)->data($this->match->fresh());

    expect($data['date'])->toBe('02/01/2027')
        ->and($data['notes'])->toBe('Campo molhado')
        ->and($data['teams'][0]['result'])->toBe('3')
        ->and($data['teams'][0]['starters'])->toHaveCount(7)
        ->and($data['teams'][0]['starters'][0]['name'])->toBe('João')
        ->and($data['reserves']->filter()->all())->toBe(['Inês', 'Rui'])
        ->and($data['substitutions'][0])->toBe(['team' => 'Azul', 'in' => 'Rui', 'out' => 'João'])
        ->and($data['present']->pluck('note', 'name')->all())
        ->toBe(['Inês' => 'atrasado', 'João' => 'no horário', 'Rui' => 'no horário'])
        ->and($data['missing']->pluck('note', 'name')->all())
        ->toBe(['Ivo' => 'não vai', 'Lia' => 'lesionado', 'Téo' => 'faltou', 'Zeca' => 'sem resposta']);

    $html = view('match-sheet', [...$data, 'size' => 9])->render();
    expect($html)->toContain('Inês')->not->toContain($joao->phone);
});

it('leaves blank what is not known before the teams are made', function (): void {
    sheetPlayer('Ana');

    $data = app(MatchSheetService::class)->data($this->match);

    expect($data['teams'][1]['starters']->filter())->toBeEmpty()
        ->and($data['reserves']->filter())->toBeEmpty()
        ->and($data['present']->all())->toBe([['name' => 'Ana', 'note' => null]]);

    $response = downloadSheet()->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('Content-Disposition', 'attachment; filename="sumula-2027-01-02.pdf"');
    expect($response->getContent())->toStartWith('%PDF-')->and(pageCount($response->getContent()))->toBe(1);
});

it('fits a single page with the whole group and long notes', function (string $notes): void {
    foreach (range(1, 30) as $index) {
        $players[] = sheetPlayer("Maria Aparecida da Conceição {$index}", $index > 25 ? ['status' => 'missing'] : []);
    }
    foreach (array_slice($players, 0, 14) as $index => $player) {
        $team = $index < 7 ? $this->match->teamA : $this->match->teamB;
        $team->teamPlayers()->create(['player_id' => $player->id, 'is_starter' => true]);
        if (isset($players[$index + 14]) && $index < 11) {
            $team->substitutions()->create(['player_in_id' => $players[$index + 14]->id, 'player_out_id' => $player->id]);
        }
    }
    $this->match->update(['notes' => $notes]);

    expect(pageCount(downloadSheet()->assertOk()->getContent()))->toBe(1);
})->with([
    'short notes' => 'Chuva forte.',
    'many lines' => str_repeat("a\n", 999),
    'longest text' => str_repeat('Chuva forte. ', 153),
]);

it('gives the sheet to administrators only', function (): void {
    $this->getJson("/api/v1/matches/{$this->match->id}/sheet")->assertUnauthorized();
    $this->actingAs(User::factory()->create())->getJson("/api/v1/matches/{$this->match->id}/sheet")->assertForbidden();
});
