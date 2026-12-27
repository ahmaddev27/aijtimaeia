<?php

namespace App\Services\SheetCheck;

use App\Enums\CaseStudyStatus;
use App\Enums\ExternalCaseStatus;
use App\Models\User;
use App\Repositories\Contracts\SheetCheckRepository;
use stdClass;

/**
 * The people worth looking at, with their records, as this user may see them. One read of the humanitarian cases and a
 * decision in PHP, instead of a scoped read and a second one for what exists outside the scope.
 */
final class SheetEntityFinder
{
    public function __construct(
        private readonly SheetCheckRepository $repository,
        private readonly SheetReceiptReader $receipts,
    ) {}

    /**
     * @param  list<string>  $refs
     * @param  array<string, list<string>>  $frozen  ref => names frozen in paid records
     * @return array<string, SheetKnownEntity>
     */
    public function find(array $refs, SheetPoolPeople $pool, array $frozen, User $user): array
    {
        $personIds = [];
        $externalIds = [];
        foreach ($refs as $ref) {
            if (str_starts_with($ref, 'p:')) {
                $personIds[] = (int) substr($ref, 2);
            }

            array_push($externalIds, ...($pool->externalIds[$ref] ?? []));
        }

        $persons = array_column($this->repository->personsByIds($personIds), null, 'id');
        $externals = array_column($this->repository->externalPersonsByIds($externalIds), null, 'id');
        $studies = $this->grouped($this->repository->studiesOf($personIds), 'person_id');
        $cases = $this->grouped($this->repository->externalCasesOf($externalIds), 'external_person_id');

        $known = [];
        foreach ($refs as $ref) {
            $personId = str_starts_with($ref, 'p:') ? (int) substr($ref, 2) : null;
            $person = $personId === null ? null : $persons[$personId];
            $twins = array_map(fn (int $id): stdClass => $externals[$id], $pool->externalIds[$ref] ?? []);
            $theirCases = array_merge([], ...array_map(fn (stdClass $twin): array => $cases[(int) $twin->id] ?? [], $twins));
            $theirStudies = $personId === null ? [] : ($studies[$personId] ?? []);
            $entity = $this->entity($ref, $person, $twins, $theirStudies, $theirCases, $user);
            $names = $this->names($person, $twins, $pool->names($ref));
            $known[$ref] = new SheetKnownEntity($entity, $names, array_values(array_diff($frozen[$ref] ?? [], $names)));
        }

        return $known;
    }

    /**
     * @param  list<stdClass>  $twins  the humanitarian records of the same human
     * @param  list<stdClass>  $studies
     * @param  list<stdClass>  $cases
     */
    private function entity(string $ref, ?stdClass $person, array $twins, array $studies, array $cases, User $user): SheetEntity
    {
        $visible = $this->receipts->visible($cases, $user);
        ['receipts' => $receipts, 'hidden' => $hidden] = $this->receipts->of($studies, $cases, $user);
        if ($person === null && $visible === []) {
            return new SheetEntity($ref, '', null, null, null, hiddenReceipt: $hidden, offerable: false);
        }

        $source = $person ?? $twins[0];
        $records = [...$studies, ...$visible];
        $statuses = array_column($records, 'status');
        $nationalId = $source->national_id ?? $source->national_id_raw ?? null;

        return new SheetEntity(
            $ref,
            (string) $source->full_name,
            $nationalId === null ? null : (string) $nationalId,
            $source->governorate_id === null ? null : (int) $source->governorate_id,
            $person === null ? null : (int) $person->id,
            $source->deleted_at !== null,
            $receipts,
            array_intersect($statuses, [
                CaseStudyStatus::Pending->value,
                ExternalCaseStatus::GovernorateApproved->value,
                ExternalCaseStatus::InBatch->value,
            ]) !== [],
            array_intersect($statuses, [CaseStudyStatus::Rejected->value, ExternalCaseStatus::Rejected->value]) !== [],
            $hidden,
        );
    }

    /**
     * The registry's names first, so the current one leads; a deleted person has no name in the pool.
     *
     * @param  list<stdClass>  $twins
     * @param  list<string>  $living
     * @return list<string>
     */
    private function names(?stdClass $person, array $twins, array $living): array
    {
        $names = [
            ...($person === null ? [] : SheetPoolPeople::namesOf($person)),
            ...$living,
            ...array_map(fn (stdClass $twin): string => (string) $twin->search_name, $twins),
        ];

        return array_values(array_unique(array_filter($names, fn (string $name): bool => $name !== '')));
    }

    /**
     * @param  list<stdClass>  $rows
     * @return array<int, list<stdClass>>
     */
    private function grouped(array $rows, string $column): array
    {
        $groups = [];
        foreach ($rows as $row) {
            $groups[(int) $row->{$column}][] = $row;
        }

        return $groups;
    }
}
