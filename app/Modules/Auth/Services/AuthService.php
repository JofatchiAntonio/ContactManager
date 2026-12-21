<?php

namespace App\Modules\Auth\Services;

use App\Models\User;
use App\Modules\Auth\Exceptions\InvalidCredentialsException;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Tymon\JWTAuth\JWTGuard;

class AuthService
{
    /**
     * Register a new user and issue an access token for it.
     *
     * @param  array{name: string, email: string, password: string}  $data
     * @return array{user: User, token: array<string, mixed>}
     */
    public function register(array $data): array
    {
        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'],
        ]);

        $token = $this->guard()->login($user);

        return [
            'user' => $user,
            'token' => $this->tokenPayload($token),
        ];
    }

    /**
     * Authenticate a user with the given credentials.
     *
     * @param  array{email: string, password: string}  $credentials
     * @return array<string, mixed>
     *
     * @throws InvalidCredentialsException
     */
    public function login(array $credentials): array
    {
        $token = $this->guard()->attempt($credentials);

        if (! $token) {
            throw new InvalidCredentialsException;
        }

        return $this->tokenPayload($token);
    }

    /**
     * Update the authenticated user's profile.
     *
     * @param  array{name?: string, email?: string}  $data
     */
    public function updateProfile(User $user, array $data): User
    {
        $user->fill($data)->save();

        return $user->refresh();
    }

    /**
     * Change the authenticated user's password.
     *
     * @throws ValidationException
     */
    public function changePassword(User $user, string $currentPassword, string $newPassword): void
    {
        if (! Hash::check($currentPassword, $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => ['A palavra-passe atual está incorreta.'],
            ]);
        }

        $user->forceFill(['password' => $newPassword])->save();
    }

    /**
     * Invalidate the token used to perform the current request.
     */
    public function logout(): void
    {
        $this->guard()->logout();
    }

    /**
     * Build the standard token response payload.
     *
     * @return array<string, mixed>
     */
    private function tokenPayload(string $token): array
    {
        return [
            'access_token' => $token,
            'token_type' => 'bearer',
            'expires_in' => $this->guard()->factory()->getTTL() * 60,
        ];
    }

    /**
     * Get the JWT guard used by the authentication module.
     */
    private function guard(): JWTGuard
    {
        return auth('api');
    }
}
