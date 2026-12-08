<?php

namespace App\Http\Controllers;

use App\Http\Requests\ExternalCases\ExportExternalCaseBatchRequest;
use App\Services\ExternalCases\ExternalCaseBatchExportService;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExternalCaseBatchExcelController extends Controller
{
    /** Real personal data: streamed through the export manager, never stored, never cached. */
    public function __invoke(ExportExternalCaseBatchRequest $request, ExternalCaseBatchExportService $exports): StreamedResponse
    {
        $prepared = $exports->excel($request->batch(), $request->user());

        return response()->streamDownload(
            $prepared->stream,
            $prepared->fileName,
            ['Content-Type' => $prepared->contentType, 'Cache-Control' => 'no-store'],
        );
    }
}
