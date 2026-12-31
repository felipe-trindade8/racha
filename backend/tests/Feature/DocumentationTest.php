<?php

use Illuminate\Routing\Route as RegisteredRoute;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/** The documentation is open in the local environment only. */
beforeEach(fn () => app()->detectEnvironment(fn (): string => 'local'));

/**
 * The generated OpenAPI document.
 *
 * @return array<string, mixed>
 */
function openApiDocument(): array
{
    return test()->getJson('/api/documentation.json')->assertOk()->json();
}

/**
 * Every versioned API route as [document path, method, requires auth].
 *
 * @return list<array{string, string, bool}>
 */
function versionedRoutes(): array
{
    return collect(Route::getRoutes()->getRoutes())
        ->filter(fn (RegisteredRoute $route): bool => Str::startsWith($route->uri(), 'api/v1/'))
        ->map(fn (RegisteredRoute $route): array => [
            Str::after($route->uri(), 'api/v1'),
            Str::lower($route->methods()[0]),
            in_array('auth:sanctum', $route->gatherMiddleware(), true),
        ])
        ->values()
        ->all();
}

it('serves the Swagger UI', function (): void {
    $this->get('/api/documentation')
        ->assertOk()
        ->assertSee('SwaggerUIBundle');
});

it('hides the documentation outside the local environment', function (string $path): void {
    app()->detectEnvironment(fn (): string => 'production');

    $this->get($path)->assertForbidden();
})->with(['/api/documentation', '/api/documentation.json']);

it('documents every versioned endpoint and its authentication', function (): void {
    $document = openApiDocument();
    $routes = versionedRoutes();

    expect($routes)->not->toBeEmpty();

    foreach ($routes as [$path, $method, $requiresAuth]) {
        $operation = $document['paths'][$path][$method] ?? null;

        expect($operation)->not->toBeNull("{$method} {$path} is not documented");
        // The bearer scheme applies globally; public endpoints opt out with [].
        expect(($operation['security'] ?? $document['security']) !== [])
            ->toBe($requiresAuth, "{$method} {$path} has the wrong security");
    }
});

it('groups the endpoints by feature', function (): void {
    $tags = collect(openApiDocument()['paths'])
        ->flatMap(fn (array $operations) => collect($operations)->pluck('tags'))
        ->flatten()
        ->unique()
        ->sort()
        ->values()
        ->all();

    expect($tags)->toBe(['Attendance', 'Auth', 'Finance', 'Health', 'Matches', 'Players', 'Positions', 'Reports', 'Rotation']);
});

it('documents the resource of each paginated list', function (string $path, string $resource): void {
    $schema = openApiDocument()['paths'][$path]['get']['responses']['200']['content']['application/json']['schema'];

    expect($schema['properties']['data']['items'])->toBe(['$ref' => "#/components/schemas/{$resource}"])
        ->and(array_keys($schema['properties']['meta']['properties']))
        ->toBe(['current_page', 'per_page', 'total', 'last_page']);
})->with([
    ['/players', 'PlayerResource'],
    ['/matches', 'GameMatchResource'],
    ['/matches/history', 'GameMatchHistoryResource'],
    ['/matches/{gameMatch}/attendance', 'AttendanceResource'],
    ['/financial-transactions', 'FinancialTransactionResource'],
]);
