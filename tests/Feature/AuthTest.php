<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    /** @param array<string, mixed> $overrides */
    private function registerPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Mohammad',
            'phone' => '0988123456',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ], $overrides);
    }

    // ------------------------------------------------------------------ register

    public function test_user_can_register_with_phone_number(): void
    {
        $this->postJson('/api/register', $this->registerPayload(['preferred_language' => 'en']))
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.phone', '0988123456')
            ->assertJsonPath('data.user.role', 'borrower')
            ->assertJsonPath('data.user.preferred_language', 'en')
            ->assertJsonPath('data.user.direction', 'ltr')
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonStructure(['data' => ['token', 'user' => ['id', 'name', 'phone', 'role']]])
            ->assertJsonMissingPath('data.user.password');

        $this->assertDatabaseHas('users', ['phone' => '0988123456', 'role' => 'borrower']);
    }

    public function test_registration_ignores_a_role_sent_by_the_client(): void
    {
        $this->postJson('/api/register', $this->registerPayload(['role' => 'owner']))
            ->assertCreated()
            ->assertJsonPath('data.user.role', 'borrower');

        $this->assertDatabaseMissing('users', ['role' => 'owner']);
    }

    public function test_registration_language_defaults_to_the_request_language(): void
    {
        $this->postJson('/api/register', $this->registerPayload(), ['Accept-Language' => 'en'])
            ->assertCreated()
            ->assertJsonPath('data.user.preferred_language', 'en');
    }

    public function test_phone_is_normalized_before_saving(): void
    {
        $this->postJson('/api/register', $this->registerPayload(['phone' => '٠٩٨٨ ١٢٣ ٤٥٦']))
            ->assertCreated()
            ->assertJsonPath('data.user.phone', '0988123456');
    }

    public function test_registration_requires_valid_data(): void
    {
        $this->postJson('/api/register', [])
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonValidationErrors(['name', 'phone', 'password']);

        $this->postJson('/api/register', $this->registerPayload(['phone' => 'abc', 'password' => '123']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['phone', 'password']);
    }

    public function test_password_confirmation_must_match(): void
    {
        $this->postJson('/api/register', $this->registerPayload(['password_confirmation' => 'different']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['password']);

        $this->postJson('/api/register', array_diff_key($this->registerPayload(), ['password_confirmation' => true]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['password']);
    }

    public function test_phone_must_be_unique(): void
    {
        User::factory()->create(['phone' => '0988123456']);

        $this->postJson('/api/register', $this->registerPayload())
            ->assertStatus(422)
            ->assertJsonValidationErrors(['phone']);
    }

    public function test_validation_errors_follow_the_requested_language(): void
    {
        $this->postJson('/api/register', [], ['Accept-Language' => 'en'])
            ->assertStatus(422)
            ->assertJsonPath('message', 'The given data is invalid');
    }

    // ------------------------------------------------------------------ login

    public function test_user_can_login_with_phone_and_password(): void
    {
        User::factory()->create(['phone' => '0988123456', 'password' => 'secret123']);

        $this->postJson('/api/login', ['phone' => '0988 123 456', 'password' => 'secret123', 'device_name' => 'Pixel 7'])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.phone', '0988123456')
            ->assertJsonStructure(['data' => ['token', 'token_type']]);

        $this->assertDatabaseHas('personal_access_tokens', ['name' => 'Pixel 7']);
    }

    public function test_login_fails_with_wrong_password_or_unknown_phone(): void
    {
        User::factory()->create(['phone' => '0988123456', 'password' => 'secret123']);

        $this->postJson('/api/login', ['phone' => '0988123456', 'password' => 'wrong-pass'], ['Accept-Language' => 'en'])
            ->assertUnauthorized()
            ->assertExactJson(['success' => false, 'message' => 'Invalid phone number or password']);

        $this->postJson('/api/login', ['phone' => '0911111111', 'password' => 'secret123'])
            ->assertUnauthorized()
            ->assertJsonPath('success', false);
    }

    public function test_login_is_rate_limited_after_five_attempts(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/login', ['phone' => '0988123456', 'password' => 'wrong-pass'])
                ->assertUnauthorized();
        }

        $this->postJson('/api/login', ['phone' => '0988123456', 'password' => 'wrong-pass'])
            ->assertStatus(429)
            ->assertJsonPath('success', false);
    }

    // ------------------------------------------------------------------ logout

    public function test_logout_revokes_only_the_current_token(): void
    {
        $user = User::factory()->create();
        $phone = $user->phone;

        $tokenA = $this->postJson('/api/login', ['phone' => $phone, 'password' => 'password123'])->json('data.token');
        $tokenB = $this->postJson('/api/login', ['phone' => $phone, 'password' => 'password123'])->json('data.token');

        $this->withToken($tokenA)->postJson('/api/logout')
            ->assertOk()
            ->assertJsonPath('success', true);

        // The guard caches the user inside one test process: reset it to simulate a new request.
        $this->app['auth']->forgetGuards();

        $this->withToken($tokenA)->getJson('/api/profile')->assertUnauthorized();

        $this->app['auth']->forgetGuards();

        $this->withToken($tokenB)->getJson('/api/profile')->assertOk();
    }
}
