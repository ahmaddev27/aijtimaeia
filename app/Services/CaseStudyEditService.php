<?php

namespace App\Services;

use App\Enums\AuditLogName;
use App\Enums\CaseStudyStatus;
use App\Enums\Currency;
use App\Enums\HousingType;
use App\Models\CaseStudy;
use App\Models\User;
use App\Repositories\Contracts\CaseStudyEditRepository;
use App\Repositories\Contracts\PersonRepository;
use App\Services\Audit\AuditLogger;
use App\Services\CaseStudies\CaseStudyFieldRules;
use App\Services\CaseStudies\CaseStudySenderService;
use App\Services\CaseStudies\DisbursementCorrection;
use App\Services\CaseStudies\DisbursementCorrectionService;
use App\Services\CaseStudies\PersonSnapshotBuilder;
use App\Services\Correspondences\LetterRefreshService;
use App\Support\DataVersion;
use App\Support\OutgoingNumber;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Editing a pending or a disbursed study; a rejected one goes back to pending first (deleting is
 * `CaseStudies\CaseStudyDeletionService`).
 *
 * The row is locked and its status re-checked inside the transaction, because a status change (disburse, reject,
 * revert) can race with an edit. Locks go from the study to its person to its letters. The letter of a disbursed study,
 * the audit entries and the data-version bump belong to the same transaction and are never queued.
 */
class CaseStudyEditService
{
    /** A deadlock with another writer of the same group letter runs the edit once more instead of failing it. */
    private const DEADLOCK_ATTEMPTS = 2;

    /** Columns whose values stay out of the log: the copy of the person, and an id that says less than the sender's name. */
    private const UNLOGGED = ['person_snapshot' => true, 'sender_committee_id' => true];

    public function __construct(
        private readonly CaseStudyEditRepository $studies,
        private readonly PersonRepository $persons,
        private readonly AuditLogger $audit,
        private readonly PersonSnapshotBuilder $snapshots,
        private readonly CaseStudySenderService $sender,
        private readonly DisbursementCorrectionService $disbursements,
        private readonly LetterRefreshService $letters,
    ) {}

    /**
     * The study's own fields as the edit form shows them, or null when it does not exist.
     *
     * @return array{id: int, number: string, status: string, person_name: mixed, values: array<string, mixed>}|null
     */
    public function formData(int $id): ?array
    {
        $study = $this->studies->findById($id);

        return $study === null ? null : [
            'id' => $study->id,
            'number' => (new OutgoingNumber($study->outgoing_number, $study->outgoing_year))->display(),
            'status' => $study->status->value,
            'person_name' => data_get($study->person_snapshot, 'full_name'),
            'values' => [
                'task_title' => $study->task_title ?? '',
                'family_size' => $study->family_size === null ? '' : (string) $study->family_size,
                'housing_type' => $study->housing_type->value ?? '',
                'housing_condition' => $study->housing_condition ?? '',
                'rent_amount' => $study->rent_amount ?? '',
                'rent_currency' => data_get($study, 'rent_currency.value', ''),
                'case_description' => $study->case_description ?? '',
                'sender_type' => data_get($study, 'sender_type.value', ''),
                'sender_committee_id' => (string) $study->sender_committee_id,
                'sender_name' => $study->sender_name ?? '',
            ],
        ];
    }

    /** @return array{housing_types: list<array{value: string, label: string}>, currencies: list<array{value: string, label: string}>, committees: list<array{id: int, name: string}>} */
    public function formOptions(?int $currentCommitteeId = null): array
    {
        $pairs = fn (array $cases): array => array_map(fn ($case): array => ['value' => $case->value, 'label' => $case->label()], $cases);

        return ['housing_types' => $pairs(HousingType::cases()), 'currencies' => $pairs(Currency::cases()), 'committees' => $this->sender->committeeOptions($currentCommitteeId)];
    }

