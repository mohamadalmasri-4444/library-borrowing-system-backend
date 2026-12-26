<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\UserRole;
use App\Exceptions\BusinessException;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

final class AuthService
{
    /**
     * Public registration always creates a BORROWER. The role never comes from the request.
     *
     * @param  array{name: string, phone: string, password: string, preferred_language?: string|null}  $data
     */
    public function register(array $data): User
    {
        $user = new User([
            'name' => $data['name'],
            'phone' => $data['phone'],
            'password' => $data['password'], // hashed by the model cast
            'preferred_language' => $data['preferred_language'] ?? app()->getLocale(),
        ]);

        $user->role = UserRole::Borrower;
        $user->save();

        return $user;
    }

    public function login(string $phone, string $password): User
    {
        $user = User::query()->where('phone', $phone)->first();

        // Same answer for "unknown phone" and "wrong password" so accounts cannot be probed.
        if ($user === null || ! Hash::check($password, $user->password)) {
            throw new BusinessException(__('messages.invalid_credentials'), 401);
        }

        return $user;
    }

    public function createToken(User $user, ?string $deviceName = null): string
    {
        return $user->createToken($deviceName ?: 'mobile')->plainTextToken;
    }

    /** Revokes only the token used for this request (the other devices stay logged in). */
    public function logout(User $user): void
    {
        $token = $user->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }
    }

    /** Changes the password and logs out every OTHER device. */
    public function changePassword(User $user, string $currentPassword, string $newPassword): void
    {
        if (! Hash::check($currentPassword, $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => [__('messages.current_password_incorrect')],
            ]);
        }

        $user->forceFill(['password' => $newPassword])->save(); // hashed by the model cast

        $current = $user->currentAccessToken();

        $user->tokens()
            ->when($current instanceof PersonalAccessToken, fn ($query) => $query->where('id', '!=', $current->id))
            ->delete();
    }
}
