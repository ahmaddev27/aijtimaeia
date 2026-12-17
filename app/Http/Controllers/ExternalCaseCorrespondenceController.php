<?php

namespace App\Http\Controllers;

use App\Http\Requests\ExternalCases\StoreExternalCaseCorrespondenceRequest;
use App\Services\Correspondences\ExternalCaseCorrespondenceService;
use Illuminate\Http\RedirectResponse;

class ExternalCaseCorrespondenceController extends Controller
{
    /** Makes the case's letter and lands where the user asked from, which then downloads its PDF once. */
    public function store(StoreExternalCaseCorrespondenceRequest $request, ExternalCaseCorrespondenceService $service): RedirectResponse
    {
        $letter = $service->create($request->externalCase()->id, $request->user());

        return redirect()->to($request->callerUrl())
            ->with('status', __('correspondences.created', ['number' => $letter->outgoing_number.'/'.$letter->outgoing_year]))
            ->with('print', $letter->getKey());
    }
}
