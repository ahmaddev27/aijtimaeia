<?php

namespace App\Http\Controllers;

use App\Http\Requests\ExternalCases\ExportExternalCasesRequest;
use App\Services\ExternalCases\ExternalCaseListExportService;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExternalCaseExportController extends Controller
{
    /** Real personal data: streamed through the export manager, never stored, never cached. */
    public function __invoke(ExportExternalCasesRequest $request, ExternalCaseListExportService $exports): StreamedResponse
    {
        $prepared = $exports->excel($request->filters(), $request->user());

        return response()->streamDownload(
            $prepared->stream,
            $prepared->fileName,
            ['Content-Type' => $prepared->contentType, 'Cache-Control' => 'no-store'],
        );
    }
}
