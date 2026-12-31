<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\UpdatePasswordRequest;
use App\Services\AuthService;
use Illuminate\Http\JsonResponse;

class UpdatePasswordController extends Controller
{
    public function __construct(private readonly AuthService $authService) {}

    public function __invoke(UpdatePasswordRequest $request): JsonResponse
    {
        $this->authService->changePassword($request->user(), $request->validated('password'));

        return ApiResponse::success(['message' => __('Password changed.')]);
    }
}
