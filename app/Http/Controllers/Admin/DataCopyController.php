<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\DataCopy\DataCopyService;
use App\Services\Export\PreparedExport;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DataCopyController extends Controller
{
    public function __construct(private readonly DataCopyService $copies) {}

    public function index(): Response
    {
        return Inertia::render('admin/data-copy/index');
    }

    public function excel(Request $request): StreamedResponse
    {
        return $this->download($this->copies->excel($request->user()));
    }

    public function sql(Request $request): StreamedResponse
    {
        return $this->download($this->copies->sql($request->user()));
    }

    /** Real personal data: never cached, by the browser or a proxy. */
    private function download(PreparedExport $prepared): StreamedResponse
    {
        return response()->streamDownload(
            $prepared->stream,
            $prepared->fileName,
            ['Content-Type' => $prepared->contentType, 'Cache-Control' => 'no-store'],
        );
    }
}
