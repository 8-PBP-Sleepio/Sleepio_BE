<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Review extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'user_id',
        'room_id',
        'booking_id',
        'rating',
        'comment',
    ];

    // Mengatur tipe data rating review.
    protected function casts(): array
    {
        return [
            'rating' => 'integer',
        ];
    }

    // Menjalankan update rata-rata rating setelah review berubah.
    protected static function booted(): void
    {
        static::saved(fn (Review $review) => $review->refreshAverages());
        static::deleted(fn (Review $review) => $review->refreshAverages());
        static::restored(fn (Review $review) => $review->refreshAverages());
    }

    // Relasi review ke user pembuat review.
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    // Relasi review ke kamar yang direview.
    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    // Relasi review ke booking yang menjadi syarat review.
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    // Relasi review ke foto hasil upload dari camera/gallery.
    public function reviewImages(): HasMany
    {
        return $this->hasMany(ReviewImage::class)->orderBy('id');
    }

    // Relasi review ke data like.
    public function reviewLikes(): HasMany
    {
        return $this->hasMany(ReviewLike::class);
    }

    // Relasi review ke komentar user.
    public function reviewComments(): HasMany
    {
        return $this->hasMany(ReviewComment::class)->latest();
    }

    // Menghitung ulang rata-rata rating kamar dan hotel setelah review berubah.
    public function refreshAverages(): void
    {
        $room = $this->room()->withTrashed()->first();

        if (! $room) {
            return;
        }

        $roomAverage = (float) $room->reviews()->avg('rating');
        $room->forceFill(['average_rating' => round($roomAverage, 2)])->saveQuietly();

        $hotel = $room->hotel()->withTrashed()->first();

        if (! $hotel) {
            return;
        }

        $hotelAverage = (float) self::query()
            ->whereHas('room', fn (Builder $query) => $query->where('hotel_id', $hotel->id))
            ->avg('rating');

        $hotel->forceFill(['average_rating' => round($hotelAverage, 2)])->saveQuietly();
    }
}
