<?php

namespace App\Services;

use App\Enums\FinancialTransactionStatusEnum;
use App\Enums\FinancialTransactionTypeEnum;
use App\Enums\PlayerStatusEnum;
use App\Models\FinancialTransaction;
use App\Models\Player;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Encapsulates the financial transaction business rules: creating
 * income/expense movements and transitioning their paid/open status.
 *
 * Input validation (amount, type) lives in the Form Requests; this service
 * trusts the data it receives and owns the persistence rules only. Amounts are
 * stored as a positive magnitude with the `type` carrying the income/expense
 * direction, and new transactions always start as `open`.
 */
class FinancialTransactionService
{
    /**
     * The columns selected when listing transactions.
     *
     * @var list<string>
     */
    private const DEFAULT_COLUMNS = ['id', 'player_id', 'description', 'amount', 'type', 'category', 'date', 'status', 'created_at', 'updated_at'];

    /** Followed by the charged month (`Y-m`) in a monthly payment's description. */
    private const MONTHLY_PAYMENT_PREFIX = 'Mensalidade ';

    /**
     * Return a paginated list of transactions, newest first.
     *
     * Each filter is optional and only narrows the result when provided: `type`
     * and `status` match exactly, `playerId` matches the owning player, and
     * `month` (a `Y-m` string) restricts the list to that calendar month.
     * `category` matches an expense category, or the expenses without one when it
     * is `none`.
     *
     * @param  list<string>  $columns
     * @return LengthAwarePaginator<int, FinancialTransaction>
     */
    public function paginate(
        int $perPage = 15,
        ?FinancialTransactionTypeEnum $type = null,
        ?FinancialTransactionStatusEnum $status = null,
        ?string $month = null,
        ?int $playerId = null,
        array $columns = self::DEFAULT_COLUMNS,
        ?string $category = null,
    ): LengthAwarePaginator {
        return FinancialTransaction::query()
            ->when($type !== null, fn ($query) => $query->where('type', $type))
            ->when($status !== null, fn ($query) => $query->where('status', $status))
            ->when($playerId !== null, fn ($query) => $query->where('player_id', $playerId))
            ->when($category === 'none', fn ($query) => $query
                ->where('type', FinancialTransactionTypeEnum::Expense)
                ->whereNull('category'))
            ->when($category !== null && $category !== 'none', fn ($query) => $query->where('category', $category))
            ->when($month !== null && $month !== '', function ($query) use ($month): void {
                $start = CarbonImmutable::createFromFormat('!Y-m', $month)->startOfMonth();

                $query->whereBetween('date', [$start, $start->endOfMonth()]);
            })
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->paginate($perPage, $columns);
    }

