<?php

namespace App\Repositories\Contracts;

use App\Enums\LookupType;
use Illuminate\Support\Collection;

/** The queries behind ApplyLookupAliasJob: open "unresolved value" reviews and the people they point at. */
interface LookupApplyRepository
{
    /** @return array{0: int, 1: int}|null smallest and largest id of the open reviews for the type */
    public function reviewIdBounds(LookupType $type): ?array;

    /**
     * Open lookup_unresolved reviews of the type that have a person, with ids from $from to $to.
     *
     * @return Collection<int, object{id: int, person_id: int, incoming_value: ?string, incoming_source: ?string}>
     */
    public function reviewBatch(LookupType $type, int $from, int $to): Collection;

    /**
     * @param  list<int>  $ids
     * @return Collection<int, object{id: int, governorate_id: ?int, sector_id: ?int, region_id: ?int, org_task_id: ?int}>
     */
    public function persons(array $ids): Collection;

    /**
     * Sets the lookup column on people that still have it empty, and fills the implied parent columns when empty.
     *
     * @param  list<int>  $personIds
     * @param  array<string, int>  $implied
     */
    public function fillPersons(LookupType $type, array $personIds, int $targetId, array $implied): void;

    /** @param list<array{person_id: int, source: string}> $roles */
    public function addCommitteeRoles(array $roles, int $committeeId): void;

    /** @param list<int> $reviewIds */
    public function resolveReviews(array $reviewIds, string $note): void;
}
