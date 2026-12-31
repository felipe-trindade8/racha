<?php

namespace App\Http\Controllers\Api\V1\Reports;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\Reports\PlayerStatsReportRequest;
use App\Services\ReportService;
use Illuminate\Http\JsonResponse;

class PlayersReportController extends Controller
{
    public function __construct(private readonly ReportService $reportService) {}

    /**
     * @response array{data: list<array{playerId: int, name: string, nickname: string|null, attended: int, missed: int, halves: int, averageRating: float|null}>}
     */
    public function __invoke(PlayerStatsReportRequest $request): JsonResponse
    {
        return ApiResponse::success(
            $this->reportService->players($request->validated('from'), $request->validated('to')),
        );
    }
}