    /**
     * Edits a pending or a disbursed study (FR-CS-09, FR-CS-11, FR-LTR-09, FR-LTR-11). The payment changes only with a
     * correction; without one its amount, line, day and payer stay as they are. The letter of a disbursed study takes
     * the new data under its own number.
     *
     * @param  array<string, mixed>  $fields  the validated study fields (CaseStudyFieldRules::studyRules)
     * @return string|null the number of the letter that has to be printed again, null when nothing on it changed
     *
     * @throws ValidationException the study is rejected, its payment changed since the page was opened, or its letter cannot follow
     * @throws AuthorizationException a correction by somebody who may not change the money
     * @throws ModelNotFoundException it does not exist
     */
    public function update(int $id, array $fields, User $actor, ?DisbursementCorrection $correction = null): ?string
    {
        return DB::transaction(function () use ($id, $fields, $actor, $correction): ?string {
            $study = $this->lockEditable($id);
            $before = clone $study;

            if ($correction !== null) {
                $this->disbursements->assertAllowed($study, $correction, $actor);
            }

            $attributes = $this->attributes($study, $fields);
            $letters = $study->status === CaseStudyStatus::Disbursed ? $this->letters->lock($study) : [];
            $money = $correction === null ? [] : $this->disbursements->columns($study, $correction, $letters);

            $study->fill([...$attributes, ...$money]);
            [$old, $new] = $this->changes($study);
            $this->studies->update($study, ['updated_by' => $actor->getKey()]);
            $this->audit->updated(AuditLogName::CaseStudy, $study, $old, $new, $this->changedPersonFields($study, $before));

            $letter = $this->letters->refresh($study, $before, $letters);
            DataVersion::bumpAfterCommit();

            return $letter;
        }, self::DEADLOCK_ATTEMPTS);
    }

    /**
     * The study's own columns after the edit: a field the form left out is emptied, and the snapshot is rebuilt from the
     * locked person as they are now, with the new task title; what the registry lacks stays as the study had it.
     *
     * The governorate stays the study's own: an import may have recorded it on the file's governorate while the person
     * stays in theirs. A pending study without one takes the person's; a disbursed one does not, because its payment
     * would move to the budget line of that governorate.
     *
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    private function attributes(CaseStudy $study, array $fields): array
    {
        $person = $this->persons->lockById($study->person_id);
        $governorateId = $study->governorate_id ?? ($study->status === CaseStudyStatus::Disbursed ? null : $person->governorate_id);
        $snapshot = $this->snapshots->build($person, $fields['task_title'] ?? null, (array) $study->getAttribute('person_snapshot'), $governorateId);

        return [
            ...array_fill_keys(array_keys(CaseStudyFieldRules::studyRules()), null),
            ...$fields,
            ...$this->sender->resolve($fields, $study),
            'governorate_id' => $governorateId,
            'person_snapshot' => $snapshot,
        ];
    }

    /**
     * The columns the edit changes, as they are stored: the old values and the new ones.
     *
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    private function changes(CaseStudy $study): array
    {
        $new = array_diff_key($study->getDirty(), self::UNLOGGED);
        $old = array_intersect_key($study->getRawOriginal(), $new);

        return [$this->withIsoPayment($old), $this->withIsoPayment($new)];
    }

    /**
     * The moment of the payment written the way the approval and the revert log it.
     *
     * @param  array<string, mixed>  $columns
     * @return array<string, mixed>
     */
    private function withIsoPayment(array $columns): array
    {
        return isset($columns['disbursed_at'])
            ? [...$columns, 'disbursed_at' => CarbonImmutable::parse($columns['disbursed_at'], 'UTC')->toIso8601String()]
            : $columns;
    }

    /**
     * What a disbursed study's copy of the person took over from the registry. Money went out on the old copy, so the log
     * names the fields that changed, never their values.
     *
     * @return list<string>
     */
    private function changedPersonFields(CaseStudy $study, CaseStudy $before): array
    {
        return $study->status === CaseStudyStatus::Disbursed
            ? PersonSnapshotBuilder::changedFields((array) $before->getAttribute('person_snapshot'), (array) $study->getAttribute('person_snapshot'))
            : [];
    }

    /**
     * @throws ValidationException
     * @throws ModelNotFoundException
     */
    private function lockEditable(int $id): CaseStudy
    {
        $study = $this->studies->lockById($id) ?? throw (new ModelNotFoundException)->setModel(CaseStudy::class, [$id]);

        if (! $study->status->isEditable()) {
            throw ValidationException::withMessages(['status' => __('case_studies.errors.not_pending_update')]);
        }

        return $study;
    }
}
