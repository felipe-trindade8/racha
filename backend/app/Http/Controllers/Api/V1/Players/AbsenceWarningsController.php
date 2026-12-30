<?php

namespace App\Http\Controllers\Api\V1\Players;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Resources\PlayerResource;
use App\Models\Player;
use App\Services\AttendanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class AbsenceWarningsController extends Controller
{
    public function __construct(private readonly AttendanceService $attendanceService) {}

    /**
     * @response array{data: list<PlayerResource>}
     */
    public function __invoke(): JsonResponse
    {
        Gate::authorize('viewAny', Player::class);

        return ApiResponse::success(
            PlayerResource::collection($this->attendanceService->absenceWarnings()),
        );
    }
}
