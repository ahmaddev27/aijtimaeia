<?php

namespace App\Http\Controllers;

use App\Http\Requests\Exports\DownloadExportRequest;
use App\Services\Export\ExportManager;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExportController extends Controller
{
    /** The unified download: any registered table, as Excel or PDF, streamed and never stored. */
    public function download(DownloadExportRequest $request, ExportManager $exports): StreamedResponse
    {
        $prepared = $exports->download($request->type(), $request->exportFormat(), $request->filters(), $request->user());

        return response()->streamDownload(
            $prepared->stream,
            $prepared->fileName,
            ['Content-Type' => $prepared->contentType, 'Cache-Control' => 'no-store'],
        );
    }
}
