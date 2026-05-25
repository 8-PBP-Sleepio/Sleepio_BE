<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function register(Request $request)
    {
        try {
            $validated = $request->validate([
                'name' => 'required|string|max:255',
                'email' => 'required|email|max:255|unique:users,email',
                'password' => ['required', 'confirmed', Password::min(8)],
                'phone' => 'nullable|string|max:30',
                'profile_photo' => 'nullable|string|max:255',
                'google_id' => 'nullable|string|max:255',
                'device_name' => 'nullable|string|max:100',
            ]);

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

            if (! $data || ! Hash::check($validated['password'], $data->password)) {
                return response()->json([
                    'status' => false,
                    'message' => 'Email or password is incorrect',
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
}
