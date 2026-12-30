<?php

namespace App\Http\Controllers\Api\V1\Reports;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Models\FinancialTransaction;
use App\Services\FinancialTransactionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class MonthlyPaymentsReportController extends Controller
{
    public function __construct(private readonly FinancialTransactionService $financialTransactionService) {}

    /**
     * @response array{data: array{total: string, overdueTotal: string, players: list<array{playerId: int, name: string, nickname: string|null, months: list<string>, total: string, isOverdue: bool}>}}
     */
    public function __invoke(): JsonResponse
    {
        Gate::authorize('viewAny', FinancialTransaction::class);

        return ApiResponse::success($this->financialTransactionService->openMonthlyPayments());
    }
}
