<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Http\Requests\SheetCheck\CheckSheetRequest;
use App\Services\SheetCheck\SheetCheckPresenter;
use App\Services\SheetCheck\SheetFile;
use App\Services\SheetCheckService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** «فحص الكشوفات»: the page, the check of an uploaded list, and its result as a workbook. Nothing of the file is kept. */
class SheetCheckController extends Controller
{
    private const NO_STORE = ['Cache-Control' => 'no-store'];

    public function index(Request $request): SymfonyResponse
    {
        $response = Inertia::render('sheet-check/index', [
            'canExport' => (bool) $request->user()?->can(Permission::CaseStudiesExport->value),
            'maxBytes' => SheetFile::MAX_KILOBYTES * 1024,
            'maxRows' => SheetFile::MAX_PEOPLE,
        ])->toResponse($request);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }

    public function check(CheckSheetRequest $request, SheetCheckService $service, SheetCheckPresenter $presenter): JsonResponse
    {
        $result = $service->check($request->filePath(), $request->options(), $request->user());

        return response()->json($presenter->present($result), 200, self::NO_STORE);
    }

    public function export(CheckSheetRequest $request, SheetCheckService $service): StreamedResponse
    {
        $prepared = $service->export($request->filePath(), $request->options(), $request->user());

        return response()->streamDownload($prepared->stream, $prepared->fileName, ['Content-Type' => $prepared->contentType, ...self::NO_STORE]);
    }
}