    /**
     * Build a cash-flow summary: overall totals plus a per-month breakdown.
     *
     * Only the chosen status is considered. Cash flow defaults to `paid`
     * transactions (realized money), so by default `balance = paid income −
     * paid expense`; passing `open` reports pending movements and `null`
     * (the `all` filter) reports both. The `from`/`to` bounds are `Y-m`
     * strings and, when given, restrict the summary to that inclusive month
     * range. Amounts are summed with bcmath to avoid float drift, and months
     * are grouped in PHP so the calculation stays database-driver agnostic.
     *
     * `expensesByCategory` adds up to the total expense: largest first, with the
     * expenses without a category (null) at the end.
     *
     * @return array{
     *     range: array{from: string|null, to: string|null},
     *     status: string,
     *     totals: array{income: string, expense: string, balance: string},
     *     monthly: list<array{month: string, income: string, expense: string, balance: string}>,
     *     expensesByCategory: list<array{category: string|null, total: string}>
     * }
     */
    public function cashFlow(?string $from = null, ?string $to = null, ?FinancialTransactionStatusEnum $status = FinancialTransactionStatusEnum::Paid): array
    {
        $transactions = FinancialTransaction::query()
            ->select(['type', 'category', 'amount', 'date'])
            ->when($status !== null, fn ($query) => $query->where('status', $status))
            ->when($from !== null, fn ($query) => $query->whereDate('date', '>=', CarbonImmutable::createFromFormat('!Y-m', $from)->startOfMonth()))
            ->when($to !== null, fn ($query) => $query->whereDate('date', '<=', CarbonImmutable::createFromFormat('!Y-m', $to)->endOfMonth()))
            ->orderBy('date')
            ->get();

        $income = '0.00';
        $expense = '0.00';

        /** @var array<string, array{income: string, expense: string}> $months */
        $months = [];

        /** @var array<string, string> $categories */
        $categories = [];

        foreach ($transactions as $transaction) {
            $month = $transaction->date->format('Y-m');
            $months[$month] ??= ['income' => '0.00', 'expense' => '0.00'];

            $bucket = $transaction->type === FinancialTransactionTypeEnum::Income ? 'income' : 'expense';

            $months[$month][$bucket] = bcadd($months[$month][$bucket], (string) $transaction->amount, 2);

            if ($bucket === 'income') {
                $income = bcadd($income, (string) $transaction->amount, 2);
            } else {
                $expense = bcadd($expense, (string) $transaction->amount, 2);
                $category = $transaction->category->value ?? '';
                $categories[$category] = bcadd($categories[$category] ?? '0.00', (string) $transaction->amount, 2);
            }
        }

        ksort($months);

        $monthly = [];

        foreach ($months as $month => $sums) {
            $monthly[] = [
                'month' => $month,
                'income' => $sums['income'],
                'expense' => $sums['expense'],
                'balance' => bcsub($sums['income'], $sums['expense'], 2),
            ];
        }

        return [
            'range' => ['from' => $from, 'to' => $to],
            'status' => $status?->value ?? 'all',
            'totals' => [
                'income' => $income,
                'expense' => $expense,
                'balance' => bcsub($income, $expense, 2),
            ],
            'monthly' => $monthly,
            'expensesByCategory' => collect($categories)
                ->map(fn (string $total, string $category): array => ['category' => $category ?: null, 'total' => $total])
                ->sort(fn (array $a, array $b): int => ($a['category'] === null) <=> ($b['category'] === null)
                    ?: bccomp($b['total'], $a['total'], 2))
                ->values()
                ->all(),
        ];
    }

    /**
     * Create a financial transaction.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): FinancialTransaction
    {
        return DB::transaction(fn (): FinancialTransaction => FinancialTransaction::create([
            'player_id' => Arr::get($data, 'player_id'),
            'description' => $data['description'],
            'amount' => $data['amount'],
            'type' => $data['type'],
            'category' => Arr::get($data, 'category'),
            'date' => $data['date'],
            'status' => FinancialTransactionStatusEnum::Open,
        ]));
    }

    /**
     * Update a transaction's attributes. An expense that becomes an income loses
     * its category.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(FinancialTransaction $transaction, array $data): FinancialTransaction
    {
        return DB::transaction(function () use ($transaction, $data): FinancialTransaction {
            $transaction->fill($data);

            if ($transaction->type === FinancialTransactionTypeEnum::Income) {
                $transaction->category = null;
            }

            $transaction->save();

            return $transaction;
        });
    }

    /**
     * Generate the monthly payment charge for every active or injured member;
     * injured players pay half.
     *
     * Each charge is an open income transaction dated to the provided date. The
     * run is idempotent per player and month: the stable, month-derived
     * description makes re-running for any day of the same month never duplicate
     * a player's charge. Returns the full set of that month's monthly-payment
     * transactions (newly created and existing).
     *
     * @return Collection<int, FinancialTransaction>
     */
    public function generateMonthlyPayments(string $date, string $amount): Collection
    {
        $date = CarbonImmutable::createFromFormat('Y-m-d', $date);
        $description = self::MONTHLY_PAYMENT_PREFIX.$date->format('Y-m');

        return DB::transaction(function () use ($date, $description, $amount): Collection {
            $players = Player::query()
                ->whereIn('status', [PlayerStatusEnum::Active, PlayerStatusEnum::Injured])
                ->where('is_guest', false)
                ->get(['id', 'status']);

            $chargedPlayerIds = FinancialTransaction::query()
                ->where('description', $description)
                ->whereNotNull('player_id')
                ->pluck('player_id');

            foreach ($players->whereNotIn('id', $chargedPlayerIds) as $player) {
                FinancialTransaction::create([
                    'player_id' => $player->id,
                    'description' => $description,
                    'amount' => $player->status === PlayerStatusEnum::Injured ? bcdiv($amount, '2', 2) : $amount,
                    'type' => FinancialTransactionTypeEnum::Income,
                    'date' => $date,
                    'status' => FinancialTransactionStatusEnum::Open,
                ]);
            }

            return FinancialTransaction::query()
                ->select(['id', 'player_id', 'description', 'amount', 'type', 'category', 'date', 'status', 'created_at', 'updated_at'])
                ->where('description', $description)
                ->whereIn('player_id', $players->modelKeys())
                ->orderBy('player_id')
                ->get();
        });
    }

