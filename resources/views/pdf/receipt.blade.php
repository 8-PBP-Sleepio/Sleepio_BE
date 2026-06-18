<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Sleepio Receipt {{ $booking->booking_code }}</title>
    <style>
        @page {
            margin: 0;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            font-family: DejaVu Sans, sans-serif;
            color: #111827;
            background: #ffffff;
            font-size: 8.5px;
        }

        .receipt {
            width: 420px;
            margin: 0 auto;
            background: #ffffff;
        }

        .brand-header {
            width: 420px;
            height: 185px;
            overflow: hidden;
        }

        .brand-header img {
            width: 420px;
            height: 185px;
            object-fit: cover;
        }

        .body {
            padding: 14px 32px 22px;
        }

        .hotel-name {
            text-align: center;
            font-size: 10.5px;
            font-weight: bold;
            line-height: 18px;
        }

        .hotel-icon {
            display: inline-block;
            width: 18px;
            height: 18px;
            margin-right: 6px;
            border-radius: 9px;
            background: #2154af;
            color: #ffffff;
            text-align: center;
            font-size: 8px;
            font-weight: bold;
            line-height: 18px;
        }

        .divider {
            height: 1px;
            background: #ccd9e8;
            margin: 9px 0;
        }

        .title {
            color: #2154af;
            font-size: 12px;
            font-weight: bold;
            text-align: center;
            letter-spacing: .2px;
        }

        .section-label {
            height: 22px;
            margin-top: 8px;
            padding: 6px 10px 0;
            background: #e6edf7;
            color: #2154af;
            font-size: 9.5px;
            font-weight: bold;
        }

        .info-row {
            width: 100%;
            padding: 3.8px 0 3.8px 10px;
        }

        .info-label {
            display: inline-block;
            width: 104px;
            font-weight: bold;
            vertical-align: top;
        }

        .info-value {
            display: inline-block;
            width: 220px;
            vertical-align: top;
        }

        .price-row {
            width: 100%;
            padding: 3px 0 3px 10px;
        }

        .price-label {
            display: inline-block;
            width: 210px;
            vertical-align: top;
        }

        .price-value {
            display: inline-block;
            width: 110px;
            text-align: right;
            vertical-align: top;
        }

        .addon-row {
            padding-left: 22px;
        }

        .total-box {
            height: 24px;
            margin-top: 3px;
            padding: 5px 10px 0;
            background: #e6edf7;
            font-weight: bold;
        }

        .qr-wrap {
            margin-top: 16px;
            text-align: center;
        }

        .qr-box {
            display: inline-block;
            width: 96px;
            height: 96px;
            padding-top: 26px;
            border: 6px solid #111827;
            font-size: 7px;
            font-weight: bold;
            line-height: 11px;
            text-align: center;
        }

        .qr-text {
            margin-top: 5px;
            font-size: 7.5px;
        }

        .footer {
            text-align: center;
            font-size: 7.5px;
            line-height: 12px;
        }
    </style>
</head>
<body>
@php
    $room = $booking->room;
    $hotel = $room?->hotel;
    $payment = $booking->payment;
    $addons = $booking->bookingAddons;
    $addonTotal = $addons->sum('subtotal');
    $headerPath = public_path('images/sleepio_receipt_header.jpg');
    $headerSrc = file_exists($headerPath)
        ? 'data:image/jpeg;base64,'.base64_encode(file_get_contents($headerPath))
        : null;
    $money = fn ($value) => 'Rp '.number_format((float) $value, 0, ',', '.');
    $date = fn ($value) => $value ? \Carbon\Carbon::parse($value)->format('d M Y') : '-';
@endphp

<div class="receipt">
    <div class="brand-header">
        @if ($headerSrc)
            <img src="{{ $headerSrc }}" alt="Sleepio receipt header">
        @endif
    </div>

    <div class="body">
        <div class="hotel-name">
            <span class="hotel-icon">H</span>{{ $hotel?->name ?? 'Hotel' }}
        </div>

        <div class="divider"></div>
        <div class="title">HOTEL BOOKING RECEIPT</div>
        <div class="divider"></div>

        <div class="info-row">
            <span class="info-label">Order Number:</span>
            <span class="info-value">{{ $booking->booking_code }}</span>
        </div>
        <div class="info-row">
            <span class="info-label">Booking Date:</span>
            <span class="info-value">{{ $date($booking->created_at) }}</span>
        </div>
        <div class="info-row">
            <span class="info-label">Name:</span>
            <span class="info-value">{{ $booking->user?->name ?? '-' }}</span>
        </div>
        <div class="info-row">
            <span class="info-label">Email:</span>
            <span class="info-value">{{ $booking->user?->email ?? '-' }}</span>
        </div>
        <div class="info-row">
            <span class="info-label">Phone Number:</span>
            <span class="info-value">{{ $booking->user?->phone ?? '-' }}</span>
        </div>

        <div class="section-label">Hotel</div>
        <div class="info-row">
            <span class="info-label">Hotel Name:</span>
            <span class="info-value">{{ $hotel?->name ?? '-' }}</span>
        </div>
        <div class="info-row">
            <span class="info-label">Room Type:</span>
            <span class="info-value">{{ $room?->title ?? $room?->roomType?->name ?? '-' }}</span>
        </div>
        <div class="info-row">
            <span class="info-label">Hotel Address:</span>
            <span class="info-value">{{ $hotel?->address ?? '-' }}</span>
        </div>
        <div class="info-row">
            <span class="info-label">Check-In:</span>
            <span class="info-value">{{ $date($booking->check_in) }}</span>
        </div>
        <div class="info-row">
            <span class="info-label">Check-Out:</span>
            <span class="info-value">{{ $date($booking->check_out) }}</span>
        </div>
        <div class="info-row">
            <span class="info-label">Duration:</span>
            <span class="info-value">{{ $booking->total_night }} Nights</span>
        </div>

        <div class="section-label">Price Details</div>
        <div class="price-row">
            <span class="price-label">Room Price</span>
            <span class="price-value">{{ $money($booking->subtotal) }}</span>
        </div>
        <div class="price-row">
            <span class="price-label">Admin Fee</span>
            <span class="price-value">{{ $money($booking->admin_fee) }}</span>
        </div>
        <div class="price-row">
            <span class="price-label">Add-ons</span>
            <span class="price-value">{{ $addons->isEmpty() ? '-' : $money($addonTotal) }}</span>
        </div>
        @foreach ($addons as $bookingAddon)
            <div class="price-row addon-row">
                <span class="price-label">{{ $bookingAddon->addon?->name ?? 'Addon' }} x{{ $bookingAddon->qty }}</span>
                <span class="price-value">{{ $money($bookingAddon->subtotal) }}</span>
            </div>
        @endforeach
        <div class="total-box">
            <span class="price-label">Total</span>
            <span class="price-value">{{ $money($booking->total_price) }}</span>
        </div>

        <div class="qr-wrap">
            <div class="qr-box">{{ $booking->booking_code }}</div>
            <div class="qr-text">Scan to verify booking</div>
        </div>

        <div class="divider"></div>
        <div class="footer">
            <div>Thank you for your booking</div>
            <div>Please present this QR Code at check-in</div>
        </div>
    </div>
</div>
</body>
</html>
