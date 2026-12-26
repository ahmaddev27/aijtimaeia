<?php

namespace App\Http\Controllers;

use App\Http\Requests\Correspondences\CorrespondenceCandidatesRequest;
use App\Http\Requests\Correspondences\EditCorrespondenceRequest;
use App\Http\Requests\Correspondences\ListCorrespondencesRequest;
use App\Http\Requests\Correspondences\StoreCorrespondenceRequest;
use App\Http\Requests\Correspondences\UpdateCorrespondenceRequest;
use App\Services\Correspondences\CorrespondenceEditService;
use App\Services\Correspondences\CorrespondenceFormService;
use App\Services\Correspondences\CorrespondencePageService;
use App\Services\Correspondences\CorrespondenceService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class CorrespondenceController extends Controller
{
    public function index(ListCorrespondencesRequest $request, CorrespondencePageService $pages, CorrespondenceService $service): Response
    {
        return Inertia::render('correspondences/index', [
            'correspondences' => $pages->list($request->user()),
            'can' => ['create' => $request->canCreate()],
            'recipient_set' => $service->isRecipientSet(),
        ]);
    }

    public function create(CorrespondenceCandidatesRequest $request, CorrespondencePageService $pages, CorrespondenceService $service): Response
    {
        $governorateId = $request->governorateId();
        $currency = $request->currency();

        return Inertia::render('correspondences/create', [
            'recipient_set' => $service->isRecipientSet(),
            'min_group' => CorrespondenceService::MIN_GROUP_STUDIES,
            'options' => $pages->options(),
            'filters' => ['governorate_id' => $governorateId, 'currency' => $currency?->value, 'q' => $request->search() ?? ''],
            'candidates' => $currency !== null
                ? $pages->candidates($governorateId, $currency, $request->search())
                : null,
        ]);
    }

    public function store(StoreCorrespondenceRequest $request, CorrespondenceService $service): RedirectResponse
    {
        $letter = $service->create($request->newCorrespondence(), $request->user());

        return to_route('correspondences.edit', $letter->getKey())
            ->with('status', __('correspondences.created', ['number' => $letter->outgoing_number.'/'.$letter->outgoing_year]));
    }

    public function edit(EditCorrespondenceRequest $request, CorrespondenceFormService $form): Response
    {
        return Inertia::render('correspondences/edit', [
            ...$form->page($request->correspondenceId(), $request->user()),
            'back' => $request->back(),
            'can' => ['print' => $request->canPrint()],
        ]);
    }

    public function update(UpdateCorrespondenceRequest $request, CorrespondenceEditService $service): RedirectResponse
    {
        $letter = $service->save($request->correspondenceId(), $request->edited(), $request->user());

        return to_route('correspondences.edit', $letter->getKey())
            ->with('status', __('correspondences.updated', ['number' => $letter->outgoing_number.'/'.$letter->outgoing_year]));
    }
}
