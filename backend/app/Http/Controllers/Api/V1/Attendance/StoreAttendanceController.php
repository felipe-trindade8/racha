<?php

namespace App\Http\Controllers\Api\V1\Attendance;

use App\Enums\AttendanceArrivalEnum;
use App\Enums\AttendanceStatusEnum;
use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\Attendance\StoreAttendanceRequest;
use App\Http\Resources\AttendanceResource;
use App\Models\Attendance;
use App\Models\GameMatch;
use App\Models\Player;
use App\Services\AttendanceService;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class StoreAttendanceController extends Controller
{
    public function __construct(private readonly AttendanceService $attendanceService) {}

    #[Response(200, 'Existing attendance updated.', type: 'array{data: AttendanceResource}')]
    #[Response(201, 'Attendance confirmed.', type: 'array{data: AttendanceResource}')]
    public function __invoke(StoreAttendanceRequest $request, GameMatch $gameMatch): JsonResponse
    {
        $data = $request->validated();
        $player = Player::findOrFail($data['player_id']);

        // A player confirms only their own attendance; administrators any.
        Gate::authorize('confirm', [Attendance::class, $player]);

        $attendance = $this->attendanceService->confirm(
            $player,
            $gameMatch,
            AttendanceStatusEnum::from($data['status']),
            isset($data['arrival']) ? AttendanceArrivalEnum::from($data['arrival']) : null,
        );

        return ApiResponse::success(
            new AttendanceResource($attendance->load('player')),
            status: $attendance->wasRecentlyCreated ? 201 : 200,
        );
    }
}
