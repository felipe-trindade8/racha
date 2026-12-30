<?php

namespace App\Http\Controllers\Api\V1\Matches;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\Matches\SaveSubstitutionsRequest;
use App\Http\Resources\GameMatchResource;
use App\Models\GameMatch;
use App\Services\SubstitutionService;
use Illuminate\Http\JsonResponse;

class SaveSubstitutionsController extends Controller
{
    public function __construct(private readonly SubstitutionService $substitutionService) {}

    public function __invoke(SaveSubstitutionsRequest $request, GameMatch $gameMatch): JsonResponse
    {
        $match = $this->substitutionService->save($gameMatch, $request->validated('substitutions'));

        return ApiResponse::success(
            new GameMatchResource($match->load(['teams.teamPlayers.player', 'teams.substitutions'])),
        );
    }
}
