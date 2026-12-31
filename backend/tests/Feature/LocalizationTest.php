<?php

use App\Models\FinancialTransaction;
use App\Models\GameMatchTeam;
use App\Models\User;
use Illuminate\Support\Arr;

it('answers framework errors in Portuguese', function (): void {
    $this->getJson('/api/v1/players')
        ->assertUnauthorized()
        ->assertExactJson(['message' => 'Faça login para continuar.']);

    $this->actingAs(User::factory()->create())
        ->getJson('/api/v1/players')
        ->assertForbidden()
        ->assertJsonPath('message', 'Você não tem permissão para fazer isso.');
});

it('answers validation errors in Portuguese, naming the fields', function (): void {
    $this->postJson('/api/v1/auth/login', [])
        ->assertStatus(422)
        ->assertJsonPath('message', 'O campo e-mail é obrigatório. (e mais 1 erro)')
        ->assertJsonPath('errors.password.0', 'O campo senha é obrigatório.');
});

it('translates every validation message of the framework', function (): void {
    $keys = fn (string $path): array => array_keys(Arr::dot(Arr::except(require $path, ['custom', 'attributes'])));

    expect(array_diff(
        $keys(base_path('vendor/laravel/framework/src/Illuminate/Translation/lang/en/validation.php')),
        $keys(lang_path('pt_BR/validation.php')),
    ))->toBe([]);
});

it('translates every message of the application', function (): void {
    $translated = json_decode(file_get_contents(lang_path('pt_BR.json')), true);
    $files = [base_path('bootstrap/app.php')];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path(), FilesystemIterator::SKIP_DOTS)) as $file) {
        $files[] = $file->getPathname();
    }

    $messages = collect($files)->flatMap(function (string $file): array {
        preg_match_all("/__\\('([^']+)'/", file_get_contents($file), $matches);

        return $matches[1];
    });

    expect($messages)->not->toBeEmpty()
        ->and($messages->diff(array_keys($translated))->all())->toBe([]);
});

it('translates the texts already stored', function (): void {
    $charge = FinancialTransaction::factory()->create(['description' => 'Monthly payment 2026-06']);
    $other = FinancialTransaction::factory()->create(['description' => 'Monthly payment refund']);
    $team = GameMatchTeam::factory()->create(['team_name' => 'Blue']);
    $migration = require database_path('migrations/2026_12_31_140000_translate_stored_texts_to_portuguese.php');

    $migration->up();
    expect($charge->fresh()->description)->toBe('Mensalidade 2026-06')
        ->and($other->fresh()->description)->toBe('Monthly payment refund')
        ->and($team->fresh()->team_name)->toBe('Azul');

    $migration->down();
    expect($charge->fresh()->description)->toBe('Monthly payment 2026-06')
        ->and($team->fresh()->team_name)->toBe('Blue');
});
