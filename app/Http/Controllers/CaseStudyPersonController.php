<?php

namespace App\Http\Controllers;

use App\Http\Requests\CaseStudies\ReplaceStudyPersonRequest;
use App\Http\Requests\CaseStudies\SearchStudyPersonRequest;
use App\Services\CaseStudies\StudyPersonReplacementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

class CaseStudyPersonController extends Controller
{
    public function search(SearchStudyPersonRequest $request, StudyPersonReplacementService $replacement, int $caseStudy): JsonResponse
    {
        return response()->json(['names' => $replacement->candidates($caseStudy, (string) $request->validated('name'))]);
    }

    public function update(ReplaceStudyPersonRequest $request, StudyPersonReplacementService $replacement, int $caseStudy): RedirectResponse
    {
        $letter = $replacement->replace(
            $caseStudy,
            (int) $request->validated('person_id'),
            (int) $request->validated('seen_person_id'),
            $request->user() ?? abort(401),
        );

        return to_route('case-studies.edit', $caseStudy)->with('status', $letter === null
            ? __('case_study_person.saved')
            : __('case_study_person.saved_letter', ['letter' => $letter]));
    }
}
