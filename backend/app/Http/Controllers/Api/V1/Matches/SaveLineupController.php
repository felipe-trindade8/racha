<?php

namespace App\Http\Controllers\Api\V1\Matches;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\Matches\SaveLineupRequest;
use App\Http\Resources\GameMatchResource;
use App\Models\GameMatch;
use App\Services\LineupService;
use Illuminate\Http\JsonResponse;

class SaveLineupController extends Controller
{
    public function __construct(private readonly LineupService $lineupService) {}

    public function __invoke(SaveLineupRequest $request, GameMatch $gameMatch): JsonResponse
    {
        $match = $this->lineupService->save($gameMatch, $request->validated('teams'));

        return ApiResponse::success(
            new GameMatchResource($match->load(GameMatch::DETAIL_RELATIONS)),
        );
    }
}
