<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_register_and_receive_token(): void
    {
        $response = $this->postJson('/api/auth/register', [
            'name' => 'Kinaya',
            'email' => 'kinaya@example.com',
            'password' => 'secret',
            'password_confirmation' => 'secret',
            'phone' => '081234567890',
            'device_name' => 'flutter-android',
        ]);

        $response
            ->assertCreated()
            ->assertJsonPath('status', true)
            ->assertJsonPath('message', 'Register successful')
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonPath('data.user.email', 'kinaya@example.com')
            ->assertJsonStructure([
                'data' => [
                    'access_token',
                    'user' => ['id', 'name', 'email', 'phone'],
                ],
            ]);

        $user = User::where('email', 'kinaya@example.com')->firstOrFail();

        $this->assertNotSame('secret', $user->password);
        $this->assertDatabaseHas('users', [
            'email' => 'kinaya@example.com',
            'phone' => '081234567890',
        ]);
        $this->assertDatabaseCount('personal_access_tokens', 1);
    }

    public function test_register_requires_unique_email(): void
    {
        User::factory()->create([
            'email' => 'kinaya@example.com',
        ]);

        $response = $this->postJson('/api/auth/register', [
            'name' => 'Kinaya',
            'email' => 'kinaya@example.com',
            'password' => 'secret',
            'password_confirmation' => 'secret',
        ]);

        $response
            ->assertUnprocessable()
            ->assertJsonPath('status', false)
            ->assertJsonPath('errors.email.0', 'Email already registered')
            ->assertJsonValidationErrors(['email']);

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_register_requires_password_with_minimum_six_characters(): void
    {
        $response = $this->postJson('/api/auth/register', [
            'name' => 'Kinaya',
            'email' => 'kinaya@example.com',
            'password' => '12345',
            'password_confirmation' => '12345',
        ]);

        $response
            ->assertUnprocessable()
            ->assertJsonPath('status', false)
            ->assertJsonValidationErrors(['password']);

        $this->assertDatabaseMissing('users', [
            'email' => 'kinaya@example.com',
        ]);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_user_can_login_and_receive_token(): void
    {
        User::factory()->create([
            'email' => 'test@example.com',
            'password' => 'password123',
        ]);

        $response = $this->postJson('/api/auth/login', [
            'email' => 'test@example.com',
            'password' => 'password123',
            'device_name' => 'flutter-android',
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('status', true)
            ->assertJsonPath('message', 'Login successful')
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonPath('data.user.email', 'test@example.com')
            ->assertJsonStructure([
                'data' => [
                    'access_token',
                    'user' => ['id', 'name', 'email'],
                ],
            ]);

        $this->assertDatabaseCount('personal_access_tokens', 1);
    }

    public function test_user_can_login_with_google_and_receive_token(): void
    {
        config(['services.google.client_ids' => ['google-client-id']]);

        Http::fake([
            'https://oauth2.googleapis.com/tokeninfo*' => Http::response([
                'iss' => 'https://accounts.google.com',
                'aud' => 'google-client-id',
                'exp' => now()->addHour()->timestamp,
                'sub' => 'google-user-id',
                'email' => 'google@example.com',
                'email_verified' => 'true',
                'name' => 'Google User',
                'picture' => 'https://example.com/avatar.jpg',
            ]),
        ]);

        $response = $this->postJson('/api/auth/google', [
            'id_token' => 'valid-google-id-token',
            'device_name' => 'flutter-android',
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('status', true)
            ->assertJsonPath('message', 'Google login successful')
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonPath('data.user.email', 'google@example.com')
            ->assertJsonPath('data.user.google_id', 'google-user-id')
            ->assertJsonStructure([
                'data' => [
                    'access_token',
                    'user' => ['id', 'name', 'email', 'google_id', 'profile_photo'],
                ],
            ]);

        $this->assertDatabaseHas('users', [
            'email' => 'google@example.com',
            'google_id' => 'google-user-id',
            'profile_photo' => 'https://example.com/avatar.jpg',
        ]);
        $this->assertDatabaseCount('personal_access_tokens', 1);
    }

    public function test_google_login_rejects_invalid_token(): void
    {
        config(['services.google.client_ids' => ['google-client-id']]);

        Http::fake([
            'https://oauth2.googleapis.com/tokeninfo*' => Http::response([
                'error' => 'invalid_token',
            ], 400),
        ]);

        $response = $this->postJson('/api/auth/google', [
            'id_token' => 'invalid-google-id-token',
        ]);

        $response
            ->assertUnauthorized()
            ->assertJsonPath('status', false)
            ->assertJsonPath('message', 'Invalid Google token')
            ->assertJsonValidationErrors(['id_token']);

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_google_login_rejects_wrong_client_id(): void
    {
        config(['services.google.client_ids' => ['google-client-id']]);

        Http::fake([
            'https://oauth2.googleapis.com/tokeninfo*' => Http::response([
                'iss' => 'https://accounts.google.com',
                'aud' => 'other-client-id',
                'exp' => now()->addHour()->timestamp,
                'sub' => 'google-user-id',
                'email' => 'google@example.com',
                'email_verified' => 'true',
                'name' => 'Google User',
            ]),
        ]);

        $response = $this->postJson('/api/auth/google', [
            'id_token' => 'valid-google-id-token',
        ]);

        $response
            ->assertUnauthorized()
            ->assertJsonPath('status', false)
            ->assertJsonPath('message', 'Invalid Google token')
            ->assertJsonValidationErrors(['id_token']);

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_login_rejects_unknown_email(): void
    {
        $response = $this->postJson('/api/auth/login', [
            'email' => 'unknown@example.com',
            'password' => 'password123',
        ]);

        $response
            ->assertUnauthorized()
            ->assertJsonPath('status', false)
            ->assertJsonPath('message', 'Email not found')
            ->assertJsonValidationErrors(['email']);

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_login_rejects_incorrect_password(): void
    {
        User::factory()->create([
            'email' => 'test@example.com',
            'password' => 'password123',
        ]);

        $response = $this->postJson('/api/auth/login', [
            'email' => 'test@example.com',
            'password' => 'wrong-password',
        ]);

        $response
            ->assertUnauthorized()
            ->assertJsonPath('status', false)
            ->assertJsonPath('message', 'Password is incorrect')
            ->assertJsonValidationErrors(['password']);

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_authenticated_user_can_view_profile_and_logout(): void
    {
        $user = User::factory()->create([
            'email' => 'me@example.com',
        ]);
        $token = $user->createToken('test-device')->plainTextToken;

        $this
            ->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('status', true)
            ->assertJsonPath('data.email', 'me@example.com');

        $this
            ->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/auth/logout')
            ->assertOk()
            ->assertJsonPath('status', true)
            ->assertJsonPath('message', 'Logout successful');

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }
}
