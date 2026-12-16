<?php

namespace App\Http\Controllers;

use App\Http\Requests\ExternalCases\DisburseExternalCaseRequest;
use App\Http\Requests\ExternalCases\RejectExternalCaseRequest;
use App\Http\Requests\ExternalCases\RevertExternalCaseRequest;
use App\Http\Requests\ExternalCases\ShowExternalDisbursementRequest;
use App\Services\ExternalCases\ExternalCaseDisbursementService;
use App\Services\ExternalCases\ExternalDisbursementCardService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/** The committee's decision on a humanitarian case, from the approval screen: the card, disburse, reject and the admin revert. */
class ExternalDisbursementController extends Controller
{
    public function __construct(
        private readonly ExternalCaseDisbursementService $disbursements,
        private readonly ExternalDisbursementCardService $cards,
    ) {}

    public function show(ShowExternalDisbursementRequest $request): Response
    {
        $card = $this->cards->forId($request->externalCase()->id, $request->user()) ?? abort(404);

        return Inertia::render('disbursements/card', ['card' => $card, 'notice' => $request->session()->get('status')]);
    }

    public function approve(DisburseExternalCaseRequest $request): RedirectResponse
    {
        $case = $request->externalCase();
        $this->disbursements->disburse($case->id, $request->user(), $request->budgetFundId(), $request->budgetGovernorateId());

        return $this->back($case->id, 'approved');
    }

    public function reject(RejectExternalCaseRequest $request): RedirectResponse
    {
        $case = $request->externalCase();
        $this->disbursements->reject($case->id, $request->user(), $request->reason());

        return $this->back($case->id, 'rejected');
    }

    public function revert(RevertExternalCaseRequest $request): RedirectResponse
    {
        $case = $request->externalCase();
        $this->disbursements->revert($case->id, $request->user(), $request->reason());

        return $this->back($case->id, 'reverted');
    }

    private function back(int $id, string $done): RedirectResponse
    {
        return to_route('external-disbursements.show', $id)->with('status', __('external_cases.disbursement.done.'.$done));
    }
}
