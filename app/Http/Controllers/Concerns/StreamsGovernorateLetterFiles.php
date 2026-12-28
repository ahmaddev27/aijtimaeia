<?php

namespace App\Http\Controllers\Concerns;

use App\Models\GovernorateLetter;
use App\Models\User;
use App\Services\Governorate\GovernorateLetterPrinter;
use App\Services\Word\WordPackageBuilder;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The one way a letter file leaves the application: built in memory, streamed and never stored or cached. */
trait StreamsGovernorateLetterFiles
{
    protected function streamLetterPdf(GovernorateLetterPrinter $printer, User $user, GovernorateLetter $letter): StreamedResponse
    {
        return $this->streamLetterFile($printer->pdf($user, $letter), GovernorateLetterPrinter::fileStem($letter).'.pdf', 'application/pdf', 'inline');
    }

    protected function streamLetterWord(GovernorateLetterPrinter $printer, User $user, GovernorateLetter $letter): StreamedResponse
    {
        return $this->streamLetterFile($printer->word($user, $letter), GovernorateLetterPrinter::fileStem($letter).'.docx', WordPackageBuilder::CONTENT_TYPE, 'attachment');
    }

    private function streamLetterFile(string $file, string $name, string $type, string $disposition): StreamedResponse
    {
        return response()->streamDownload(
            static function () use ($file): void {
                echo $file;
            },
            $name,
            ['Content-Type' => $type, 'Cache-Control' => 'private, no-store'],
            $disposition,
        );
    }
}
