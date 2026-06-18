<?php

namespace App\Services;

use App\Models\Booking;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;

class ReceiptPdfService
{
    public function generateForBooking(Booking $booking): string
    {
        $booking->loadMissing([
            'user',
            'room.hotel',
            'room.roomType',
            'bookingAddons.addon',
            'payment',
        ]);

        $path = $booking->pdf_receipt ?: "receipts/{$booking->booking_code}.pdf";

        $pdf = Pdf::loadView('pdf.receipt', [
            'booking' => $booking,
        ])->setPaper('a4', 'portrait');

        Storage::disk('public')->put($path, $pdf->output());

        if ($booking->pdf_receipt !== $path) {
            $booking->forceFill(['pdf_receipt' => $path])->save();
        }

        return $path;
    }

    public function responseForBooking(Booking $booking)
    {
        $path = $this->generateForBooking($booking);
        $filename = 'sleepio_receipt_'.$booking->booking_code.'.pdf';

        return response(Storage::disk('public')->get($path), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$filename.'"',
        ]);
    }
}
