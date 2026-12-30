<?php

namespace App\Http\Controllers\Api\V1\Players;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\Player\SavePlayerLoginRequest;
use App\Http\Resources\PlayerLoginResource;
use App\Models\Player;
use App\Services\PlayerLoginService;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;

class SavePlayerLoginController extends Controller
{
    public function __construct(private readonly PlayerLoginService $playerLoginService) {}

    #[Response(200, 'Existing login updated.', type: 'array{data: PlayerLoginResource}')]
    #[Response(201, 'Login created.', type: 'array{data: PlayerLoginResource}')]
    public function __invoke(SavePlayerLoginRequest $request, Player $player): JsonResponse
    {
        $login = $this->playerLoginService->save(
            $player,
            $request->validated('email'),
            $request->validated('password'),
        );

        return ApiResponse::success(
            new PlayerLoginResource($login),
            status: $login->wasRecentlyCreated ? 201 : 200,
        );
    }
}
