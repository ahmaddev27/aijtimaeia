<?php

namespace App\Http\Controllers\Governorate;

use App\Http\Controllers\Concerns\StreamsGovernorateLetterPdf;
use App\Http\Controllers\Controller;
use App\Services\Governorate\GovernorateLetterPageService;
use App\Services\Governorate\GovernorateLetterPrinter;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LetterPdfController extends Controller
{
    use StreamsGovernorateLetterPdf;

    /** The letter must be the account's own governorate's: another one is 404. */
    public function __invoke(Request $request, GovernorateLetterPageService $pages, GovernorateLetterPrinter $printer, int $letter): StreamedResponse
    {
        return $this->streamLetterPdf($printer, $request->user(), $pages->find($request->user(), $letter));
    }
}
