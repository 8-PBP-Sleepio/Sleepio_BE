<?php

namespace App\Http\Controllers\Api\Reviews;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Review;
use App\Models\ReviewComment;
use App\Models\ReviewLike;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReviewController extends Controller
{
    // Mengambil daftar review, termasuk filter review bergambar dari upload camera/gallery.
    public function index(Request $request)
    {
        try {
            $perPage = min((int) $request->query('per_page', 10), (int) config('hotel_booking.max_pagination_per_page', 50));
            $sort = $request->query('sort', 'latest'); // latest | popular | picture
            $roomId = $request->query('room_id');
            $hotelId = $request->query('hotel_id');

            $query = Review::with($this->reviewRelations())
                ->withCount([
                    'reviewLikes as likes_count',
                    'reviewComments as comments_count',
                ])
                ->when($roomId, fn ($q, $id) => $q->where('room_id', $id))
                ->when($hotelId, fn ($q, $id) => $q->whereHas('room', fn ($r) => $r->where('hotel_id', $id)));

            // Filter hanya review yang punya foto
            if ($sort === 'picture') {
                $query->whereHas('reviewImages');
            }

            // Sorting
            if ($sort === 'popular') {
                $query->orderByDesc('rating')->orderByDesc('created_at');
            } else {
                $query->latest();
            }

            $reviews = $query->paginate($perPage);
            $this->appendInteractionState($reviews->getCollection(), $this->authenticatedUserId());

            // Rating distribution (untuk bar chart bintang 1-5)
            $ratingDistribution = null;
            if ($roomId || $hotelId) {
                $distQuery = Review::when($roomId, fn ($q, $id) => $q->where('room_id', $id))
                    ->when($hotelId, fn ($q, $id) => $q->whereHas('room', fn ($r) => $r->where('hotel_id', $id)));

                $ratingDistribution = $distQuery->select('rating', DB::raw('count(*) as total'))
                    ->groupBy('rating')
                    ->orderByDesc('rating')
                    ->get()
                    ->keyBy('rating')
                    ->map(fn ($item) => $item->total);

                // Pastikan semua bintang 1-5 ada
                $distribution = [];
                for ($i = 5; $i >= 1; $i--) {
                    $distribution[$i] = $ratingDistribution->get($i, 0);
                }

                $ratingDistribution = $distribution;
            }

            return response()->json([
                'status' => true,
                'message' => 'Get successful',
                'rating_distribution' => $ratingDistribution,
                'data' => $reviews,
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'status' => false,
                'message' => 'Something went wrong',
                'error' => $e->getMessage(),
            ], 400);
        }
    }

    // Membuat review untuk booking yang sudah paid/completed dan menyimpan foto review.
    public function store(Request $request)
    {
        try {
            $validated = $request->validate([
                'booking_id' => 'required|exists:bookings,id',
                'rating' => 'required|integer|min:1|max:5',
                'comment' => 'nullable|string',
                'image_urls' => 'nullable|array',
                'image_urls.*' => 'required|string|max:255',
                'images' => 'nullable|array',
                'images.*' => 'required|image|mimes:jpg,jpeg,png,webp|max:2048',
            ]);

            $booking = Booking::find($validated['booking_id']);

            if (! $booking) {
                return response()->json([
                    'status' => false,
                    'message' => 'Data not found',
                ], 404);
            }

            if ($booking->user_id !== $request->user()->id) {
                return response()->json([
                    'status' => false,
                    'message' => 'Forbidden',
                ], 403);
            }

            if (! in_array($booking->status, [Booking::STATUS_PAID, Booking::STATUS_COMPLETED], true)) {
                return response()->json([
                    'status' => false,
                    'message' => 'Only paid or completed bookings can be reviewed',
                ], 422);
            }

            if (Carbon::today()->lessThanOrEqualTo($booking->check_out->startOfDay())) {
                return response()->json([
                    'status' => false,
                    'message' => 'Booking can only be reviewed after check-out date',
                ], 422);
            }

            $existingReview = Review::withTrashed()
                ->where('booking_id', $booking->id)
                ->first();

            if ($existingReview && ! $existingReview->trashed()) {
                return response()->json([
                    'status' => false,
                    'message' => 'This booking already has a review',
                ], 422);
            }

            $data = DB::transaction(function () use ($request, $booking, $validated, $existingReview) {
                $imageUrls = $validated['image_urls'] ?? [];
                $imageFiles = $request->file('images', []);

                if ($existingReview && $existingReview->trashed()) {
                    $existingReview->restore();
                    $existingReview->forceFill([
                        'user_id' => $request->user()->id,
                        'room_id' => $booking->room_id,
                        'rating' => $validated['rating'],
                        'comment' => $validated['comment'] ?? null,
                    ])->save();
                    $existingReview->reviewImages()->delete();
                    $review = $existingReview;
                } else {
                    $review = Review::create([
                        'user_id' => $request->user()->id,
                        'room_id' => $booking->room_id,
                        'booking_id' => $booking->id,
                        'rating' => $validated['rating'],
                        'comment' => $validated['comment'] ?? null,
                    ]);
                }

                foreach ($imageUrls as $imageUrl) {
                    $review->reviewImages()->create(['image_url' => $imageUrl]);
                }

                foreach ($imageFiles as $imageFile) {
                    $path = $imageFile->store('uploads/reviews', 'public');
                    $review->reviewImages()->create(['image_url' => $path]);
                }

                return $this->reviewPayload($review, $request->user()->id);
            });

            return response()->json([
                'status' => true,
                'message' => 'Create successful',
                'data' => $data,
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

    // Mengambil detail review beserta foto, komentar, dan status like.
    public function show($id)
    {
        try {
            $data = Review::with($this->reviewRelations(includeBooking: true))
                ->withCount([
                    'reviewLikes as likes_count',
                    'reviewComments as comments_count',
                ])
                ->find($id);

            if (! $data) {
                return response()->json([
                    'status' => false,
                    'message' => 'Data not found',
                ], 404);
            }

            return response()->json([
                'status' => true,
                'message' => 'Get successful',
                'data' => $this->reviewPayload($data, $this->authenticatedUserId()),
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'status' => false,
                'message' => 'Something went wrong',
                'error' => $e->getMessage(),
            ], 400);
        }
    }

    // Mengubah review dan mengganti/menambah foto review dari upload image.
    public function update(Request $request, $id)
    {
        try {
            $data = Review::find($id);

            if (! $data) {
                return response()->json([
                    'status' => false,
                    'message' => 'Data not found',
                ], 404);
            }

            if ($data->user_id !== $request->user()->id) {
                return response()->json([
                    'status' => false,
                    'message' => 'Forbidden',
                ], 403);
            }

            $validated = $request->validate([
                'rating' => 'required|integer|min:1|max:5',
                'comment' => 'nullable|string',
                'image_urls' => 'nullable|array',
                'image_urls.*' => 'required|string|max:255',
                'images' => 'nullable|array',
                'images.*' => 'required|image|mimes:jpg,jpeg,png,webp|max:2048',
                'replace_images' => 'nullable|boolean',
            ]);

            $data = DB::transaction(function () use ($data, $request, $validated) {
                $imageUrls = $validated['image_urls'] ?? [];
                $imageFiles = $request->file('images', []);
                $replaceImages = (bool) ($validated['replace_images'] ?? false);
                unset($validated['image_urls']);
                unset($validated['images']);
                unset($validated['replace_images']);

                $data->update($validated);

                if ($replaceImages || $imageUrls !== [] || $imageFiles !== []) {
                    $data->reviewImages()->delete();

                    foreach ($imageUrls as $imageUrl) {
                        $data->reviewImages()->create(['image_url' => $imageUrl]);
                    }

                    foreach ($imageFiles as $imageFile) {
                        $path = $imageFile->store('uploads/reviews', 'public');
                        $data->reviewImages()->create(['image_url' => $path]);
                    }
                }

                return $this->reviewPayload($data, $request->user()->id);
            });

            return response()->json([
                'status' => true,
                'message' => 'Update successful',
                'data' => $data,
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

    // Menghapus review milik user yang sedang login.
    public function destroy(Request $request, $id)
    {
        try {
            $data = Review::find($id);

            if (! $data) {
                return response()->json([
                    'status' => false,
                    'message' => 'Data not found',
                ], 404);
            }

            if ($data->user_id !== $request->user()->id) {
                return response()->json([
                    'status' => false,
                    'message' => 'Forbidden',
                ], 403);
            }

            $data->delete();

            return response()->json([
                'status' => true,
                'message' => 'Delete successful',
                'data' => $data,
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'status' => false,
                'message' => 'Something went wrong',
                'error' => $e->getMessage(),
            ], 400);
        }
    }

    // Toggle like/unlike pada review.
    public function like(Request $request, Review $review)
    {
        try {
            $existing = ReviewLike::where('review_id', $review->id)
                ->where('user_id', $request->user()->id)
                ->first();

            if ($existing) {
                $existing->delete();
                $message = 'Review unliked';
            } else {
                ReviewLike::create([
                    'review_id' => $review->id,
                    'user_id' => $request->user()->id,
                ]);
                $message = 'Review liked';
            }

            return response()->json([
                'status' => true,
                'message' => $message,
                'data' => $this->reviewPayload($review, $request->user()->id),
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'status' => false,
                'message' => 'Something went wrong',
                'error' => $e->getMessage(),
            ], 400);
        }
    }

    // Menambahkan komentar pada review.
    public function comment(Request $request, Review $review)
    {
        try {
            $validated = $request->validate([
                'comment' => 'required|string|max:1000',
            ]);

            ReviewComment::create([
                'review_id' => $review->id,
                'user_id' => $request->user()->id,
                'comment' => $validated['comment'],
                'is_management' => false,
            ]);

            return response()->json([
                'status' => true,
                'message' => 'Comment added',
                'data' => $this->reviewPayload($review, $request->user()->id),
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

    // Menentukan relasi yang perlu dimuat untuk data review.
    private function reviewRelations(bool $includeBooking = false): array
    {
        $relations = ['user', 'room.hotel', 'reviewImages', 'reviewComments.user'];

        if ($includeBooking) {
            $relations[] = 'booking';
        }

        return $relations;
    }

    // Mengambil ID user login dari guard sanctum jika tersedia.
    private function authenticatedUserId(): ?int
    {
        return auth('sanctum')->id();
    }

    // Menyiapkan payload review lengkap sebelum dikirim ke frontend.
    private function reviewPayload(Review $review, ?int $userId): Review
    {
        $review->load($this->reviewRelations(includeBooking: true))
            ->loadCount([
                'reviewLikes as likes_count',
                'reviewComments as comments_count',
            ]);

        $this->appendInteractionState(collect([$review]), $userId);

        return $review;
    }

    // Menambahkan status like dan URL gambar review yang bisa dibuka frontend.
    private function appendInteractionState($reviews, ?int $userId): void
    {
        $likedReviewIds = [];

        if ($userId && $reviews->isNotEmpty()) {
            $likedReviewIds = ReviewLike::where('user_id', $userId)
                ->whereIn('review_id', $reviews->pluck('id'))
                ->pluck('review_id')
                ->all();
        }

        $likedLookup = array_flip($likedReviewIds);

        $reviews->each(function (Review $review) use ($likedLookup): void {
            $review->setAttribute('is_liked', isset($likedLookup[$review->id]));
            $review->reviewImages->each(function ($image): void {
                $imageUrl = $image->image_url;
                if (! $imageUrl) {
                    return;
                }

                $image->setAttribute('image_url', $this->reviewImageUrl($imageUrl));
            });
            $review->setAttribute('comments', $review->reviewComments);
        });
    }

    // Mengubah path gambar review hasil upload menjadi URL publik.
    private function reviewImageUrl(string $imageUrl): string
    {
        if (preg_match('/^https?:\/\//i', $imageUrl)) {
            return $imageUrl;
        }

        $path = ltrim($imageUrl, '/');
        if (str_starts_with($path, 'storage/')) {
            $path = substr($path, strlen('storage/'));
        }

        return '/storage/'.$path;
    }
}
