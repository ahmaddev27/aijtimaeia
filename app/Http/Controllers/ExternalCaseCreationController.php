<?php

namespace App\Http\Controllers;

use App\Enums\Currency;
use App\Enums\Gender;
use App\Enums\HousingType;
use App\Enums\MaritalStatus;
use App\Enums\Permission;
use App\Http\Requests\ExternalCases\LookupExternalPersonRequest;
use App\Http\Requests\ExternalCases\StoreExternalCaseRequest;
use App\Services\ExternalCases\ExternalCaseService;
use App\Services\ExternalCases\ExternalPersonLookupService;
use App\Services\Lookups\LookupMapCache;
use App\Support\GovernorateAccess;
use App\Support\OutgoingNumber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ExternalCaseCreationController extends Controller
{
    public function create(Request $request, LookupMapCache $lookups): Response
    {
        $user = $request->user();

        return Inertia::render('external-cases/create', [
            'lookups' => [
                'governorates' => collect($lookups->governorates())->map(fn (string $name, int $id): array => ['id' => $id, 'name' => $name])->values()->all(),
            ],
            'options' => $this->options(),
            'governorate' => ['all' => GovernorateAccess::seesAll($user, Permission::ExternalCasesAllGovernorates), 'own_id' => $user->governorate_id],
        ]);
    }

    public function lookupPerson(LookupExternalPersonRequest $request, ExternalPersonLookupService $lookup): JsonResponse
    {
        return response()->json($lookup->byNationalId((string) $request->validated('national_id'), $request->user()));
    }

    public function store(StoreExternalCaseRequest $request, ExternalCaseService $service): RedirectResponse
    {
        $case = $service->create($request->toNewExternalCase(), $request->user());
        $number = (new OutgoingNumber($case->outgoing_number, $case->outgoing_year))->display();

        return to_route('external-cases.show', $case->getKey())->with('status', __('external_cases.saved', ['number' => $number]));
    }

    /** @return array<string, list<array{value: string, label: string}>> */
    private function options(): array
    {
        $pairs = fn (array $cases): array => array_map(fn ($case): array => ['value' => $case->value, 'label' => $case->label()], $cases);

        return [
            'genders' => $pairs(Gender::cases()),
            'marital_statuses' => $pairs(MaritalStatus::cases()),
            'housing_types' => $pairs(HousingType::cases()),
            'currencies' => $pairs(Currency::cases()),
        ];
    }
}
