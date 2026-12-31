<?php

namespace App\Http\Controllers\Api\V1\Rotation;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Services\RotationService;
use Illuminate\Http\JsonResponse;

/**
 * Open to every role, like the sheet the group kept on paper.
 */
class ShowRotationController extends Controller
{
    public function __construct(private readonly RotationService $rotationService) {}

    /**
     * @response array{data: list<array{playerId: int, name: string, nickname: string|null, firstHalf: array{starting: int|null, base: int, total: int, dates: list<string>}, secondHalf: array{starting: int|null, base: int, total: int, dates: list<string>}}>}
     */
    public function __invoke(): JsonResponse
    {
        return ApiResponse::success($this->rotationService->sheet());
    }
}
