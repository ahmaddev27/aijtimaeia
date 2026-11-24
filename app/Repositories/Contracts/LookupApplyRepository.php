<?php

namespace App\Repositories\Contracts;

use App\Enums\LookupType;
use Illuminate\Support\Collection;
use stdClass;

/** The queries behind ApplyLookupAliasJob: open "unresolved value" reviews and the people they point at. */
interface LookupApplyRepository
{
    /** @return array{0: int, 1: int}|null smallest and largest id of the open reviews for the type */
    public function reviewIdBounds(LookupType $type): ?array;

    /**
     * Open lookup_unresolved reviews of the type that have a person, with ids from $from to $to.
     *
     * @return Collection<int, stdClass> rows with id, person_id, incoming_value, incoming_source
     */
    public function reviewBatch(LookupType $type, int $from, int $to): Collection;

    /**
     * @param  list<int>  $ids
     * @return Collection<int|string, stdClass> rows with id, governorate_id, sector_id, region_id, org_task_id, keyed by id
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
