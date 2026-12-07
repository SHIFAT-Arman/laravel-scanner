<?php

namespace App\Http\Controllers;

use App\Models\Attendee;
use Spatie\LaravelPdf\Facades\Pdf;

class AttendeeReceiptPdfController extends Controller
{
    public function __invoke(Attendee $attendee): mixed
    {
        // Use the 64px PDF-safe mark instead of the 4500px source artwork.
        $logoPath = public_path('favicon.png');
        $logoDataUri = is_file($logoPath)
            ? 'data:image/png;base64,'.base64_encode((string) file_get_contents($logoPath))
            : null;

        return Pdf::view('pdfs.attendee-receipt', [
            'attendee' => $attendee,
            'logoDataUri' => $logoDataUri,
        ])
            ->format('a4')
            ->name("attendee-receipt-{$attendee->uuid}.pdf");
    }
}
