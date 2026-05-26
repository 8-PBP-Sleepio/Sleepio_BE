<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function register(Request $request)
    {
        try {
            $validated = $request->validate(
                [
                    'name' => 'required|string|max:255',
                    'email' => 'required|email|max:255|unique:users,email',
                    'password' => ['required', 'confirmed', Password::min(6)],
                    'phone' => 'nullable|string|max:30',
                    'profile_photo' => 'nullable|string|max:255',
                    'google_id' => 'nullable|string|max:255',
                    'device_name' => 'nullable|string|max:100',
                ],
                [
                    'email.unique' => 'Email already registered',
                ],
            );

            $deviceName = $validated['device_name'] ?? 'mobile';
            unset($validated['device_name']);

            $data = User::create($validated);
            $token = $data->createToken($deviceName)->plainTextToken;

            return response()->json([
                'status' => true,
                'message' => 'Register successful',
                'data' => [
                    'token_type' => 'Bearer',
                    'access_token' => $token,
                    'user' => $data,
                ],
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

    public function login(Request $request)
    {
        try {
            $validated = $request->validate([
                'email' => 'required|email',
                'password' => 'required|string',
                'device_name' => 'nullable|string|max:100',
            ]);

            $data = User::where('email', $validated['email'])->first();

            if (! $data) {
                return response()->json([
                    'status' => false,
                    'message' => 'Email not found',
                    'errors' => [
                        'email' => ['Email not found'],
                    ],
                ], 401);
            }

            if (! Hash::check($validated['password'], $data->password)) {
                return response()->json([
                    'status' => false,
                    'message' => 'Password is incorrect',
                    'errors' => [
                        'password' => ['Password is incorrect'],
                    ],
                ], 401);
            }

            $token = $data->createToken($validated['device_name'] ?? 'mobile')->plainTextToken;

            return response()->json([
                'status' => true,
                'message' => 'Login successful',
                'data' => [
                    'token_type' => 'Bearer',
                    'access_token' => $token,
                    'user' => $data,
                ],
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

    public function google(Request $request)
    {
        try {
            $validated = $request->validate([
                'id_token' => 'required_without:credential|string',
                'credential' => 'required_without:id_token|string',
                'device_name' => 'nullable|string|max:100',
            ]);

            $clientIds = $this->googleClientIds();

            if ($clientIds === []) {
                return response()->json([
                    'status' => false,
                    'message' => 'Google client ID is not configured',
                ], 500);
            }

            $payload = $this->verifyGoogleIdToken($validated['id_token'] ?? $validated['credential'], $clientIds);

            if (! $payload) {
                return $this->invalidGoogleTokenResponse();
            }

            if (empty($payload['sub']) || empty($payload['email']) || ! $this->isGoogleEmailVerified($payload)) {
                return $this->invalidGoogleTokenResponse();
            }

            $email = $payload['email'];
            $googleId = $payload['sub'];
            $user = User::where('google_id', $googleId)
                ->orWhere('email', $email)
                ->first();

            if (! $user) {
                $user = new User;
                $user->password = Str::random(32);
            }

            $user->forceFill([
                'name' => $payload['name'] ?? $user->name ?? Str::before($email, '@'),
                'email' => $email,
                'email_verified_at' => $user->email_verified_at ?? now(),
                'google_id' => $googleId,
                'profile_photo' => $payload['picture'] ?? $user->profile_photo,
            ])->save();

            $token = $user->createToken($validated['device_name'] ?? 'mobile')->plainTextToken;

            return response()->json([
                'status' => true,
                'message' => 'Google login successful',
                'data' => [
                    'token_type' => 'Bearer',
                    'access_token' => $token,
                    'user' => $user->refresh(),
                ],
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

    public function me(Request $request)
    {
        try {
            return response()->json([
                'status' => true,
                'message' => 'Get successful',
                'data' => $request->user(),
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'status' => false,
                'message' => 'Something went wrong',
                'error' => $e->getMessage(),
            ], 400);
        }
    }

    public function logout(Request $request)
    {
        try {
            $request->user()?->currentAccessToken()?->delete();

            return response()->json([
                'status' => true,
                'message' => 'Logout successful',
                'data' => null,
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'status' => false,
                'message' => 'Something went wrong',
                'error' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * @return list<string>
     */
    private function googleClientIds(): array
    {
        return array_values(config('services.google.client_ids', []));
    }

    /**
     * @param  list<string>  $clientIds
     * @return array<string, mixed>|null
     */
    private function verifyGoogleIdToken(string $idToken, array $clientIds): ?array
    {
        try {
            $response = Http::acceptJson()
                ->timeout(10)
                ->get('https://oauth2.googleapis.com/tokeninfo', [
                    'id_token' => $idToken,
                ]);
        } catch (\Throwable) {
            return null;
        }

        if (! $response->ok()) {
            return null;
        }

        $payload = $response->json();

        if (! is_array($payload)) {
            return null;
        }

        if (! in_array($payload['aud'] ?? null, $clientIds, true)) {
            return null;
        }

        if (! in_array($payload['iss'] ?? null, ['accounts.google.com', 'https://accounts.google.com'], true)) {
            return null;
        }

        if (empty($payload['exp']) || ((int) $payload['exp']) <= now()->timestamp) {
            return null;
        }

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function isGoogleEmailVerified(array $payload): bool
    {
        return in_array($payload['email_verified'] ?? false, [true, 'true', 1, '1'], true);
    }

    private function invalidGoogleTokenResponse()
    {
        return response()->json([
            'status' => false,
            'message' => 'Invalid Google token',
            'errors' => [
                'id_token' => ['Invalid Google token'],
            ],
        ], 401);
    }
}
