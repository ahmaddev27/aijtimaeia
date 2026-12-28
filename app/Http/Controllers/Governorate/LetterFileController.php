<?php

namespace App\Http\Controllers\Governorate;

use App\Http\Controllers\Concerns\StreamsGovernorateLetterFiles;
use App\Http\Controllers\Controller;
use App\Services\Governorate\GovernorateLetterPageService;
use App\Services\Governorate\GovernorateLetterPrinter;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The letter must be the account's own governorate's: another one is 404. */
class LetterFileController extends Controller
{
    use StreamsGovernorateLetterFiles;

    public function __construct(
        private readonly GovernorateLetterPageService $pages,
        private readonly GovernorateLetterPrinter $printer,
    ) {}

    public function pdf(Request $request, int $letter): StreamedResponse
    {
        return $this->streamLetterPdf($this->printer, $request->user(), $this->pages->find($request->user(), $letter));
    }

    public function word(Request $request, int $letter): StreamedResponse
    {
        return $this->streamLetterWord($this->printer, $request->user(), $this->pages->find($request->user(), $letter));
    }
}
