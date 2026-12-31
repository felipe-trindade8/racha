<?php

use App\Models\FinancialTransaction;
use App\Models\User;

beforeEach(function (): void {
    $this->actingAs(User::factory()->administrator()->create());
});

/** The body of a new transaction. */
function movement(array $overrides = []): array
{
    return ['description' => 'Churrasco', 'amount' => 90, 'type' => 'expense', 'date' => '2026-06-10', ...$overrides];
}

it('saves an expense with or without a category', function (array $category, ?string $saved): void {
    $this->postJson('/api/v1/financial-transactions', movement($category))
        ->assertCreated()
        ->assertJsonPath('data.category', $saved);
})->with([[['category' => 'meat'], 'meat'], [['category' => null], null], [[], null]]);

it('rejects a category that is unknown or on an income', function (array $overrides): void {
    $this->postJson('/api/v1/financial-transactions', movement($overrides))
        ->assertStatus(422)
        ->assertJsonValidationErrors(['category']);
})->with([[['category' => 'travel']], [['category' => 'meat', 'type' => 'income']]]);

it('categorises an existing expense once it is open', function (): void {
    $expense = FinancialTransaction::factory()->expense()->paid()->create();
    $uri = "/api/v1/financial-transactions/{$expense->id}";

    $this->putJson($uri, ['category' => 'bread'])->assertStatus(422);
    $expense->update(['status' => 'open']);
    $this->putJson($uri, ['category' => 'bread'])->assertOk()->assertJsonPath('data.category', 'bread');
    $this->putJson($uri, ['amount' => 5])->assertOk()->assertJsonPath('data.category', 'bread');
});

it('keeps categories away from incomes when updating', function (): void {
    $income = FinancialTransaction::factory()->income()->create();
    $expense = FinancialTransaction::factory()->expense()->create(['category' => 'meat']);

    $this->putJson("/api/v1/financial-transactions/{$income->id}", ['category' => 'meat'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['category']);
    $this->putJson("/api/v1/financial-transactions/{$expense->id}", ['type' => 'income'])
        ->assertOk()
        ->assertJsonPath('data.category', null);
});

it('filters the transactions by category', function (): void {
    $meat = FinancialTransaction::factory()->expense()->create(['category' => 'meat']);
    $none = FinancialTransaction::factory()->expense()->create();
    FinancialTransaction::factory()->income()->create();

    $ids = fn (string $category) => $this->getJson("/api/v1/financial-transactions?category={$category}")
        ->assertOk()
        ->json('data.*.id');

    expect($ids('meat'))->toBe([$meat->id])->and($ids('none'))->toBe([$none->id]);
    $this->getJson('/api/v1/financial-transactions?category=travel')->assertStatus(422);
});

it('totals the expenses of the period by category', function (): void {
    $expense = fn (?string $category, string $amount, string $date = '2026-06-10') => FinancialTransaction::factory()
        ->expense()
        ->paid()
        ->create(['category' => $category, 'amount' => $amount, 'date' => $date]);
    $expense(null, '500.10');
    $expense('meat', '30.20');
    $expense('meat', '30.30');
    $expense('field_rental', '200.00');
    $expense('bread', '99.00', '2026-07-01');
    FinancialTransaction::factory()->income()->paid()->create(['amount' => 70, 'date' => '2026-06-10']);

    $data = $this->getJson('/api/v1/financial-transactions/cash-flow?from=2026-06&to=2026-06')->assertOk()->json('data');

    expect($data['expensesByCategory'])->toBe([
        ['category' => 'field_rental', 'total' => '200.00'],
        ['category' => 'meat', 'total' => '60.50'],
        ['category' => null, 'total' => '500.10'],
    ])->and($data['totals']['expense'])->toBe('760.60');
});
