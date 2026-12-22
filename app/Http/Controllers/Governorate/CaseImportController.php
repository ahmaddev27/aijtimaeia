<?php

namespace App\Http\Controllers\Governorate;

use App\Http\Controllers\Controller;
use App\Http\Requests\Governorate\PreviewGovernorateCaseImportRequest;
use App\Http\Requests\Governorate\StoreGovernorateCaseImportRequest;
use App\Services\Export\Definitions\GovernorateCaseImportTemplateExport;
use App\Services\Export\ExportActor;
use App\Services\Export\ExportCriteria;
use App\Services\Export\ExportFormat;
use App\Services\Export\ExportManager;
use App\Services\Governorate\Cases\GovernorateCaseImportService;
use App\Services\Governorate\Cases\GovernorateCasePageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The governorate's Excel import of its own cases (#263): a page, the template, the check, and the import. Nothing of the file is kept. */
class CaseImportController extends Controller
{
    private const NO_STORE = ['Cache-Control' => 'no-store'];

    /** The same page shows the result after an import: the count comes from the flash, never from the file. */
    public function create(Request $request, GovernorateCasePageService $pages): SymfonyResponse
    {
        $response = Inertia::render('governorate/cases/import', [
            ...$pages->importLimits(),
            'result' => $request->session()->get('import_result'),
        ])->toResponse($request);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }

    public function template(Request $request, ExportManager $exports, GovernorateCaseImportTemplateExport $definition): StreamedResponse
    {
        $prepared = $exports->prepare($definition, ExportFormat::Xlsx, new ExportCriteria, ExportActor::fromUser($request->user()));

        return response()->streamDownload($prepared->stream, $prepared->fileName, ['Content-Type' => $prepared->contentType, ...self::NO_STORE]);
    }

    public function preview(PreviewGovernorateCaseImportRequest $request, GovernorateCaseImportService $service): JsonResponse
    {
        $corrections = $request->corrections();
        $exclusions = $request->exclusions();
        $checked = $service->preview($request->user(), $request->filePath(), $corrections, $exclusions);

        $echo = ['corrected' => $corrections->cells(), 'excluded' => $exclusions->rows, 'file_sha256' => $checked['hash']];

        return response()->json([...$checked['plan']->toPreview(), ...$echo], 200, self::NO_STORE);
    }

    public function store(StoreGovernorateCaseImportRequest $request, GovernorateCaseImportService $service): RedirectResponse
    {
        $result = $service->import($request->user(), $request->filePath(), $request->fileHash(), $request->choices(), $request->corrections(), $request->exclusions());

        return to_route('governorate.cases.import.create')->with('import_result', $result)->header('Cache-Control', 'no-store');
    }
}
