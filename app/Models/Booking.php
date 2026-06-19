<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Booking extends Model
{
    use HasFactory, SoftDeletes;

    public const STATUS_PENDING = 'pending';

    public const STATUS_PAID = 'paid';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'booking_code',
        'user_id',
        'room_id',
        'check_in',
        'check_out',
        'total_night',
        'guest_total',
        'subtotal',
        'admin_fee',
        'total_price',
        'status',
        'qr_code',
        'pdf_receipt',
    ];

    // Mengatur tipe data field booking saat dibaca dari database.
    protected function casts(): array
    {
        return [
            'check_in' => 'date',
            'check_out' => 'date',
            'total_night' => 'integer',
            'guest_total' => 'integer',
            'subtotal' => 'decimal:2',
            'admin_fee' => 'decimal:2',
            'total_price' => 'decimal:2',
        ];
    }

    // Relasi booking ke user pemilik booking.
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    // Relasi booking ke kamar yang dipesan.
    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    // Relasi booking ke daftar add-on yang dipilih.
    public function bookingAddons(): HasMany
    {
        return $this->hasMany(BookingAddon::class);
    }

    // Relasi booking ke data payment.
    public function payment(): HasOne
    {
        return $this->hasOne(Payment::class);
    }

    // Relasi booking ke review setelah user selesai menginap.
    public function review(): HasOne
    {
        return $this->hasOne(Review::class);
    }
}
