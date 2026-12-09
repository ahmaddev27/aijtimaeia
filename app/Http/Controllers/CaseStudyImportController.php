<?php

namespace App\Http\Controllers;

use App\Http\Requests\CaseStudies\PreviewCaseImportRequest;
use App\Http\Requests\CaseStudies\StoreCaseImportRequest;
use App\Services\CaseStudies\CaseStudySenderService;
use App\Services\CaseStudyImportService;
use App\Services\Export\Definitions\CaseStudyImportTemplateExport;
use App\Services\Export\ExportActor;
use App\Services\Export\ExportCriteria;
use App\Services\Export\ExportFormat;
use App\Services\Export\ExportManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The Excel import of case studies (issue #253): a page, the template, the check, and the import. Nothing of the file is kept. */
class CaseStudyImportController extends Controller
{
    private const NO_STORE = ['Cache-Control' => 'no-store'];

    /** The same page shows the result after an import: the counts and the number range come from the flash, never from the file. */
    public function create(Request $request, CaseStudySenderService $sender): SymfonyResponse
    {
        $response = Inertia::render('case-studies/import', [
            'committees' => $sender->committeeOptions(),
            'result' => $request->session()->get('import_result'),
        ])->toResponse($request);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }

    public function template(Request $request, ExportManager $exports, CaseStudyImportTemplateExport $definition): StreamedResponse
    {
        $prepared = $exports->prepare($definition, ExportFormat::Xlsx, new ExportCriteria, ExportActor::fromUser($request->user()));

        return response()->streamDownload($prepared->stream, $prepared->fileName, ['Content-Type' => $prepared->contentType, ...self::NO_STORE]);
    }

    public function preview(PreviewCaseImportRequest $request, CaseStudyImportService $service): JsonResponse
    {
        $checked = $service->preview($request->filePath());

        return response()->json([...$checked['plan']->toPreview(), 'file_sha256' => $checked['hash']], 200, self::NO_STORE);
    }

    public function store(StoreCaseImportRequest $request, CaseStudyImportService $service): RedirectResponse
    {
        $result = $service->import($request->filePath(), $request->fileHash(), $request->sender(), $request->choices());

        return redirect()->route('case-studies.import.create')->with('import_result', $result->toArray())->header('Cache-Control', 'no-store');
    }
}
