<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_register_and_receive_sanctum_token(): void
    {
        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Ahmed Attia',
            'email' => 'ahmed@example.com',
            'password' => 'SecurePass123',
            'password_confirmation' => 'SecurePass123',
        ]);

        $response->assertCreated()
            ->assertJsonStructure([
                'message',
                'token',
                'user' => ['id', 'name', 'email', 'role', 'created_at'],
            ])
            ->assertJsonPath('user.role', User::ROLE_AGENT)
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY');

        $this->assertDatabaseHas('users', [
            'email' => 'ahmed@example.com',
            'role' => User::ROLE_AGENT,
        ]);
    }

    public function test_user_can_login_access_profile_and_logout(): void
    {
        User::query()->create([
            'name' => 'Support Agent',
            'email' => 'agent@example.com',
            'password' => 'SecurePass123',
            'role' => User::ROLE_AGENT,
        ]);

        $login = $this->postJson('/api/v1/auth/login', [
            'email' => 'agent@example.com',
            'password' => 'SecurePass123',
        ]);

        $login->assertOk()->assertJsonStructure(['token', 'user']);
        $token = $login->json('token');

        $this->withToken($token)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('user.email', 'agent@example.com');

        $this->withToken($token)
            ->postJson('/api/v1/auth/logout')
            ->assertOk();

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_login_rejects_invalid_credentials(): void
    {
        User::query()->create([
            'name' => 'Support Agent',
            'email' => 'agent@example.com',
            'password' => 'SecurePass123',
            'role' => User::ROLE_AGENT,
        ]);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'agent@example.com',
            'password' => 'WrongPass999',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);
    }

    public function test_unauthenticated_user_cannot_access_protected_endpoints(): void
    {
        $this->getJson('/api/v1/tickets')->assertUnauthorized();
        $this->postJson('/api/v1/tickets', [])->assertUnauthorized();
        $this->getJson('/api/v1/customers')->assertUnauthorized();
        $this->getJson('/api/v1/contacts')->assertUnauthorized();
    }
}
