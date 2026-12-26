<?php

namespace App\Services\SheetCheck;

use App\Enums\CaseStudyStatus;
use App\Enums\ExternalCaseStatus;
use App\Enums\Permission;
use App\Models\User;
use App\Repositories\Contracts\SheetCheckRepository;
use App\Support\BusinessTime;
use App\Support\GovernorateAccess;
use App\Support\OutgoingNumber;
use Carbon\CarbonImmutable;
use stdClass;

/**
 * The people worth looking at, with their records, as this user may see them. One read of the humanitarian cases and a
 * decision in PHP, instead of a scoped read and a second one for what exists outside the scope.
 */
final class SheetEntityFinder
{
    public function __construct(private readonly SheetCheckRepository $repository) {}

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
        $visible = array_values(array_filter($cases, fn (stdClass $case): bool => $this->visible($case, $user)));
        $hidden = count($this->paid($cases)) > count($this->paid($visible));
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
            $this->receipts($studies, $visible),
            array_intersect($statuses, [
                CaseStudyStatus::Pending->value,
                ExternalCaseStatus::GovernorateApproved->value,
                ExternalCaseStatus::InBatch->value,
            ]) !== [],
            array_intersect($statuses, [CaseStudyStatus::Rejected->value, ExternalCaseStatus::Rejected->value]) !== [],
            $hidden,
        );
    }

    private function visible(stdClass $case, User $user): bool
    {
        return $user->can(Permission::ExternalCasesView->value)
            && GovernorateAccess::permits($user, Permission::ExternalCasesAllGovernorates, (int) $case->governorate_id);
    }

    /**
     * @param  list<stdClass>  $records  studies or cases: «disbursed» is the same word for both
     * @return list<stdClass>
     */
    private function paid(array $records): array
    {
        return array_values(array_filter($records, fn (stdClass $record): bool => $record->status === CaseStudyStatus::Disbursed->value));
    }

    /**
     * @param  list<stdClass>  $studies
     * @param  list<stdClass>  $cases
     * @return list<SheetReceipt> oldest first
     */
    private function receipts(array $studies, array $cases): array
    {
        $receipts = [
            ...array_map(fn (stdClass $study): SheetReceipt => $this->receipt(SheetReceipt::STUDY, $study), $this->paid($studies)),
            ...array_map(fn (stdClass $case): SheetReceipt => $this->receipt(SheetReceipt::EXTERNAL, $case), $this->paid($cases)),
        ];
        usort($receipts, fn (SheetReceipt $a, SheetReceipt $b): int => [$a->date, $a->id] <=> [$b->date, $b->id]);

        return $receipts;
    }

    private function receipt(string $type, stdClass $record): SheetReceipt
    {
        $paidAt = $record->disbursed_at;

        return new SheetReceipt(
            $type,
            (int) $record->id,
            (new OutgoingNumber((int) $record->outgoing_number, (int) $record->outgoing_year))->display(),
            $paidAt === null ? null : BusinessTime::fromUtc(CarbonImmutable::parse((string) $paidAt, 'UTC'))->toDateString(),
            $record->amount === null ? null : (string) $record->amount,
            $record->currency === null ? null : (string) $record->currency,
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
