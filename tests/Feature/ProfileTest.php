<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    private function tokenFor(User $user): string
    {
        return $user->createToken('test')->plainTextToken;
    }

    public function test_profile_requires_authentication(): void
    {
        $this->getJson('/api/profile')->assertUnauthorized();
        $this->putJson('/api/profile', ['name' => 'X'])->assertUnauthorized();
    }

    public function test_user_can_view_the_profile(): void
    {
        $user = User::factory()->create(['name' => 'Sara']);

        $this->withToken($this->tokenFor($user))->getJson('/api/profile')
            ->assertOk()
            ->assertJsonPath('data.name', 'Sara')
            ->assertJsonPath('data.role', 'borrower')
            ->assertJsonPath('data.direction', 'rtl')
            ->assertJsonMissingPath('data.password');
    }

    public function test_user_can_update_name_and_language(): void
    {
        $user = User::factory()->create();

        $this->withToken($this->tokenFor($user))
            ->putJson('/api/profile', ['name' => 'New Name', 'preferred_language' => 'en'])
            ->assertOk()
            ->assertJsonPath('data.name', 'New Name')
            ->assertJsonPath('data.preferred_language', 'en')
            ->assertJsonPath('data.direction', 'ltr');

        $this->assertDatabaseHas('users', ['id' => $user->id, 'name' => 'New Name', 'preferred_language' => 'en']);
    }

    public function test_user_cannot_change_role_through_the_profile(): void
    {
        $user = User::factory()->create();

        $this->withToken($this->tokenFor($user))
            ->putJson('/api/profile', ['role' => 'owner'])
            ->assertOk()
            ->assertJsonPath('data.role', 'borrower');
    }

    public function test_phone_cannot_be_taken_from_another_user_but_can_be_kept(): void
    {
        $other = User::factory()->create(['phone' => '0911111111']);
        $user = User::factory()->create(['phone' => '0922222222']);
        $token = $this->tokenFor($user);

        $this->withToken($token)->putJson('/api/profile', ['phone' => $other->phone])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['phone']);

        $this->withToken($token)->putJson('/api/profile', ['phone' => '0922222222'])
            ->assertOk();
    }

    public function test_user_can_change_password_and_other_devices_are_logged_out(): void
    {
        $user = User::factory()->create(['password' => 'old-password1']);
        $current = $this->tokenFor($user);
        $this->tokenFor($user); // another device

        $this->withToken($current)->putJson('/api/profile/password', [
            'current_password' => 'old-password1',
            'password' => 'new-password1',
            'password_confirmation' => 'new-password1',
        ])->assertOk()->assertJsonPath('success', true);

        $this->assertDatabaseCount('personal_access_tokens', 1);

        $this->postJson('/api/login', ['phone' => $user->phone, 'password' => 'new-password1'])->assertOk();
        $this->postJson('/api/login', ['phone' => $user->phone, 'password' => 'old-password1'])->assertUnauthorized();
    }

    public function test_password_change_requires_the_correct_current_password(): void
    {
        $user = User::factory()->create(['password' => 'old-password1']);

        $this->withToken($this->tokenFor($user))->putJson('/api/profile/password', [
            'current_password' => 'not-my-password',
            'password' => 'new-password1',
            'password_confirmation' => 'new-password1',
        ])->assertStatus(422)->assertJsonValidationErrors(['current_password']);
    }

    public function test_new_password_must_differ_from_the_current_one(): void
    {
        $user = User::factory()->create(['password' => 'old-password1']);

        $this->withToken($this->tokenFor($user))->putJson('/api/profile/password', [
            'current_password' => 'old-password1',
            'password' => 'old-password1',
            'password_confirmation' => 'old-password1',
        ])->assertStatus(422)->assertJsonValidationErrors(['password']);
    }
}
