<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_user_can_view_profile(): void
    {
        $user = User::factory()->create([
            'name' => 'Jane',
            'email' => 'jane@example.com',
            'phone' => '081234567890',
            'profile_photo' => 'uploads/profiles/jane.jpg',
            'google_id' => null,
        ]);

        $this
            ->withHeader('Authorization', $this->bearerToken($user))
            ->getJson('/api/profile')
            ->assertOk()
            ->assertJsonPath('status', true)
            ->assertJsonPath('message', 'Get successful')
            ->assertJsonPath('data.name', 'Jane')
            ->assertJsonPath('data.email', 'jane@example.com')
            ->assertJsonPath('data.phone', '081234567890')
            ->assertJsonPath('data.profile_photo', 'uploads/profiles/jane.jpg')
            ->assertJsonPath('data.profile_photo_url', Storage::disk('public')->url('uploads/profiles/jane.jpg'));
    }

    public function test_authenticated_user_can_update_profile(): void
    {
        $user = User::factory()->create([
            'email' => 'old@example.com',
            'phone' => null,
            'password' => 'oldsecret',
            'google_id' => 'google-id-should-stay',
        ]);

        $this
            ->withHeader('Authorization', $this->bearerToken($user))
            ->patchJson('/api/profile', [
                'name' => 'Jane Doe',
                'email' => 'jane@example.com',
                'phone' => '081234567890',
                'profile_photo' => 'uploads/profiles/jane.jpg',
                'google_id' => 'changed-google-id',
            ])
            ->assertOk()
            ->assertJsonPath('status', true)
            ->assertJsonPath('message', 'Profile updated successfully')
            ->assertJsonPath('data.name', 'Jane Doe')
            ->assertJsonPath('data.email', 'jane@example.com')
            ->assertJsonPath('data.phone', '081234567890')
            ->assertJsonPath('data.profile_photo', 'uploads/profiles/jane.jpg')
            ->assertJsonPath('data.google_id', 'google-id-should-stay');

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'name' => 'Jane Doe',
            'email' => 'jane@example.com',
            'phone' => '081234567890',
            'profile_photo' => 'uploads/profiles/jane.jpg',
            'google_id' => 'google-id-should-stay',
        ]);

        $this->assertTrue(Hash::check('oldsecret', $user->refresh()->password));
    }

    public function test_profile_update_rejects_duplicate_email(): void
    {
        User::factory()->create([
            'email' => 'taken@example.com',
        ]);

        $user = User::factory()->create([
            'email' => 'jane@example.com',
        ]);

        $this
            ->withHeader('Authorization', $this->bearerToken($user))
            ->patchJson('/api/profile', [
                'email' => 'taken@example.com',
            ])
            ->assertUnprocessable()
            ->assertJsonPath('status', false)
            ->assertJsonPath('message', 'Validation failed')
            ->assertJsonPath('errors.email.0', 'Email already registered')
            ->assertJsonValidationErrors(['email']);

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'email' => 'jane@example.com',
        ]);
    }

    public function test_authenticated_user_can_update_password_without_confirmation(): void
    {
        $user = User::factory()->create([
            'password' => 'oldsecret',
        ]);

        $this
            ->withHeader('Authorization', $this->bearerToken($user))
            ->patchJson('/api/profile', [
                'password' => 'newsecret',
            ])
            ->assertOk()
            ->assertJsonPath('status', true)
            ->assertJsonPath('message', 'Profile updated successfully');

        $this->assertTrue(Hash::check('newsecret', $user->refresh()->password));
    }

    public function test_empty_password_does_not_change_existing_password(): void
    {
        $user = User::factory()->create([
            'password' => 'oldsecret',
        ]);

        $this
            ->withHeader('Authorization', $this->bearerToken($user))
            ->patchJson('/api/profile', [
                'name' => 'Jane',
                'password' => '',
            ])
            ->assertOk()
            ->assertJsonPath('status', true)
            ->assertJsonPath('data.name', 'Jane');

        $this->assertTrue(Hash::check('oldsecret', $user->refresh()->password));
    }

    public function test_authenticated_user_can_upload_profile_photo(): void
    {
        Storage::fake('public');

        $user = User::factory()->create([
            'profile_photo' => null,
        ]);

        $this
            ->withHeaders([
                'Authorization' => $this->bearerToken($user),
                'Accept' => 'application/json',
            ])
            ->post('/api/profile/photo', [
                'image' => UploadedFile::fake()->createWithContent(
                    'avatar.png',
                    base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/p9sAAAAASUVORK5CYII=')
                ),
            ])
            ->assertCreated()
            ->assertJsonPath('status', true)
            ->assertJsonPath('message', 'Profile photo updated successfully');

        $path = $user->refresh()->profile_photo;

        $this->assertNotNull($path);
        $this->assertStringStartsWith('uploads/profiles/', $path);
        Storage::disk('public')->assertExists($path);
    }

    private function bearerToken(User $user): string
    {
        return 'Bearer '.$user->createToken('profile-test')->plainTextToken;
    }
}
