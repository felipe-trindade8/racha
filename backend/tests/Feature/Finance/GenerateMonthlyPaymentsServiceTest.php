<?php

use App\Enums\FinancialTransactionStatusEnum;
use App\Enums\FinancialTransactionTypeEnum;
use App\Models\FinancialTransaction;
use App\Models\Player;
use App\Services\FinancialTransactionService;

beforeEach(function (): void {
    $this->service = app(FinancialTransactionService::class);
});

it('generates one open income charge per active player dated to the given date', function (): void {
    $active = Player::factory()->count(3)->create();

    $transactions = $this->service->generateMonthlyPayments('2026-06-14', '50.00');

    expect($transactions)->toHaveCount(3);

    foreach ($active as $player) {
        $charge = FinancialTransaction::where('player_id', $player->id)->sole();

        expect($charge->type)->toBe(FinancialTransactionTypeEnum::Income)
            ->and($charge->status)->toBe(FinancialTransactionStatusEnum::Open)
            ->and($charge->amount)->toBe('50.00')
            ->and($charge->date->toDateString())->toBe('2026-06-14')
            ->and($charge->description)->toBe('Monthly payment 2026-06');
    }
});

it('charges injured players half', function (): void {
    $injured = Player::factory()->injured()->create();

    $this->service->generateMonthlyPayments('2026-06-14', '50.00');

    expect(FinancialTransaction::where('player_id', $injured->id)->sole()->amount)->toBe('25.00');
});

it('flags monthly payments as overdue after the second Saturday', function (string $today, array $overdue): void {
    [$june, $july, $paid, $extra] = Player::factory()->count(4)->create()->all();
    foreach ([[$june, '2026-06'], [$july, '2026-07'], [$paid, '2026-06']] as [$player, $month]) {
        FinancialTransaction::factory()->income()->forPlayer($player)
            ->create(['description' => "Monthly payment {$month}"]);
    }
    FinancialTransaction::where('player_id', $paid->id)->update(['status' => 'paid']);
    FinancialTransaction::factory()->income()->forPlayer($extra)->create(['description' => 'Barbecue']);

    $this->travelTo($today);
    $players = ['june' => $june->id, 'july' => $july->id, 'paid' => $paid->id, 'extra' => $extra->id];

    expect($this->service->overduePlayerIds(array_values($players)))
        ->toEqualCanonicalizing(array_values(array_intersect_key($players, array_flip($overdue))));
})->with([
    'on the due date' => ['2026-06-13 18:00', []],
    'the day after' => ['2026-06-14 00:00', ['june']],
    'early in the next month' => ['2026-07-02 12:00', ['june']],
    'after the next due date' => ['2026-07-12 12:00', ['june', 'july']],
]);

it('skips inactive players', function (): void {
    $active = Player::factory()->create();
    Player::factory()->inactive()->create();

    $transactions = $this->service->generateMonthlyPayments('2026-06-14', '50.00');

    expect($transactions)->toHaveCount(1)
        ->and($transactions->first()->player_id)->toBe($active->id);
});

it('does not duplicate charges when re-run for the same month', function (): void {
    Player::factory()->count(2)->create();

    $this->service->generateMonthlyPayments('2026-06-14', '50.00');
    $this->service->generateMonthlyPayments('2026-06-14', '50.00');

    expect(FinancialTransaction::count())->toBe(2);
});

it('does not duplicate charges when re-run for a different day of the same month', function (): void {
    Player::factory()->count(2)->create();

    $this->service->generateMonthlyPayments('2026-06-05', '50.00');
    $this->service->generateMonthlyPayments('2026-06-20', '50.00');

    expect(FinancialTransaction::count())->toBe(2);
});

it('charges a newly added active player on a later run without duplicating others', function (): void {
    Player::factory()->count(2)->create();
    $this->service->generateMonthlyPayments('2026-06-14', '50.00');

    $late = Player::factory()->create();
    $transactions = $this->service->generateMonthlyPayments('2026-06-14', '50.00');

    expect(FinancialTransaction::count())->toBe(3)
        ->and($transactions)->toHaveCount(3)
        ->and(FinancialTransaction::where('player_id', $late->id)->count())->toBe(1);
});

it('charges separately for different months', function (): void {
    Player::factory()->create();

    $this->service->generateMonthlyPayments('2026-06-14', '50.00');
    $this->service->generateMonthlyPayments('2026-07-14', '50.00');

    expect(FinancialTransaction::count())->toBe(2);
});
