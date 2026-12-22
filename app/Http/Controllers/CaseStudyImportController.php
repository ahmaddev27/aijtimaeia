<?php

namespace App\Http\Controllers;

use App\Enums\CaseImportType;
use App\Enums\Permission;
use App\Http\Requests\CaseStudies\PreviewCaseImportRequest;
use App\Http\Requests\CaseStudies\StoreCaseImportRequest;
use App\Services\CaseStudyImportService;
use App\Services\Export\Definitions\CaseStudyImportTemplateExport;
use App\Services\Export\ExportActor;
use App\Services\Export\ExportCriteria;
use App\Services\Export\ExportFormat;
use App\Services\Export\ExportManager;
use App\Services\Import\CaseStudies\ImportAllowedValues;
use App\Support\BusinessTime;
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
    public function create(Request $request, ImportAllowedValues $allowed): SymfonyResponse
    {
        $response = Inertia::render('case-studies/import', [
            'result' => $request->session()->get('import_result'),
            'types' => $this->types($request),
            'allowed' => $allowed->lists(ImportAllowedValues::CASE_STUDY_KEYS),
            'today' => BusinessTime::today()->toDateString(),
        ])->toResponse($request);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }

    /**
     * The types the user may import: «تم الصرف» is a disbursement, so it is offered only with the permission to confirm one.
     *
     * @return list<array{value: string, label: string}>
     */
    private function types(Request $request): array
    {
        $cases = $request->user()?->can(Permission::DisbursementsApprove->value) ? CaseImportType::cases() : [CaseImportType::Pending];

        return array_map(fn (CaseImportType $type): array => ['value' => $type->value, 'label' => $type->label()], $cases);
    }

    public function template(Request $request, ExportManager $exports, CaseStudyImportTemplateExport $definition): StreamedResponse
    {
        $prepared = $exports->prepare($definition, ExportFormat::Xlsx, new ExportCriteria, ExportActor::fromUser($request->user()));

        return response()->streamDownload($prepared->stream, $prepared->fileName, ['Content-Type' => $prepared->contentType, ...self::NO_STORE]);
    }

    public function preview(PreviewCaseImportRequest $request, CaseStudyImportService $service): JsonResponse
    {
        $corrections = $request->corrections();
        $exclusions = $request->exclusions();
        $checked = $service->preview($request->filePath(), $request->mode(), $corrections, $exclusions);

        $echo = ['corrected' => $corrections->cells(), 'excluded' => $exclusions->rows, 'file_sha256' => $checked['hash'], 'import_token' => $checked['token']];

        return response()->json([...$checked['plan']->toPreview(), ...$echo], 200, self::NO_STORE);
    }

    public function store(StoreCaseImportRequest $request, CaseStudyImportService $service): RedirectResponse
    {
        $result = $service->import($request->filePath(), $request->fileHash(), $request->choices(), $request->mode(), $request->importToken(), $request->corrections(), $request->exclusions());

        return redirect()->route('case-studies.import.create')->with('import_result', $result->toArray())->header('Cache-Control', 'no-store');
    }
}
