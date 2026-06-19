<?php

namespace App\Http\Controllers\Api\Uploads;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class UploadController extends Controller
{
    // Menerima file image dari camera/gallery dan menyimpannya ke folder upload yang dipilih.
    public function image(Request $request)
    {
        try {
            $validated = $request->validate([
                'image' => 'required|image|mimes:jpg,jpeg,png,webp|max:2048',
                'folder' => ['nullable', Rule::in(['hotels', 'rooms', 'reviews', 'payments', 'profiles', 'general'])],
            ]);

            $folder = $validated['folder'] ?? 'general';
            $path = $request->file('image')->store("uploads/{$folder}", 'public');

            return response()->json([
                'status' => true,
                'message' => 'Upload successful',
                'data' => [
                    'path' => $path,
                    'url' => asset('storage/'.$path),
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
}
