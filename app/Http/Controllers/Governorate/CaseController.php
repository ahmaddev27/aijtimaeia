<?php

namespace App\Http\Controllers\Governorate;

use App\Http\Controllers\Controller;
use App\Http\Requests\Governorate\LookupGovernorateCaseRequest;
use App\Http\Requests\Governorate\StoreGovernorateCaseRequest;
use App\Services\Governorate\Cases\GovernorateCaseLookupService;
use App\Services\Governorate\Cases\GovernorateCasePageService;
use App\Services\Governorate\Cases\GovernorateCaseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The governorate adds a case itself by national id (#263): the form, the registry lookup, and the save (accepted at once). */
class CaseController extends Controller
{
    public function create(Request $request, GovernorateCasePageService $pages): Response
    {
        return Inertia::render('governorate/cases/create', $pages->formOptions());
    }

    public function lookup(LookupGovernorateCaseRequest $request, GovernorateCaseLookupService $lookup): JsonResponse
    {
        return response()->json($lookup->find($request->user(), $request->nationalId()), 200, ['Cache-Control' => 'no-store']);
    }

    public function store(StoreGovernorateCaseRequest $request, GovernorateCaseService $cases): RedirectResponse
    {
        $added = $cases->add($request->user(), $request->caseInput());

        return to_route('governorate.member-requests.show', $added->id)->with('status', __('governorate_cases.flash.added'));
    }
}
