<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Http\Requests\SavedLists\UploadSavedListRequest;
use App\Services\SheetCheck\SheetFile;
use App\Services\StructureCheck\StructureCheckPresenter;
use App\Services\StructureCheckService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * «فحص الكشوفات على الهيكل»: the page, the check of an uploaded sheet and its report. Nothing of the file is kept.
 * The upload is that of a saved list: both read the same columns.
 */
class StructureCheckController extends Controller
{
    private const NO_STORE = ['Cache-Control' => 'no-store'];

    public function index(Request $request): SymfonyResponse
    {
        $response = Inertia::render('structure-check/index', [
            'canExport' => (bool) $request->user()?->can(Permission::PersonsExport->value),
            'maxBytes' => SheetFile::MAX_KILOBYTES * 1024,
            'maxRows' => SheetFile::MAX_PEOPLE,
        ])->toResponse($request);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }

    public function check(UploadSavedListRequest $request, StructureCheckService $service, StructureCheckPresenter $presenter): JsonResponse
    {
        $result = $service->check($request->filePath(), $request->options(), $request->user());

        return response()->json($presenter->present($result), 200, self::NO_STORE);
    }

    public function export(UploadSavedListRequest $request, StructureCheckService $service): StreamedResponse
    {
        $prepared = $service->export($request->filePath(), $request->options(), $request->user());

        return response()->streamDownload($prepared->stream, $prepared->fileName, ['Content-Type' => $prepared->contentType, ...self::NO_STORE]);
    }
}
