<?php

namespace App\Http\Controllers;

use App\Enums\Currency;
use App\Enums\Gender;
use App\Enums\HousingType;
use App\Enums\MaritalStatus;
use App\Enums\Permission;
use App\Http\Requests\CaseStudies\CloseNamesRequest;
use App\Http\Requests\CaseStudies\LookupCasePersonRequest;
use App\Http\Requests\CaseStudies\StoreCaseStudyRequest;
use App\Services\CaseStudies\CasePersonLookupService;
use App\Services\CaseStudies\CaseStudyRepeatFormService;
use App\Services\CaseStudies\CaseStudySenderService;
use App\Services\CaseStudies\CloseNameService;
use App\Services\CaseStudyService;
use App\Support\OutgoingNumber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CaseStudyCreationController extends Controller
{
    /**
     * `?person=<id>` opens the form with that person filled in (the button on the person's page). `?from=<id>` opens
     * it filled from an earlier study (#337), which needs case_studies.view as well; it wins over `person`.
     */
    public function create(Request $request, CasePersonLookupService $lookup, CaseStudySenderService $sender, CaseStudyRepeatFormService $repeat): Response
    {
        $user = $request->user();
        $fromId = $request->integer('from');
        $from = $fromId > 0 ? $this->repeatSource($repeat, $fromId, $user->can(Permission::CaseStudiesView->value)) : null;
        $personId = $request->integer('person');
        $prefill = $from['prefill'] ?? ($personId > 0 ? ($lookup->byPersonId($personId) ?? abort(404)) : null);

        return Inertia::render('case-studies/create', [
            'prefill' => $prefill,
            'source' => $from['source'] ?? null,
            'lookups' => $lookup->formLookups(),
            'options' => [...$this->options(), 'committees' => $sender->committeeOptions()],
            'can_update_person' => $user->can(Permission::PersonsUpdate->value),
            'can_create_person' => $user->can(Permission::PersonsCreate->value),
        ]);
    }

    /** @return array{prefill: array<string, mixed>, source: array<string, mixed>} */
    private function repeatSource(CaseStudyRepeatFormService $repeat, int $id, bool $mayView): array
    {
        $mayView || abort(403);

        return $repeat->build($id) ?? abort(404);
    }

    public function lookupPerson(LookupCasePersonRequest $request, CasePersonLookupService $lookup): JsonResponse
    {
        $viewerId = $request->user()?->getAuthIdentifier();
        $personId = $request->validated('person_id');

        return response()->json($personId === null
            ? $lookup->byNationalId((string) $request->validated('national_id'), $viewerId)
            : $lookup->choose((int) $personId, $viewerId) ?? abort(404));
    }

    public function closeNames(CloseNamesRequest $request, CloseNameService $names): JsonResponse
    {
        return response()->json(['names' => $names->find((string) $request->validated('name'))]);
    }

    /** Button 1: locks the person's filled fields and saves the empty ones. */
    public function store(StoreCaseStudyRequest $request, CaseStudyService $service): RedirectResponse
    {
        return $this->saved($service->createWithFilledBlanks($request->toNewCaseStudy()));
    }

    /** Button 2: updates every field of the person (persons.update). */
    public function storeWithPersonUpdate(StoreCaseStudyRequest $request, CaseStudyService $service): RedirectResponse
    {
        return $this->saved($service->createWithPersonUpdate($request->toNewCaseStudy()));
    }

    private function saved(object $study): RedirectResponse
    {
        $number = (new OutgoingNumber($study->outgoing_number, $study->outgoing_year))->display();

        return to_route('case-studies.show', $study->getKey())->with('status', __('case_study_create.saved', ['number' => $number]));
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
