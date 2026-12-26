<?php

namespace App\Http\Controllers;

use App\Http\Requests\ExternalCases\StoreExternalCaseCorrespondenceRequest;
use App\Services\Correspondences\ExternalCaseCorrespondenceService;
use Illuminate\Http\RedirectResponse;

class ExternalCaseCorrespondenceController extends Controller
{
    /** Makes the case's letter and lands on its page, where it is checked and printed. */
    public function store(StoreExternalCaseCorrespondenceRequest $request, ExternalCaseCorrespondenceService $service): RedirectResponse
    {
        $letter = $service->create($request->externalCase()->id, $request->user());

        return to_route('correspondences.edit', $letter->getKey())
            ->with('status', __('correspondences.created', ['number' => $letter->outgoing_number.'/'.$letter->outgoing_year]));
    }
}
