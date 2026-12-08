<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\StreamsGovernorateLetterPdf;
use App\Services\Governorate\GovernorateLetterPrinter;
use App\Services\Governorate\IncomingLetterPageService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class IncomingLetterPdfController extends Controller
{
    use StreamsGovernorateLetterPdf;

    public function __invoke(Request $request, IncomingLetterPageService $pages, GovernorateLetterPrinter $printer, int $letter): StreamedResponse
    {
        return $this->streamLetterPdf($printer, $request->user(), $pages->find($letter));
    }
}
