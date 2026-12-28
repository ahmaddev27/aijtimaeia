<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\StreamsGovernorateLetterFiles;
use App\Services\Governorate\GovernorateLetterPrinter;
use App\Services\Governorate\IncomingLetterPageService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class IncomingLetterFileController extends Controller
{
    use StreamsGovernorateLetterFiles;

    public function __construct(
        private readonly IncomingLetterPageService $pages,
        private readonly GovernorateLetterPrinter $printer,
    ) {}

    public function pdf(Request $request, int $letter): StreamedResponse
    {
        return $this->streamLetterPdf($this->printer, $request->user(), $this->pages->find($letter));
    }

    public function word(Request $request, int $letter): StreamedResponse
    {
        return $this->streamLetterWord($this->printer, $request->user(), $this->pages->find($letter));
    }
}
