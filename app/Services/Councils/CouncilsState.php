<?php

namespace App\Services\Councils;

use App\Models\Person;
use App\Services\Import\LookupResolver;

/** What the registry already holds about the rows of the file, read in bulk before anything is planned. */
final class CouncilsState
{
    /**
     * @param  array<string, Person>  $people  national id => person, soft-deleted ones included
     * @param  array<int, Person>  $byId  people an earlier run of this list recorded for a row, by person id
     * @param  array<string, list<Person>>  $byName  search name => live people holding exactly that name, oldest first
     * @param  array<string, list<Person>>  $familyMatches  search name => live people with the same first and family name, for names no one holds exactly
     * @param  array<int, true>  $roleHolders  ids of the people who already hold the role of the source
     * @param  array<int, true>  $createdHere  ids of the people an earlier run of this list created
     * @param  array<string, true>  $openedReviews  "person|type|field" of the reviews this list already opened
     * @param  array<string, array{0: string, 1: ?int, 2: ?string}>  $records  "sheet|row" => row hash, person id and how the row was resolved, of the source record
     */
    public function __construct(
        public readonly array $people,
        public readonly array $byId,
        public readonly array $byName,
        public readonly array $familyMatches,
        public readonly array $roleHolders,
        public readonly array $openedReviews,
        public readonly array $createdHere,
        public readonly array $records,
        public readonly LookupResolver $lookups,
    ) {}

    public static function recordKey(string $sheet, int $rowNumber): string
    {
        return $sheet.'|'.$rowNumber;
    }

    public static function reviewKey(int $personId, string $type, string $field): string
    {
        return $personId.'|'.$type.'|'.$field;
    }
}
