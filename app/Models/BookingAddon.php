<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BookingAddon extends Model
{
    use HasFactory;

    public $timestamps = false;

    protected $fillable = [
        'booking_id',
        'addon_id',
        'qty',
        'subtotal',
    ];

    // Mengatur tipe data quantity dan subtotal add-on booking.
    protected function casts(): array
    {
        return [
            'qty' => 'integer',
            'subtotal' => 'decimal:2',
        ];
    }

    // Relasi add-on terpilih ke booking pemiliknya.
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    // Relasi add-on terpilih ke master add-on.
    public function addon(): BelongsTo
    {
        return $this->belongsTo(Addon::class);
    }
}
