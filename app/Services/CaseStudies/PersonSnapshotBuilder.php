<?php

namespace App\Services\CaseStudies;

use App\Models\Person;
use App\Services\Lookups\LookupMapCache;
use App\Support\PhoneNormalizer;

/**
 * The `person_snapshot` of a study (DATA_MODEL 9.5): the person as the letter prints them, with the lookup names as
 * text so the letter stays the same when a lookup value is renamed. Built from the person after any update, and
 * again from the person's current data when the study is edited (FR-LTR-09, FR-LTR-11).
 *
 * The registry came from files that hold no gender, marital status or address for most people. What somebody wrote for
 * this very study (the member's request, the snapshot before an edit, the study that is repeated) completes a field the
 * registry lacks, so the letter can be printed; a value the registry holds always wins.
 */
class PersonSnapshotBuilder
{
    private const COMPLETED_FIELDS = ['gender', 'birth_date', 'marital_status', 'address', 'phone_primary'];

    /** The snapshot's keys and the fields of the person they copy. The task title is the study's own, so it is not here. */
    private const PERSON_FIELDS = [
        'full_name' => 'full_name',
        'national_id' => 'national_id',
        'id_status' => 'id_status',
        'gender' => 'gender',
        'birth_date' => 'birth_date',
        'marital_status' => 'marital_status',
        'address' => 'address',
        'phone_primary' => 'phone_primary',
        'governorate' => 'governorate_id',
        'sector' => 'sector_id',
        'region' => 'region_id',
    ];

    public function __construct(private readonly LookupMapCache $lookups) {}

    /**
     * The fields of the person that two snapshots hold differently, by name only: the audit names them and never keeps
     * their values. A missing key equals an empty one, and the order of the keys says nothing (MySQL sorts them).
     *
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     * @return list<string>
     */
    public static function changedFields(array $old, array $new): array
    {
        return array_values(array_filter(
            self::PERSON_FIELDS,
            fn (string $key): bool => ($old[$key] ?? null) !== ($new[$key] ?? null),
            ARRAY_FILTER_USE_KEY,
        ));
    }

    /**
     * @param  array<string, mixed>  $written  the person's fields as they were written for this study, with the snapshot's keys
     * @param  int|null  $studyGovernorateId  a study recorded on another governorate than the person's: the person's sector and region are then left out, and those of `$written` stay when it names the study's governorate (the person moved since)
     * @return array<string, string|null>
     */
    public function build(Person $person, ?string $taskTitle, array $written = [], ?int $studyGovernorateId = null): array
    {
        $elsewhere = $studyGovernorateId !== null && $studyGovernorateId !== (int) $person->governorate_id;
        $governorate = $this->lookups->governorates()[$elsewhere ? $studyGovernorateId : $person->governorate_id] ?? null;
        $place = $elsewhere && $governorate !== null && ($written['governorate'] ?? null) === $governorate ? $written : [];
        $snapshot = [
            'national_id' => $person->national_id ?? $person->national_id_raw,
            'id_status' => $person->id_status->value,
            'full_name' => $person->full_name,
            'gender' => $person->gender?->value,
            'birth_date' => $person->birth_date?->format('Y-m-d'),
            'marital_status' => $person->marital_status?->value,
            'address' => $person->address,
            'phone_primary' => $person->phone_primary,
            'governorate' => $governorate,
            'sector' => $elsewhere ? $this->written($place, 'sector') : ($this->lookups->sectors()[$person->sector_id][0] ?? null),
            'region' => $elsewhere ? $this->written($place, 'region') : ($this->lookups->regions()[$person->region_id][0] ?? null),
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
