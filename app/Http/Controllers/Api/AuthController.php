<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\AuthService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class AuthController extends Controller
{
    public function __construct(private readonly AuthService $auth) {}

    /** POST /api/register */
    public function register(RegisterRequest $request): JsonResponse
    {
        $user = $this->auth->register($request->validated());

        return ApiResponse::created($this->authPayload($user), __('messages.registered'));
    }

    /** POST /api/login */
    public function login(LoginRequest $request): JsonResponse
    {
        $user = $this->auth->login($request->validated('phone'), $request->validated('password'));

        return ApiResponse::success(
            $this->authPayload($user, $request->validated('device_name')),
            __('messages.logged_in'),
        );
    }

    /** POST /api/logout */
    public function logout(Request $request): JsonResponse
    {
        $this->auth->logout($request->user());

        return ApiResponse::message(__('messages.logged_out'));
    }

    /** @return array{user: UserResource, token: string, token_type: string} */
    private function authPayload(User $user, ?string $deviceName = null): array
    {
        return [
            'user' => new UserResource($user),
            'token' => $this->auth->createToken($user, $deviceName),
            'token_type' => 'Bearer',
        ];
    }
}
