<?php

namespace App\Services\Import;

use App\Enums\RoleSource;

/**
 * The in-memory maps the merge works on, loaded once before the first row (docs/DATA_MODEL.md 6.5).
 * Holds ids and normalized keys only; nothing here is ever printed or logged.
 */
final class ImportState
{
    /** @var array<string, PersonState> national_id => person (soft-deleted people included) */
    public array $byNationalId = [];

    /** @var array<int, PersonState> real id => person, for the people loaded from the database */
    public array $byId = [];

    /** @var array<string, PersonState> "search_name|phone_primary" => person, people without a national id */
    public array $withoutId = [];

    /** @var array<string, array{0: int, 1: string, 2: ?int}> position => [source_record id, row_hash, person id] */
    public array $sourceByPosition = [];

    /** @var array<string, int|null> row_hash => person id (rows that may have moved) */
    public array $sourceByHash = [];

    /** @var array<string, true> "person ref|source|title_normalized|committee id" */
    public array $existingRoles = [];

    /** @var array<string, true> "person id|kind|source|title_normalized|committee id": what a user removed by hand (#198) */
    public array $exclusions = [];

    /** @var array<string, true> */
    public array $existingReviewKeys = [];

    /** @var array<string, string> "source|sheet|national id" => name key of the first row that carried it */
    public array $seenInSheet = [];

    /** @var array<string, true> "source|sheet|national id" counted as a duplicate group */
    public array $duplicateCounted = [];

    /** @var array<string, string> source value => file basename */
    public array $files = [];

    private int $nextRef = -1;

    public function nextTempRef(): int
    {
        return $this->nextRef--;
    }

    public static function positionKey(RoleSource $source, string $sheet, int $row): string
    {
        return $source->value.'|'.$sheet.'|'.$row;
    }

    public static function phoneKey(string $searchName, ?string $phone): ?string
    {
        return $searchName === '' || $phone === null || $phone === '' ? null : $searchName.'|'.$phone;
    }

    public static function exclusionKey(int $personRef, string $kind, string $source = '', string $titleNormalized = '', ?int $committeeId = null): string
    {
        return $personRef.'|'.$kind.'|'.$source.'|'.$titleNormalized.'|'.($committeeId ?? 0);
    }

    public static function roleKey(int $personRef, string $source, string $titleNormalized, ?int $committeeId): string
    {
        return $personRef.'|'.$source.'|'.$titleNormalized.'|'.($committeeId ?? 0);
    }
}
