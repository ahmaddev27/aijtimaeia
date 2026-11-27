<?php

namespace App\Services\CaseStudies;

use App\Enums\CaseStudyStatus;
use App\Enums\IdStatus;
use App\Models\CaseStudy;
use App\Models\Person;
use App\Models\PersonRole;
use App\Repositories\Contracts\CaseStudyRepository;
use App\Repositories\Contracts\PersonDetailsRepository;
use App\Services\Lookups\LookupMapCache;
use App\Services\Persons\PersonIndexService;
use App\Services\Persons\PersonViewRecorder;
use App\Support\NationalId;
use Illuminate\Support\Collection;

/**
 * Answers the create form's first question: who is this national id (FR-CS-01, FR-CS-02, FR-CS-03).
 * A found person comes with the task title built from their roles, their previous letters and their pending
 * studies. The alert only warns; nothing here blocks the save. Nothing here logs the id or the name.
 */
class CasePersonLookupService
{
    private const PENDING_LIMIT = 20;

    public function __construct(
        private readonly CaseStudyRepository $studies,
        private readonly PersonDetailsRepository $details,
        private readonly LookupMapCache $lookups,
        private readonly PersonIndexService $index,
        private readonly CaseStudyPresenter $presenter,
        private readonly PersonViewRecorder $views,
    ) {}

    /**
     * A found person is a view of that person, so it is audited like opening their details (de-duplicated).
     *
     * @return array<string, mixed> `state` is found, not_found or deleted
     */
    public function byNationalId(string $rawNationalId, ?int $viewerId = null): array
    {
        $id = NationalId::inspect($rawNationalId);
        $person = $id->normalized === null ? null : $this->studies->personByNationalId($id->normalized);

        if ($person === null) {
            return $this->notFound($id->status);
        }

        $result = $this->forPerson($person);

        if ($result['state'] === 'found') {
            $this->views->record((int) $person->getKey(), $viewerId);
        }

        return $result;
    }

    /**
     * @return array<string, mixed>|null null when the person does not exist
     */
    public function byPersonId(int $personId): ?array
    {
        $person = $this->studies->personById($personId);

        return $person === null ? null : $this->forPerson($person);
    }

    /** @return array{governorates: list<array<string, mixed>>, sectors: list<array<string, mixed>>, regions: list<array<string, mixed>>, orgTasks: list<array<string, mixed>>} */
    public function formLookups(): array
    {
        return $this->index->lookups();
    }

    /** @return array<string, mixed> */
    private function forPerson(Person $person): array
    {
        if ($person->trashed()) {
            return ['state' => 'deleted', 'message' => __('case_study_create.lookup.deleted'), 'id_status' => null];
        }

        $roles = $this->details->rolesOf((int) $person->getKey());
        $limit = (int) config('letter.previous_letters_limit', 50);

        return [
            'state' => 'found',
            'message' => $this->idWarning($person->id_status),
            'id_status' => $this->statusPayload($person->id_status),
            'person' => $this->personFields($person),
            'task_title' => $this->taskTitle($roles, $person),
            'previous_letters' => $this->rows($this->studies->previousForPerson((int) $person->getKey(), PHP_INT_MAX, $limit)->reverse()),
            'pending' => $this->rows($this->studies->ofPersonWithStatus((int) $person->getKey(), CaseStudyStatus::Pending, self::PENDING_LIMIT)),
        ];
    }

    /** @return array<string, mixed> */
    private function notFound(IdStatus $status): array
    {
        return [
            'state' => 'not_found',
            'message' => $status === IdStatus::Valid || $status === IdStatus::Missing
                ? __('case_study_create.lookup.not_found')
                : __('case_study_create.lookup.id_not_valid', ['status' => $status->label()]).' '.__('case_study_create.lookup.not_found'),
            'id_status' => $this->statusPayload($status),
        ];
    }

    /** @return array{value: string, label: string} */
    private function statusPayload(IdStatus $status): array
    {
        return ['value' => $status->value, 'label' => $status->label()];
    }

    private function idWarning(IdStatus $status): ?string
    {
        return $status === IdStatus::Valid ? null : __('case_study_create.lookup.id_not_valid', ['status' => $status->label()]);
    }

    /** @return array<string, mixed> the values the form pre-fills; an empty one stays editable */
    private function personFields(Person $person): array
    {
        return [
            'id' => $person->getKey(),
            'national_id' => $person->national_id ?? $person->national_id_raw,
            'full_name' => $person->full_name,
            'gender' => $person->gender?->value,
            'birth_date' => $person->birth_date?->format('Y-m-d'),
            'marital_status' => $person->marital_status?->value,
            'address' => $person->address,
            'phone_primary' => $person->phone_primary,
            'governorate_id' => $person->governorate_id,
            'sector_id' => $person->sector_id,
            'region_id' => $person->region_id,
            'org_task_id' => $person->org_task_id,
        ];
    }

    /**
     * The roles' titles (or their task names) in the order of the roles, without repeats; the person's own task
     * when there is no role. The user can edit the result.
     *
     * @param  Collection<int, PersonRole>  $roles
     */
    private function taskTitle(Collection $roles, Person $person): ?string
    {
        $tasks = $this->lookups->orgTasks();
        $titles = $roles
            ->map(fn (PersonRole $role): ?string => filled($role->title) ? $role->title : ($tasks[$role->org_task_id] ?? null))
            ->filter()
            ->unique()
            ->values();

        $title = $titles->isEmpty() ? ($tasks[$person->org_task_id] ?? null) : $titles->implode('، ');

        return $title === null ? null : mb_substr($title, 0, 255);
    }

    /**
     * @param  Collection<int, CaseStudy>  $studies
     * @return list<array<string, mixed>>
     */
    private function rows(Collection $studies): array
    {
        return $studies->map($this->presenter->alertRow(...))->values()->all();
    }
}
