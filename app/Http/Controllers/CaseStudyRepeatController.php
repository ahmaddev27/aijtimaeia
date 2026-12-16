<?php

namespace App\Http\Controllers;

use App\Http\Requests\Disbursements\RepeatCaseStudyRequest;
use App\Services\CaseStudies\CaseStudyRepeatService;
use App\Support\OutgoingNumber;
use Illuminate\Http\RedirectResponse;

/** «صرف جديد»: saves and disburses a copy of a disbursed study, then opens the new study's page. */
class CaseStudyRepeatController extends Controller
{
    public function store(RepeatCaseStudyRequest $request, CaseStudyRepeatService $service, int $caseStudy): RedirectResponse
    {
        $copy = $service->repeat($caseStudy, $request->user(), $request->amount(), $request->currency(), $request->budgetFundId(), $request->budgetGovernorateId(), $request->seenDisbursements());
        $number = (new OutgoingNumber($copy->outgoing_number, $copy->outgoing_year))->display();

        return to_route('case-studies.show', $copy->getKey())->with('status', __('case_study_create.repeat.saved', ['number' => $number]));
    }
}
