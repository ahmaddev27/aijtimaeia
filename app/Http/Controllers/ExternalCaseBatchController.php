<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Http\Requests\ExternalCases\ExternalCaseBatchCandidatesRequest;
use App\Http\Requests\ExternalCases\ExternalCaseBatchIndexRequest;
use App\Http\Requests\ExternalCases\StoreExternalCaseBatchRequest;
use App\Http\Requests\ExternalCases\ViewExternalCaseBatchRequest;
use App\Services\ExternalCases\ExternalCaseBatchPageService;
use App\Services\ExternalCases\ExternalCaseBatchService;
use App\Support\GovernorateAccess;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class ExternalCaseBatchController extends Controller
{
    public function index(ExternalCaseBatchIndexRequest $request, ExternalCaseBatchPageService $pages): Response
    {
        $user = $request->user();

        return Inertia::render('external-cases/batches/index', [
            'batches' => $pages->list($request->filters(), $user, $request->perPage()),
            'filters' => $request->filters()->used(),
            'options' => $pages->options($user),
            'can' => ['create' => $request->canCreate(), 'all_governorates' => GovernorateAccess::seesAll($user, Permission::ExternalCasesAllGovernorates)],
            'status' => $request->session()->get('status'),
        ]);
    }

    public function create(ExternalCaseBatchCandidatesRequest $request, ExternalCaseBatchPageService $pages): Response
    {
        return Inertia::render('external-cases/batches/create', [
            'candidates' => $pages->candidates($request->user(), $request->governorateId(), $request->perPage()),
            'governorates' => $pages->batchGovernorates($request->user()),
        ]);
    }

    public function store(StoreExternalCaseBatchRequest $request, ExternalCaseBatchService $service): RedirectResponse
    {
        $batch = $service->create($request->caseIds(), $request->user(), $request->governorateId());

        return to_route('external-case-batches.show', $batch->id)
            ->with('status', __('external_cases.batch.created', ['number' => $batch->batch_number.'/'.$batch->batch_year]));
    }

    public function show(ViewExternalCaseBatchRequest $request, ExternalCaseBatchPageService $pages): Response
    {
        $batch = $request->batch();
        $user = $request->user();

        return Inertia::render('external-cases/batches/show', [
            ...$pages->show($batch),
            'can' => ['print' => $user->can('print', $batch), 'export' => $user->can('export', $batch)],
            'status' => $request->session()->get('status'),
        ]);
    }
}
