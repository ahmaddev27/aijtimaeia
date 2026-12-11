<?php

namespace App\Http\Controllers;

use App\Http\Requests\Correspondences\CorrespondenceCandidatesRequest;
use App\Http\Requests\Correspondences\ListCorrespondencesRequest;
use App\Http\Requests\Correspondences\StoreCorrespondenceRequest;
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
            'correspondences' => $pages->list(),
            'can' => ['create' => $request->canCreate()],
            'recipient_set' => $service->isRecipientSet(),
            'status' => $request->session()->get('status'),
            // The id of a letter that was just created: the page downloads its PDF once.
            'print' => $request->session()->get('print'),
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
            'candidates' => $governorateId !== null && $currency !== null
                ? $pages->candidates($governorateId, $currency, $request->search())
                : null,
        ]);
    }

    public function store(StoreCorrespondenceRequest $request, CorrespondenceService $service): RedirectResponse
    {
        $letter = $service->create($request->newCorrespondence(), $request->user());

        $redirect = $request->returnsToCaller()
            ? redirect()->to($request->callerUrl(route('correspondences.index')))
            : to_route('correspondences.index');

        return $redirect
            ->with('status', __('correspondences.created', ['number' => $letter->outgoing_number.'/'.$letter->outgoing_year]))
            ->with('print', $letter->getKey());
    }
}
