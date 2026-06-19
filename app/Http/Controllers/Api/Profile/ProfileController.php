<?php

namespace App\Http\Controllers\Api\Profile;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class ProfileController extends Controller
{
    // Mengambil data profil user yang sedang login.
    public function show(Request $request)
    {
        try {
            return response()->json([
                'status' => true,
                'message' => 'Get successful',
                'data' => $this->profileData($request->user()),
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'status' => false,
                'message' => 'Something went wrong',
                'error' => $e->getMessage(),
            ], 400);
        }
    }

    // Mengubah data profil seperti nama, email, phone, password, atau path foto.
    public function update(Request $request)
    {
        try {
            $user = $request->user();
            $passwordRules = ['sometimes', 'nullable', Password::min(6)];

            if ($request->has('password_confirmation')) {
                $passwordRules[] = 'confirmed';
            }

            $validated = $request->validate(
                [
                    'name' => ['sometimes', 'required', 'string', 'max:255'],
                    'email' => ['sometimes', 'required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
                    'phone' => ['sometimes', 'nullable', 'string', 'max:30'],
                    'profile_photo' => ['sometimes', 'nullable', 'string', 'max:2048'],
                    'password' => $passwordRules,
                ],
                [
                    'email.email' => 'Please provide a valid email address (e.g., name@domain.com).',
                    'email.unique' => 'Email already registered',
                ],
            );

            if (array_key_exists('password', $validated) && $this->blankPassword($validated['password'])) {
                unset($validated['password']);
            }

            if ($validated === []) {
                return response()->json([
                    'status' => true,
                    'message' => 'No profile changes submitted',
                    'data' => $this->profileData($user),
                ], 200);
            }

            $user->update($validated);

            return response()->json([
                'status' => true,
                'message' => 'Profile updated successfully',
                'data' => $this->profileData($user->refresh()),
            ], 200);
        } catch (ValidationException $e) {
            return response()->json([
                'status' => false,
                'message' => 'Validation failed',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            return response()->json([
                'status' => false,
                'message' => 'Something went wrong',
                'error' => $e->getMessage(),
            ], 400);
        }
    }

    // Menyimpan foto profil dari camera/gallery lalu mengupdate path foto user.
    public function updatePhoto(Request $request)
    {
        try {
            $validated = $request->validate([
                'image' => 'required|image|mimes:jpg,jpeg,png,webp|max:2048',
            ]);

            $path = $validated['image']->store('uploads/profiles', 'public');
            $user = $request->user();
            $user->update([
                'profile_photo' => $path,
            ]);

            return response()->json([
                'status' => true,
                'message' => 'Profile photo updated successfully',
                'data' => $this->profileData($user->refresh()),
            ], 201);
        } catch (ValidationException $e) {
            return response()->json([
                'status' => false,
                'message' => 'Validation failed',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            return response()->json([
                'status' => false,
                'message' => 'Something went wrong',
                'error' => $e->getMessage(),
            ], 400);
        }
    }

    // Membentuk payload profil lengkap dengan URL foto yang bisa dibuka frontend.
    private function profileData($user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'profile_photo' => $user->profile_photo,
            'profile_photo_url' => $this->profilePhotoUrl($user->profile_photo),
            'google_id' => $user->google_id,
            'created_at' => $user->created_at,
            'updated_at' => $user->updated_at,
        ];
    }

    // Mengubah path foto profil di storage menjadi URL publik.
    private function profilePhotoUrl(?string $profilePhoto): ?string
    {
        if (! $profilePhoto) {
            return null;
        }

        if (Str::startsWith($profilePhoto, ['http://', 'https://', '/storage/'])) {
            return $profilePhoto;
        }

        return Storage::disk('public')->url($profilePhoto);
    }

    // Mengecek apakah password kosong atau hanya placeholder bintang.
    private function blankPassword(mixed $password): bool
    {
        if (! is_string($password)) {
            return true;
        }

        $password = trim($password);

        return $password === '' || preg_match('/^\*+$/', $password) === 1;
    }
}
