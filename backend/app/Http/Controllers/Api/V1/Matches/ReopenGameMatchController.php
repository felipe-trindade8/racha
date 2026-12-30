<?php

namespace App\Http\Controllers\Api\V1\Matches;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Resources\GameMatchResource;
use App\Models\GameMatch;
use App\Services\GameMatchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class ReopenGameMatchController extends Controller
{
    public function __construct(private readonly GameMatchService $gameMatchService) {}

    public function __invoke(GameMatch $gameMatch): JsonResponse
    {
        Gate::authorize('update', $gameMatch);

        $match = $this->gameMatchService->reopen($gameMatch);

        return ApiResponse::success(
            new GameMatchResource($match->load(['teams.teamPlayers.player', 'teams.substitutions'])),
        );
    }
}
