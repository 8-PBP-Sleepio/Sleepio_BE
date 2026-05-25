<?php

namespace App\Http\Controllers\Api\Profile;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class ProfileController extends Controller
{
    public function show(Request $request)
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

    public function update(Request $request)
    {
        try {
            $data = $request->user();

            $validated = $request->validate([
                'name' => 'required|string|max:255',
                'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($data->id)],
                'password' => ['nullable', 'confirmed', Password::min(8)],
                'phone' => 'nullable|string|max:30',
                'profile_photo' => 'nullable|string|max:255',
                'google_id' => 'nullable|string|max:255',
            ]);

            if (empty($validated['password'])) {
                unset($validated['password']);
            }

            $data->update($validated);

            return response()->json([
                'status' => true,
                'message' => 'Update successful',
                'data' => $data->refresh(),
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
}
