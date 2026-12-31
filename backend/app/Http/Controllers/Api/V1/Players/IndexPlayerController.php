<?php

namespace App\Http\Controllers\Api\V1\Players;

use App\Enums\PlayerStatusEnum;
use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Resources\PlayerResource;
use App\Models\Player;
use App\Services\PlayerService;
use Dedoc\Scramble\Attributes\QueryParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class IndexPlayerController extends Controller
{
    public function __construct(private readonly PlayerService $playerService) {}

    /**
     * @response array{data: list<PlayerResource>, meta: array{current_page: int, per_page: int, total: int, last_page: int}}
     */
    #[QueryParameter('search', description: 'Matches the name or nickname.', type: 'string')]
    #[QueryParameter('shirt_number', description: 'Only the players wearing this number.', type: 'integer')]
    public function __invoke(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Player::class);

        $status = PlayerStatusEnum::tryFrom($request->string('status'));

        $search = $request->string('search')->trim();

        $perPage = $request->integer('per_page', 15);
        $players = $this->playerService->paginate(
            $perPage,
            $status,
            $search,
            shirtNumber: $request->filled('shirt_number') ? $request->integer('shirt_number') : null,
        );

        $players->through(fn (Player $player): PlayerResource => new PlayerResource($player));

        return ApiResponse::paginated($players);
    }
}
