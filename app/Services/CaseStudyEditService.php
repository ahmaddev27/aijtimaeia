<?php

namespace App\Services;

use App\Enums\AuditLogName;
use App\Enums\CaseStudyStatus;
use App\Enums\Currency;
use App\Enums\HousingType;
use App\Models\CaseStudy;
use App\Repositories\Contracts\CaseStudyEditRepository;
use App\Repositories\Contracts\PersonRepository;
use App\Services\Audit\AuditLogger;
use App\Services\CaseStudies\CaseStudyFieldRules;
use App\Services\CaseStudies\CaseStudySenderService;
use App\Services\CaseStudies\PersonSnapshotBuilder;
use App\Support\DataVersion;
use App\Support\OutgoingNumber;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Editing and deleting a study, allowed while it is pending only.
 *
 * The row is locked and its status re-checked inside the transaction, because a status change
 * (disburse, reject) can race with an edit. The audit entry and the data-version bump belong to
 * the same transaction and are never queued.
 */
class CaseStudyEditService
{
    public function __construct(
        private readonly CaseStudyEditRepository $studies,
        private readonly PersonRepository $persons,
        private readonly AuditLogger $audit,
        private readonly PersonSnapshotBuilder $snapshots,
        private readonly CaseStudySenderService $sender,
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
                'housing_type' => $study->housing_type?->value ?? '',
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
     * Edits a pending study (FR-CS-09, FR-LTR-09). The old and new values of the changed fields go to the audit; the
     * snapshot and the governorate are rebuilt from the locked person as they are now, with the new task title;
     * what the registry lacks stays as the study had it. Only a pending study reaches this point, so the snapshot of a
     * disbursed or rejected one never changes.
     *
     * @param  array<string, mixed>  $fields  the validated study fields (CaseStudyFieldRules::studyRules)
     *
     * @throws ValidationException when the study is disbursed or rejected
     * @throws ModelNotFoundException when it does not exist
     */
    public function update(int $id, array $fields): CaseStudy
    {
        return DB::transaction(function () use ($id, $fields): CaseStudy {
            $study = $this->lockPending($id, 'not_pending_update');
            $attributes = [...array_fill_keys(array_keys(CaseStudyFieldRules::studyRules()), null), ...$fields, ...$this->sender->resolve($fields, $study)];
            $person = $this->persons->lockById($study->person_id);
            $attributes['person_snapshot'] = $this->snapshots->build($person, $attributes['task_title'] ?? null, (array) $study->getAttribute('person_snapshot'));
            $attributes['governorate_id'] = $person->governorate_id;

            $study->fill($attributes);
            $new = array_diff_key($study->getDirty(), ['person_snapshot' => true, 'sender_committee_id' => true]);
            $old = array_intersect_key($study->getOriginal(), $new);

            $this->studies->update($study, [...$attributes, 'updated_by' => auth()->id()]);

            if ($new !== []) {
                $this->audit->updated(AuditLogName::CaseStudy, $study, $old, $new);
            }
            DataVersion::bumpAfterCommit();

            return $study;
        });
    }

    /**
     * Soft-deletes a pending study. Its outgoing number stays reserved: the unique index covers deleted rows
     * and the sequence never goes back.
     *
     * @throws ValidationException when the study is disbursed or rejected
     * @throws ModelNotFoundException when it does not exist
     */
    public function delete(int $id): void
    {
        DB::transaction(function () use ($id): void {
            $study = $this->lockPending($id, 'not_pending_delete');

            $this->studies->delete($study);
            $this->audit->deleted(AuditLogName::CaseStudy, $study);
            DataVersion::bumpAfterCommit();
        });
    }

    /**
     * @throws ValidationException
     * @throws ModelNotFoundException
     */
    private function lockPending(int $id, string $errorKey): CaseStudy
    {
        $study = $this->studies->lockById($id) ?? throw (new ModelNotFoundException)->setModel(CaseStudy::class, [$id]);

        if ($study->status !== CaseStudyStatus::Pending) {
            throw ValidationException::withMessages(['status' => __('case_studies.errors.'.$errorKey)]);
        }

        return $study;
    }
}
