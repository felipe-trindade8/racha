<?php

namespace App\Http\Controllers\Api\V1\Reports;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\Reports\PlayerStatsReportRequest;
use App\Services\ReportService;
use Illuminate\Http\JsonResponse;

class MatchesReportController extends Controller
{
    public function __construct(private readonly ReportService $reportService) {}

    /**
     * @response array{data: list<array{playerId: int, name: string, nickname: string|null, matches: int, wins: int, draws: int, losses: int, pointsRate: int}>}
     */
    public function __invoke(PlayerStatsReportRequest $request): JsonResponse
    {
        return ApiResponse::success(
            $this->reportService->matches($request->validated('from'), $request->validated('to')),
        );
    }
}
