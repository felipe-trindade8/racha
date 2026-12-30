<?php

namespace App\Http\Controllers\Api\V1\Players;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Resources\PlayerLoginResource;
use App\Models\Player;
use App\Services\PlayerLoginService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class ShowPlayerLoginController extends Controller
{
    public function __construct(private readonly PlayerLoginService $playerLoginService) {}

    /**
     * @response array{data: PlayerLoginResource|null}
     */
    public function __invoke(Player $player): JsonResponse
    {
        Gate::authorize('manageLogin', $player);

        $login = $this->playerLoginService->find($player);

        // A player without a login is a normal state, not a missing resource.
        return ApiResponse::success($login === null ? null : new PlayerLoginResource($login));
    }
}
