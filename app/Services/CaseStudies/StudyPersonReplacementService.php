<?php

namespace App\Services\CaseStudies;

use App\Enums\AuditLogName;
use App\Enums\CaseStudyStatus;
use App\Models\CaseStudy;
use App\Models\Person;
use App\Models\User;
use App\Repositories\Contracts\CaseStudyEditRepository;
use App\Repositories\Contracts\PersonRepository;
use App\Services\Audit\AuditLogger;
use App\Services\Correspondences\LetterRefreshService;
use App\Services\Lookups\LookupMapCache;
use App\Services\Persons\PersonRoleTitleService;
use App\Support\DataVersion;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * «استبدال الاسم»: a pending or disbursed study goes to another person of the structure. The payment, the numbers, the
 * dates and what was written about the case stay; only who it is changes, on the study and on its letter.
 *
 * Locks go from the study to the person to the letters, as in CaseStudyEditService.
 */
class StudyPersonReplacementService
{
    private const DEADLOCK_ATTEMPTS = 2;

    public function __construct(
        private readonly CaseStudyEditRepository $studies,
        private readonly PersonRepository $persons,
        private readonly PersonSnapshotBuilder $snapshots,
        private readonly PersonRoleTitleService $titles,
        private readonly LetterRefreshService $letters,
        private readonly CloseNameService $names,
        private readonly StudyMonthGuard $months,
        private readonly LookupMapCache $lookups,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * The names of the structure close to the typed one, without the study's own person.
     *
     * @return list<array<string, mixed>>
     *
     * @throws ModelNotFoundException the study does not exist
     */
    public function candidates(int $studyId, string $name): array
    {
        $current = (int) ($this->studies->findById($studyId) ?? throw $this->missing($studyId))->person_id;
        $governorates = $this->lookups->governorates();
        $others = array_filter($this->names->find($name), fn (array $row): bool => (int) $row['id'] !== $current);

        return array_values(array_map(
            fn (array $row): array => [...$row, 'governorate' => $governorates[$row['governorate_id'] ?? 0] ?? null],
            $others,
        ));
    }

    /**
     * @param  int  $seenPersonId  the person the page showed
     * @return string|null the number of the letter that has to be printed again
     *
     * @throws ValidationException the study or the chosen person does not allow it
     * @throws AuthorizationException a disbursed study and no right to change a payment
     * @throws ModelNotFoundException the study does not exist
     */
    public function replace(int $studyId, int $personId, int $seenPersonId, User $actor): ?string
    {
        return DB::transaction(function () use ($studyId, $personId, $seenPersonId, $actor): ?string {
            $study = $this->lockStudy($studyId, $actor);
            $this->assertOtherPerson($study, $personId, $seenPersonId);
            $person = $this->lockPerson($personId);
            $this->months->assertFree($personId, $this->months->dayOf($study), 'person_id');

            $before = clone $study;
            $letters = $this->letters->lock($study);

            $this->write($study, $before, $person, $actor);
            $letter = $this->letters->replacePerson($study, $before, $letters);
            DataVersion::bumpAfterCommit();

            return $letter;
        }, self::DEADLOCK_ATTEMPTS);
    }

    private function lockStudy(int $id, User $actor): CaseStudy
    {
        $study = $this->studies->lockById($id) ?? throw $this->missing($id);

        if (! $study->status->isEditable()) {
            throw $this->refusal('status', 'status');
        }

        // Checked again under the lock: a pending study may have been disbursed since the request was authorized.
        if ($study->status === CaseStudyStatus::Disbursed && ! $actor->can('editDisbursement', CaseStudy::class)) {
            throw new AuthorizationException;
        }

        return $study;
    }

    private function assertOtherPerson(CaseStudy $study, int $personId, int $seenPersonId): void
    {
        if ((int) $study->person_id !== $seenPersonId) {
            throw $this->refusal('person_id', 'changed');
        }

        if ($personId === $seenPersonId) {
            throw $this->refusal('person_id', 'same');
        }
    }

    private function lockPerson(int $id): Person
    {
        $person = $this->persons->lockById($id);

        if ($person->trashed()) {
            throw $this->refusal('person_id', 'deleted');
        }

        return $person;
    }

    /**
     * The snapshot is built from the new person alone. A disbursed study keeps its governorate, because its payment
     * would move to that governorate's budget line.
     */
    private function write(CaseStudy $study, CaseStudy $before, Person $person, User $actor): void
    {
        $disbursed = $study->status === CaseStudyStatus::Disbursed;
        $governorateId = $disbursed ? $study->governorate_id : $person->governorate_id;
        $title = $this->titles->titleOf($person);

        $study->fill([
            'person_id' => (int) $person->getKey(),
            'governorate_id' => $governorateId,
            'task_title' => $title,
            'person_snapshot' => $this->snapshots->build($person, $title, [], $governorateId),
        ]);

        $new = array_diff_key($study->getDirty(), ['person_snapshot' => true]);
        $old = array_intersect_key($study->getRawOriginal(), $new);
        $this->studies->update($study, ['updated_by' => $actor->getKey()]);

        $personFields = $disbursed
            ? PersonSnapshotBuilder::changedFields((array) $before->getAttribute('person_snapshot'), (array) $study->getAttribute('person_snapshot'))
            : [];
        $this->audit->updated(AuditLogName::CaseStudy, $study, $old, $new, $personFields);
    }

    private function refusal(string $field, string $reason): ValidationException
    {
        return ValidationException::withMessages([$field => __("case_study_person.errors.$reason")]);
    }

    /** @return ModelNotFoundException<Model> */
    private function missing(int $id): ModelNotFoundException
    {
        return (new ModelNotFoundException)->setModel(CaseStudy::class, [$id]);
    }
}
