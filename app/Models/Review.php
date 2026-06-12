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

    protected function casts(): array
    {
        return [
            'rating' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saved(fn (Review $review) => $review->refreshAverages());
        static::deleted(fn (Review $review) => $review->refreshAverages());
        static::restored(fn (Review $review) => $review->refreshAverages());
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function reviewImages(): HasMany
    {
        return $this->hasMany(ReviewImage::class)->orderBy('id');
    }

    public function reviewLikes(): HasMany
    {
        return $this->hasMany(ReviewLike::class);
    }

    public function reviewComments(): HasMany
    {
        return $this->hasMany(ReviewComment::class)->latest();
    }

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
