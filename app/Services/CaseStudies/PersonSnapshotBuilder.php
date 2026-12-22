<?php

namespace App\Services\CaseStudies;

use App\Models\Person;
use App\Services\Lookups\LookupMapCache;
use App\Support\PhoneNormalizer;

/**
 * The `person_snapshot` of a study (DATA_MODEL 9.5): the person as the letter prints them, with the lookup names as
 * text so the letter stays the same when a lookup value is renamed. Built from the person after any update, and
 * again from the person's current data when a pending study is edited (FR-LTR-09).
 *
 * The registry came from files that hold no gender, marital status or address for most people. What somebody wrote for
 * this very study (the member's request, the snapshot before an edit, the study that is repeated) completes a field the
 * registry lacks, so the letter can be printed; a value the registry holds always wins.
 */
class PersonSnapshotBuilder
{
    private const COMPLETED_FIELDS = ['gender', 'birth_date', 'marital_status', 'address', 'phone_primary'];

    public function __construct(private readonly LookupMapCache $lookups) {}

    /**
     * @param  array<string, mixed>  $written  the person's fields as they were written for this study, with the snapshot's keys
     * @param  int|null  $studyGovernorateId  a study recorded on another governorate than the person's: the sector and region (the person's) are then left out
     * @return array<string, string|null>
     */
    public function build(Person $person, ?string $taskTitle, array $written = [], ?int $studyGovernorateId = null): array
    {
        $elsewhere = $studyGovernorateId !== null && $studyGovernorateId !== (int) $person->governorate_id;
        $snapshot = [
            'national_id' => $person->national_id ?? $person->national_id_raw,
            'id_status' => $person->id_status->value,
            'full_name' => $person->full_name,
            'gender' => $person->gender?->value,
            'birth_date' => $person->birth_date?->format('Y-m-d'),
            'marital_status' => $person->marital_status?->value,
            'address' => $person->address,
            'phone_primary' => $person->phone_primary,
            'governorate' => $this->lookups->governorates()[$elsewhere ? $studyGovernorateId : $person->governorate_id] ?? null,
            'sector' => $elsewhere ? null : ($this->lookups->sectors()[$person->sector_id][0] ?? null),
            'region' => $elsewhere ? null : ($this->lookups->regions()[$person->region_id][0] ?? null),
            'task_title' => $taskTitle,
        ];

        foreach (self::COMPLETED_FIELDS as $field) {
            if (blank($snapshot[$field])) {
                $snapshot[$field] = $this->written($written, $field);
            }
        }

        return $snapshot;
    }

    /** @param  array<string, mixed>  $written */
    private function written(array $written, string $field): ?string
    {
        $value = $written[$field] ?? null;

        if (blank($value)) {
            return null;
        }

        return match ($field) {
            'birth_date' => substr((string) $value, 0, 10),
            'phone_primary' => PhoneNormalizer::normalize($value) ?? (string) $value,
            default => (string) $value,
        };
    }
}
