<?php

namespace App\Http\Controllers\Api\V1\Matches;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\Matches\SaveMatchNotesRequest;
use App\Http\Resources\GameMatchResource;
use App\Models\GameMatch;
use App\Services\GameMatchService;
use Illuminate\Http\JsonResponse;

class SaveMatchNotesController extends Controller
{
    public function __construct(private readonly GameMatchService $gameMatchService) {}

    public function __invoke(SaveMatchNotesRequest $request, GameMatch $gameMatch): JsonResponse
    {
        $match = $this->gameMatchService->saveNotes($gameMatch, $request->validated('notes'));

        return ApiResponse::success(
            new GameMatchResource($match->load(GameMatch::DETAIL_RELATIONS)),
        );
    }
}
