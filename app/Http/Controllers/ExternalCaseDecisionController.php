<?php

namespace App\Http\Controllers;

use App\Enums\ExternalCaseStatus;
use App\Http\Requests\ExternalCases\ReviewExternalCaseRequest;
use App\Services\ExternalCases\ExternalCaseDecisionService;
use Illuminate\Http\RedirectResponse;

class ExternalCaseDecisionController extends Controller
{
    /** The governorate's decision: approve, or decline with a reason. Locked once the request is in a batch. */
    public function __invoke(ReviewExternalCaseRequest $request, ExternalCaseDecisionService $service): RedirectResponse
    {
        $case = $request->externalCase();
        $decision = $request->decision();
        $service->decide($case->id, $decision, $request->note(), $request->user());

        return to_route('external-cases.show', $case->id)->with('status', __(
            $decision === ExternalCaseStatus::GovernorateApproved ? 'external_cases.decision.saved_approved' : 'external_cases.decision.saved_declined',
        ));
    }
}
