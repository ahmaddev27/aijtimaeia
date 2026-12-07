<?php

namespace App\Http\Controllers;

use App\Enums\Currency;
use App\Enums\ExternalCaseStatus;
use App\Enums\HousingType;
use App\Http\Requests\ExternalCases\DestroyExternalCaseRequest;
use App\Http\Requests\ExternalCases\EditExternalCaseRequest;
use App\Http\Requests\ExternalCases\ExternalCaseIndexRequest;
use App\Http\Requests\ExternalCases\ShowExternalCaseRequest;
use App\Http\Requests\ExternalCases\UpdateExternalCaseRequest;
use App\Models\ExternalCase;
use App\Services\ExternalCases\ExternalCaseListService;
use App\Services\ExternalCases\ExternalCasePageService;
use App\Services\ExternalCases\ExternalCaseService;
use App\Support\GovernorateAccess;
use App\Support\OutgoingNumber;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class ExternalCaseController extends Controller
{
    public function index(ExternalCaseIndexRequest $request, ExternalCaseListService $list): Response
    {
        $user = $request->user();

        return Inertia::render('external-cases/index', [
            'cases' => $list->page($request->filters(), $user, $request->perPage()),
            'filters' => $request->filters()->used(),
            'options' => $list->options($user),
            'can' => [
                'create' => $user->can('create', ExternalCase::class),
                'all_governorates' => GovernorateAccess::seesAll($user),
            ],
        ]);
    }

    public function show(ShowExternalCaseRequest $request, ExternalCasePageService $pages): Response
    {
        return Inertia::render('external-cases/show', [
            ...$pages->show($request->externalCase(), $request->user()),
            'can' => [
                'update' => $request->canUpdate(),
                'delete' => $request->canDelete(),
                'print' => $request->canPrint(),
            ],
            'status' => $request->session()->get('status'),
        ]);
    }

    /** Only a pending request opens for editing; the policy refuses everyone but the super admin, who is sent back with the reason. */
    public function edit(EditExternalCaseRequest $request): Response|RedirectResponse
    {
        $case = $request->externalCase();

        if ($case->status !== ExternalCaseStatus::PendingGovernorate) {
            return to_route('external-cases.show', $case->getKey())->with('status', __('external_cases.errors.not_pending_update'));
        }

        return Inertia::render('external-cases/edit', [
            'case' => [
                'id' => $case->id,
                'number' => (new OutgoingNumber($case->outgoing_number, $case->outgoing_year))->display(),
                'person_name' => data_get($case->person_snapshot, 'full_name'),
                'values' => $this->values($case),
            ],
            'options' => [
                'housing_types' => array_map(fn (HousingType $t): array => ['value' => $t->value, 'label' => $t->label()], HousingType::cases()),
                'currencies' => array_map(fn (Currency $c): array => ['value' => $c->value, 'label' => $c->label()], Currency::cases()),
            ],
        ]);
    }

    public function update(UpdateExternalCaseRequest $request, ExternalCaseService $service): RedirectResponse
    {
        $case = $request->externalCase();
        $service->update($case->id, $request->fields(), $request->user());

        return to_route('external-cases.show', $case->id)->with('status', __('external_cases.updated'));
    }

    public function destroy(DestroyExternalCaseRequest $request, ExternalCaseService $service): RedirectResponse
    {
        $service->delete($request->externalCase()->id);

        return to_route('external-cases.index')->with('status', __('external_cases.deleted'));
    }

    /** @return array<string, string> */
    private function values(ExternalCase $case): array
    {
        return [
            'family_size' => (string) $case->family_size,
            'housing_type' => $case->housing_type->value,
            'housing_condition' => $case->housing_condition ?? '',
            'rent_amount' => $case->rent_amount ?? '',
            'rent_currency' => $case->rent_currency?->value ?? '',
            'case_description' => $case->case_description,
            'amount' => $case->amount ?? '',
            'currency' => $case->currency?->value ?? '',
        ];
    }
}
