<?php

namespace App\Http\Controllers\Api\V1\Attendance;

use App\Enums\AttendanceArrivalEnum;
use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\Attendance\UpdateAttendanceArrivalRequest;
use App\Http\Resources\AttendanceResource;
use App\Models\Attendance;
use App\Models\GameMatch;
use App\Services\AttendanceService;
use Illuminate\Http\JsonResponse;

class UpdateAttendanceArrivalController extends Controller
{
    public function __construct(private readonly AttendanceService $attendanceService) {}

    public function __invoke(
        UpdateAttendanceArrivalRequest $request,
        GameMatch $gameMatch,
        Attendance $attendance,
    ): JsonResponse {
        $attendance = $this->attendanceService->updateArrival(
            $gameMatch,
            $attendance,
            AttendanceArrivalEnum::from($request->validated('arrival')),
        );

        return ApiResponse::success(new AttendanceResource($attendance->load('player')));
    }
}
