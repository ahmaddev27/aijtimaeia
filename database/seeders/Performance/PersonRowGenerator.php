<?php

namespace Database\Seeders\Performance;

use App\Enums\Gender;
use App\Enums\IdStatus;
use App\Enums\MaritalStatus;
use App\Enums\PersonSource;
use App\Enums\RoleSource;
use App\Support\ArabicNormalizer;
use DateTimeInterface;
use Faker\Generator;

/**
 * Turns a running index into a person row (and, for flagged people, a role row) with realistic proportions.
 * ID statuses are index-driven so the counts are exact and identical for a given total: about 0.2% are not valid.
 */
final class PersonRowGenerator
{
    private const MARITAL = [
        [MaritalStatus::Married, 60], [MaritalStatus::Single, 25], [MaritalStatus::Widowed, 10], [MaritalStatus::Divorced, 5],
    ];

    public function __construct(
        private readonly Generator $faker,
        private readonly LookupSet $lookups,
        private readonly FakeIdGenerator $ids,
        private readonly ArabicNameGenerator $names,
        private readonly DateTimeInterface $now,
    ) {}

    /** @return array<string, mixed> */
    public function person(int $id): array
    {
        $female = $this->chance(50);
        $name = $this->names->make($female);
        $governorateId = $this->skewed($this->lookups->governorateIds);
        $sectorId = $this->skewed($this->lookups->sectorIdsByGovernorate[$governorateId]);

        return [
            'id' => $id,
            ...$this->identity($id),
            'full_name' => $name,
            'search_name' => ArabicNormalizer::forSearch($name),
            'gender' => ($female ? Gender::Female : Gender::Male)->value,
            'birth_date' => $this->faker->dateTimeBetween('1950-01-01', '2008-12-31')->format('Y-m-d'),
            'marital_status' => $this->maritalStatus()->value,
            'address' => $this->chance(70) ? 'حي تجريبي '.$this->faker->numberBetween(1, 200) : null,
            'phone_primary' => $this->phone(),
            'phone_secondary' => $this->chance(15) ? $this->phone() : null,
            'governorate_id' => $governorateId,
            'sector_id' => $sectorId,
            'region_id' => $this->skewed($this->lookups->regionIdsBySector[$sectorId]),
            'org_task_id' => $this->chance(80) ? $this->skewed($this->lookups->orgTaskIds) : null,
            'is_verified' => $this->chance(70),
            'is_leadership' => $this->chance(3),
            'in_allowance_list' => $this->chance(5),
            'source' => PersonSource::Import->value,
            'created_by' => null,
            'updated_by' => null,
            'created_at' => $this->now,
            'updated_at' => $this->now,
            'deleted_at' => null,
        ];
    }

    /**
     * @param  array<string, mixed>  $person
     * @return list<array<string, mixed>>
     */
    public function roles(array $person): array
    {
        $roles = [];
        if ($person['is_leadership']) {
            $roles[] = $this->role($person, RoleSource::Leadership, 'عضو هيئة قيادة تجريبي');
        }
        if ($person['in_allowance_list']) {
            $roles[] = $this->role($person, RoleSource::Allowance, 'أمين سر تجريبي');
        }

        return $roles;
    }

    /** @return array<string, mixed> */
    private function identity(int $id): array
    {
        $slot = $id - 1;
        $status = match (true) {
            $slot % 1000 === 7 => IdStatus::InvalidChecksum,
            $slot % 2000 === 1100 => IdStatus::InvalidFormat,
            $slot % 2000 === 1600 => IdStatus::Missing,
            default => IdStatus::Valid,
        };
        [$nationalId, $raw] = match ($status) {
            IdStatus::Valid => [$this->ids->valid(), null],
            IdStatus::InvalidChecksum => [$bad = $this->ids->invalidChecksum(), $bad],
            IdStatus::InvalidFormat => [null, $this->ids->invalidFormat()],
            IdStatus::Missing => [null, null],
        };

        return ['national_id' => $nationalId, 'national_id_raw' => $raw, 'id_status' => $status->value];
    }

    /**
     * @param  array<string, mixed>  $person
     * @return array<string, mixed>
     */
    private function role(array $person, RoleSource $source, string $title): array
    {
        return [
            'person_id' => $person['id'],
            'source' => $source->value,
            'title' => $title,
            'title_normalized' => ArabicNormalizer::forSearch($title),
            'org_task_id' => $person['org_task_id'],
            'committee_id' => $this->skewed($this->lookups->committeeIds),
            'created_at' => $this->now,
            'updated_at' => $this->now,
        ];
    }

    private function maritalStatus(): MaritalStatus
    {
        $draw = $this->faker->numberBetween(1, 100);
        $upTo = 0;
        foreach (self::MARITAL as [$status, $weight]) {
            $upTo += $weight;
            if ($draw <= $upTo) {
                return $status;
            }
        }

        return MaritalStatus::Married;
    }

    private function phone(): string
    {
        return '05'.$this->faker->numberBetween(1, 9).str_pad((string) $this->faker->numberBetween(0, 9_999_999), 7, '0', STR_PAD_LEFT);
    }

    private function chance(int $percent): bool
    {
        return $this->faker->numberBetween(1, 100) <= $percent;
    }

    /**
     * @template T
     *
     * @param  list<T>  $pool
     * @return T
     */
    private function skewed(array $pool): mixed
    {
        $draw = $this->faker->numberBetween(0, 9999) / 10000;

        return $pool[(int) floor($draw * $draw * count($pool))];
    }
}
