<!DOCTYPE html>
<html>
<head>
    <title>Booking Receipt</title>
</head>
<body>

    <h1>Booking Receipt</h1>

    <p>Booking Code: {{ $booking->booking_code }}</p>

    <p>Check In: {{ $booking->check_in }}</p>

    <p>Check Out: {{ $booking->check_out }}</p>

    <p>Total Night: {{ $booking->total_night }}</p>

    <p>Total Price: Rp {{ number_format($booking->total_price) }}</p>

</body>
</html>
