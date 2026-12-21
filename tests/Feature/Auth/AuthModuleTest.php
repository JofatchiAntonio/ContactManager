<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthModuleTest extends TestCase
{
    use RefreshDatabase;

    private function registerUser(array $overrides = []): array
    {
        $payload = array_merge([
            'name' => 'John Doe',
            'email' => 'john@example.com',
            'password' => 'Password123',
            'password_confirmation' => 'Password123',
        ], $overrides);

        $response = $this->postJson('/api/register', $payload);

        return [$response, $response->json()];
    }

    private function authHeaders(string $token): array
    {
        return ['Authorization' => "Bearer {$token}"];
    }

    public function test_user_can_register(): void
    {
        [$response, $body] = $this->registerUser();

        $response->assertCreated()
            ->assertJsonStructure([
                'message',
                'data' => [
                    'user' => ['id', 'name', 'email', 'created_at', 'updated_at'],
                    'access_token',
                    'token_type',
                    'expires_in',
                ],
            ])
            ->assertJsonPath('data.user.email', 'john@example.com')
            ->assertJsonPath('data.token_type', 'bearer');

        $this->assertNotEmpty($body['data']['access_token']);
        $this->assertDatabaseHas('users', ['email' => 'john@example.com']);
        $this->assertArrayNotHasKey('password', $body['data']['user']);
    }

    public function test_register_validates_input(): void
    {
        User::factory()->create(['email' => 'existing@example.com']);

        $this->postJson('/api/register', [
            'name' => '',
            'email' => 'existing@example.com',
            'password' => 'short',
            'password_confirmation' => 'different',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'email', 'password']);
    }

    public function test_user_can_login(): void
    {
        $user = User::factory()->create([
            'email' => 'john@example.com',
            'password' => Hash::make('Password123'),
        ]);

        $response = $this->postJson('/api/login', [
            'email' => 'john@example.com',
            'password' => 'Password123',
        ]);

        $response->assertOk()
            ->assertJsonStructure([
                'message',
                'data' => ['user' => ['id', 'name', 'email'], 'access_token', 'token_type', 'expires_in'],
            ])
            ->assertJsonPath('data.user.id', $user->id);

        $this->assertNotEmpty($response->json('data.access_token'));
    }

    public function test_login_fails_with_invalid_credentials(): void
    {
        User::factory()->create([
            'email' => 'john@example.com',
            'password' => Hash::make('Password123'),
        ]);

        $this->postJson('/api/login', [
            'email' => 'john@example.com',
            'password' => 'wrong-password',
        ])->assertUnauthorized();

        $this->postJson('/api/login', [
            'email' => 'unknown@example.com',
            'password' => 'Password123',
        ])->assertUnauthorized();
    }

    public function test_me_requires_authentication(): void
    {
        $this->getJson('/api/me')->assertUnauthorized();
        $this->getJson('/api/me', $this->authHeaders('invalid.token.here'))->assertUnauthorized();
    }

    public function test_user_can_view_their_profile(): void
    {
        [, $body] = $this->registerUser();
        $token = $body['data']['access_token'];

        $this->getJson('/api/me', $this->authHeaders($token))
            ->assertOk()
            ->assertJsonPath('data.email', 'john@example.com')
            ->assertJsonPath('data.name', 'John Doe');
    }

    public function test_user_can_update_their_profile(): void
    {
        [, $body] = $this->registerUser();
        $token = $body['data']['access_token'];

        $this->putJson('/api/me', [
            'name' => 'Jane Doe',
            'email' => 'jane@example.com',
        ], $this->authHeaders($token))
            ->assertOk()
            ->assertJsonPath('data.name', 'Jane Doe')
            ->assertJsonPath('data.email', 'jane@example.com');

        $this->assertDatabaseHas('users', [
            'email' => 'jane@example.com',
            'name' => 'Jane Doe',
        ]);

        // PATCH is supported as well.
        $this->patchJson('/api/me', ['name' => 'Johnny'], $this->authHeaders($token))
            ->assertOk()
            ->assertJsonPath('data.name', 'Johnny');
    }

    public function test_update_profile_rejects_duplicate_email(): void
    {
        User::factory()->create(['email' => 'taken@example.com']);

        [, $body] = $this->registerUser();
        $token = $body['data']['access_token'];

        $this->putJson('/api/me', ['email' => 'taken@example.com'], $this->authHeaders($token))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);

        // Keeping your own email is allowed.
        $this->putJson('/api/me', ['email' => 'john@example.com'], $this->authHeaders($token))
            ->assertOk();
    }

    public function test_user_can_change_password(): void
    {
        [, $body] = $this->registerUser();
        $token = $body['data']['access_token'];

        $this->postJson('/api/change-password', [
            'current_password' => 'Password123',
            'password' => 'NewPassword456',
            'password_confirmation' => 'NewPassword456',
        ], $this->authHeaders($token))->assertOk();

        $this->assertTrue(Hash::check('NewPassword456', User::first()->password));

        // Old password no longer works; new one does.
        $this->postJson('/api/login', [
            'email' => 'john@example.com',
            'password' => 'Password123',
        ])->assertUnauthorized();

        $this->postJson('/api/login', [
            'email' => 'john@example.com',
            'password' => 'NewPassword456',
        ])->assertOk();
    }

    public function test_change_password_rejects_wrong_current_password(): void
    {
        [, $body] = $this->registerUser();
        $token = $body['data']['access_token'];

        $this->postJson('/api/change-password', [
            'current_password' => 'WrongPassword',
            'password' => 'NewPassword456',
            'password_confirmation' => 'NewPassword456',
        ], $this->authHeaders($token))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['current_password']);
    }

    public function test_user_can_logout_and_token_is_revoked(): void
    {
        [, $body] = $this->registerUser();
        $token = $body['data']['access_token'];

        $this->postJson('/api/logout', [], $this->authHeaders($token))->assertOk();

        // The same token can no longer be used.
        $this->getJson('/api/me', $this->authHeaders($token))->assertUnauthorized();
    }
}