    /**
     * Which of the given players have an overdue monthly payment today.
     *
     * A monthly payment is due by the second Saturday of its month, inclusive.
     * The month in the description sorts chronologically, so everything up to
     * the latest month already due is overdue while open.
     *
     * @param  list<int>  $playerIds
     * @return list<int>
     */
    public function overduePlayerIds(array $playerIds): array
    {
        return $this->openMonthlyPaymentsQuery()
            ->whereIn('player_id', $playerIds)
            ->where('description', '<=', self::MONTHLY_PAYMENT_PREFIX.$this->latestDueMonth())
            ->distinct()
            ->pluck('player_id')
            ->all();
    }

    /**
     * Report the open monthly payments by player, largest debt first.
     *
     * Players who left the group are included while they owe something.
     *
     * @return array{
     *     total: string,
     *     overdueTotal: string,
     *     players: list<array{playerId: int, name: string, nickname: string|null, months: list<string>, total: string, isOverdue: bool}>
     * }
     */
    public function openMonthlyPayments(): array
    {
        $latestDue = $this->latestDueMonth();
        $total = '0.00';
        $overdueTotal = '0.00';
        $players = [];

        $payments = $this->openMonthlyPaymentsQuery()
            ->whereNotNull('player_id')
            ->with('player:id,name,nickname')
            ->orderBy('description')
            ->get(['id', 'player_id', 'description', 'amount']);

        foreach ($payments as $payment) {
            $month = substr($payment->description, strlen(self::MONTHLY_PAYMENT_PREFIX));
            $players[$payment->player_id] ??= [
                'playerId' => $payment->player_id,
                'name' => $payment->player->name,
                'nickname' => $payment->player->nickname,
                'months' => [],
                'total' => '0.00',
                'isOverdue' => false,
            ];

            $row = &$players[$payment->player_id];
            $row['months'][] = $month;
            $row['total'] = bcadd($row['total'], (string) $payment->amount, 2);
            $total = bcadd($total, (string) $payment->amount, 2);

            if ($month <= $latestDue) {
                $row['isOverdue'] = true;
                $overdueTotal = bcadd($overdueTotal, (string) $payment->amount, 2);
            }
            unset($row);
        }

        usort($players, fn (array $a, array $b): int => bccomp($b['total'], $a['total'], 2) ?: $a['name'] <=> $b['name']);

        return ['total' => $total, 'overdueTotal' => $overdueTotal, 'players' => $players];
    }

    /**
     * @return Builder<FinancialTransaction>
     */
    private function openMonthlyPaymentsQuery(): Builder
    {
        return FinancialTransaction::query()
            ->where('type', FinancialTransactionTypeEnum::Income)
            ->where('status', FinancialTransactionStatusEnum::Open)
            ->where('description', 'like', self::MONTHLY_PAYMENT_PREFIX.'%');
    }

    /**
     * The latest month (`Y-m`) whose monthly payment is past its due date.
     */
    private function latestDueMonth(): string
    {
        $today = CarbonImmutable::today();
        $dueDate = $today->firstOfMonth(CarbonImmutable::SATURDAY)->addWeek();

        return ($today->greaterThan($dueDate) ? $today : $today->subMonthNoOverflow())->format('Y-m');
    }

    /**
     * Transition a transaction to a new status (open or paid).
     */
    public function updateStatus(FinancialTransaction $transaction, FinancialTransactionStatusEnum $status): FinancialTransaction
    {
        return DB::transaction(function () use ($transaction, $status): FinancialTransaction {
            $transaction->update(['status' => $status]);

            return $transaction;
        });
    }
}
