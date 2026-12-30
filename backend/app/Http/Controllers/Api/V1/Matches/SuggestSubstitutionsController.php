<?php

namespace App\Http\Controllers\Api\V1\Matches;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Resources\SubstitutionResource;
use App\Models\GameMatch;
use App\Services\SubstitutionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class SuggestSubstitutionsController extends Controller
{
    public function __construct(private readonly SubstitutionService $substitutionService) {}

    /**
     * @response array{data: list<SubstitutionResource>}
     */
    public function __invoke(GameMatch $gameMatch): JsonResponse
    {
        Gate::authorize('update', $gameMatch);

        return ApiResponse::success(
            SubstitutionResource::collection($this->substitutionService->suggest($gameMatch)),
        );
    }
}
