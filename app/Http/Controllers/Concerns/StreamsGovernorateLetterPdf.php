<?php

namespace App\Http\Controllers\Concerns;

use App\Models\GovernorateLetter;
use App\Models\User;
use App\Services\Governorate\GovernorateLetterPrinter;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The one way a letter PDF leaves the application: built in memory, streamed inline and never stored or cached. */
trait StreamsGovernorateLetterPdf
{
    protected function streamLetterPdf(GovernorateLetterPrinter $printer, User $user, GovernorateLetter $letter): StreamedResponse
    {
        $pdf = $printer->pdf($user, $letter);

        return response()->streamDownload(
            static function () use ($pdf): void {
                echo $pdf;
            },
            GovernorateLetterPrinter::fileStem($letter).'.pdf',
            ['Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store'],
            'inline',
        );
    }
}
