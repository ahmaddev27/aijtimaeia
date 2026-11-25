<?php

namespace App\Http\Controllers;

use App\Http\Requests\Disbursements\ApproveCaseStudyRequest;
use App\Http\Requests\Disbursements\FindByNumberRequest;
use App\Http\Requests\Disbursements\RejectCaseStudyRequest;
use App\Http\Requests\Disbursements\RevertCaseStudyRequest;
use App\Services\Disbursements\DisbursementCardService;
use App\Services\DisbursementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Finds a study by its outgoing number and approves, rejects or reverts it. */
class DisbursementController extends Controller
{
    public function __construct(
        private readonly DisbursementService $disbursements,
        private readonly DisbursementCardService $cards,
    ) {}

    public function index(FindByNumberRequest $request): Response
    {
        $number = (string) $request->validated('number', '');
        $study = $number === '' ? null : $this->disbursements->findByOutgoingNumber($number);

        return Inertia::render('disbursements/index', [
            'number' => $number,
            'searched' => $number !== '',
            'card' => $study === null ? null : $this->cards->build($study, $request->user()),
        ]);
    }

    public function show(Request $request, int $caseStudy): Response
    {
        $study = $this->disbursements->find($caseStudy) ?? abort(404);

        return Inertia::render('disbursements/card', [
            'card' => $this->cards->build($study, $request->user()),
            'notice' => $request->session()->get('status'),
        ]);
    }

    public function approve(ApproveCaseStudyRequest $request, int $caseStudy): RedirectResponse
    {
        $this->disbursements->approve($caseStudy, $request->user());

        return $this->back($caseStudy, 'approved');
    }

    public function reject(RejectCaseStudyRequest $request, int $caseStudy): RedirectResponse
    {
        $this->disbursements->reject($caseStudy, $request->user(), $request->validated('reason'));

        return $this->back($caseStudy, 'rejected');
    }

    public function revert(RevertCaseStudyRequest $request, int $caseStudy): RedirectResponse
    {
        $this->disbursements->revert($caseStudy, $request->user(), $request->validated('reason'));

        return $this->back($caseStudy, 'reverted');
    }

    private function back(int $caseStudy, string $done): RedirectResponse
    {
        return to_route('disbursements.show', $caseStudy)->with('status', __('disbursements.done.'.$done));
    }
}
