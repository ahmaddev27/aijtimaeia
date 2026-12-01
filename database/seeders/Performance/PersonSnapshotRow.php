<?php

namespace Database\Seeders\Performance;

/**
 * Builds the `person_snapshot` of a seeded study from a persons-table row and the lookup name maps held in memory.
 * It mirrors App\Services\CaseStudies\PersonSnapshotBuilder (same keys, same order) without a query per row, so the
 * seeded letters print like the real ones.
 */
final class PersonSnapshotRow
{
    /** The persons columns a snapshot needs. */
    public const COLUMNS = [
        'id', 'national_id', 'national_id_raw', 'id_status', 'full_name', 'gender', 'birth_date', 'marital_status',
        'address', 'phone_primary', 'governorate_id', 'sector_id', 'region_id', 'org_task_id',
    ];

    /**
     * @param  array<int, string>  $governorates  id => name
     * @param  array<int, string>  $sectors  id => name
     * @param  array<int, string>  $regions  id => name
     * @param  array<int, string>  $orgTasks  id => name
     */
    public function __construct(
        private readonly array $governorates,
        private readonly array $sectors,
        private readonly array $regions,
        private readonly array $orgTasks,
    ) {}

    /**
     * @param  array<string, mixed>  $person
     * @return array<string, string|null>
     */
    public function make(array $person): array
    {
        return [
            'national_id' => $person['national_id'] ?? $person['national_id_raw'] ?? null,
            'id_status' => $person['id_status'],
            'full_name' => $person['full_name'],
            'gender' => $person['gender'] ?? null,
            'birth_date' => isset($person['birth_date']) ? substr((string) $person['birth_date'], 0, 10) : null,
            'marital_status' => $person['marital_status'] ?? null,
            'address' => $person['address'] ?? null,
            'phone_primary' => $person['phone_primary'] ?? null,
            'governorate' => $this->governorates[$person['governorate_id'] ?? 0] ?? null,
            'sector' => $this->sectors[$person['sector_id'] ?? 0] ?? null,
            'region' => $this->regions[$person['region_id'] ?? 0] ?? null,
            'task_title' => $this->taskTitle($person),
        ];
    }

    /** @param  array<string, mixed>  $person */
    public function taskTitle(array $person): ?string
    {
        return $this->orgTasks[$person['org_task_id'] ?? 0] ?? null;
    }
}
