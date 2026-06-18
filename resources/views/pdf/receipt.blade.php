<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Sleepio Receipt {{ $booking->booking_code }}</title>
    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            font-family: DejaVu Sans, sans-serif;
            color: #1f2937;
            background: #f3f5f9;
            font-size: 12px;
        }

        .page {
            width: 100%;
            padding: 28px;
        }

        .receipt {
            background: #ffffff;
            border-radius: 12px;
            overflow: hidden;
            border: 1px solid #d9e2f1;
        }

        .hero {
            background: #214da6;
            color: #ffffff;
            padding: 28px 32px;
        }

        .brand {
            font-size: 28px;
            font-weight: 700;
            margin-bottom: 4px;
        }

        .subtitle {
            font-size: 12px;
            opacity: .9;
        }

        .content {
            padding: 26px 32px 30px;
        }

        h1 {
            margin: 0 0 4px;
            font-size: 22px;
        }

        .code {
            margin-bottom: 18px;
            color: #214da6;
            font-weight: 700;
        }

        .section-title {
            margin: 20px 0 10px;
            padding: 8px 10px;
            background: #e9eef8;
            border-radius: 8px;
            font-size: 12px;
            font-weight: 700;
            letter-spacing: .5px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        td {
            padding: 7px 0;
            border-bottom: 1px solid #edf1f7;
            vertical-align: top;
        }

        td:first-child {
            width: 38%;
            color: #667085;
        }

        td:last-child {
            width: 62%;
            text-align: right;
            font-weight: 700;
        }

        .total-row td {
            padding-top: 14px;
            border-bottom: 0;
            font-size: 16px;
            color: #214da6;
        }

        .footer {
            padding: 16px 32px 24px;
            text-align: center;
            color: #667085;
            font-size: 11px;
        }
    </style>
</head>
<body>
@php
    $room = $booking->room;
    $hotel = $room?->hotel;
    $payment = $booking->payment;
    $addonsTotal = $booking->bookingAddons->sum('subtotal');
    $money = fn ($value) => 'Rp '.number_format((float) $value, 0, ',', '.');
    $date = fn ($value) => $value ? \Carbon\Carbon::parse($value)->format('d M Y') : '-';
@endphp

<div class="page">
    <div class="receipt">
        <div class="hero">
            <div class="brand">Sleepio</div>
            <div class="subtitle">Hotel Booking Receipt</div>
        </div>

        <div class="content">
            <h1>Booking Receipt</h1>
            <div class="code">{{ $booking->booking_code }}</div>

            <div class="section-title">Booking Details</div>
            <table>
                <tr><td>Booking Date</td><td>{{ $date($booking->created_at) }}</td></tr>
                <tr><td>Status</td><td>{{ ucfirst($booking->status) }}</td></tr>
                <tr><td>Guest</td><td>{{ $booking->user?->name ?? '-' }}</td></tr>
                <tr><td>Email</td><td>{{ $booking->user?->email ?? '-' }}</td></tr>
                <tr><td>Phone</td><td>{{ $booking->user?->phone ?? '-' }}</td></tr>
            </table>

            <div class="section-title">Hotel Details</div>
            <table>
                <tr><td>Hotel</td><td>{{ $hotel?->name ?? '-' }}</td></tr>
                <tr><td>Room</td><td>{{ $room?->title ?? '-' }}</td></tr>
                <tr><td>Type</td><td>{{ $room?->roomType?->name ?? '-' }}</td></tr>
                <tr><td>Address</td><td>{{ $hotel?->address ?? '-' }}</td></tr>
                <tr><td>Check-in</td><td>{{ $date($booking->check_in) }}</td></tr>
                <tr><td>Check-out</td><td>{{ $date($booking->check_out) }}</td></tr>
                <tr><td>Duration</td><td>{{ $booking->total_night }} Nights</td></tr>
            </table>

            <div class="section-title">Payment Details</div>
            <table>
                <tr><td>Method</td><td>{{ $payment?->payment_method ?? 'Paid' }}</td></tr>
                <tr><td>Payment Status</td><td>{{ ucfirst($payment?->payment_status ?? 'pending') }}</td></tr>
                <tr><td>Room Price</td><td>{{ $money($booking->subtotal) }}</td></tr>
                @forelse ($booking->bookingAddons as $bookingAddon)
                    <tr>
                        <td>{{ $bookingAddon->addon?->name ?? 'Addon' }} x{{ $bookingAddon->qty }}</td>
                        <td>{{ $money($bookingAddon->subtotal) }}</td>
                    </tr>
                @empty
                    <tr><td>Add-ons</td><td>{{ $money(0) }}</td></tr>
                @endforelse
                <tr><td>Add-ons Total</td><td>{{ $money($addonsTotal) }}</td></tr>
                <tr><td>Admin Fee</td><td>{{ $money($booking->admin_fee) }}</td></tr>
                <tr class="total-row"><td>Total Paid</td><td>{{ $money($booking->total_price) }}</td></tr>
            </table>
        </div>

        <div class="footer">
            Show this receipt during check-in. Thank you for booking with Sleepio.
        </div>
    </div>
</div>
</body>
</html>
