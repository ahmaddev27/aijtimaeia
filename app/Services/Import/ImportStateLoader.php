<?php

namespace App\Services\Import;

use App\Enums\IdStatus;
use Illuminate\Support\Facades\DB;

/**
 * Fills ImportState once before the first row, one streamed query per map (docs/DATA_MODEL.md 6.5).
 * Explicit columns only, and the rows are read in chunks so memory stays bounded.
 */
final class ImportStateLoader
{
    private const CHUNK = 5000;

    private const PERSON_COLUMNS = [
        'id', 'national_id', 'national_id_raw', 'id_status', 'full_name', 'search_name', 'gender', 'phone_primary',
        'phone_secondary', 'governorate_id', 'sector_id', 'region_id', 'org_task_id', 'is_verified', 'is_leadership',
        'in_allowance_list', 'deleted_at',
    ];

    public function load(ImportState $state): void
    {
        $this->persons($state);
        $this->sourceRecords($state);
        $this->roles($state);
        $this->exclusions($state);
        $this->reviewKeys($state);
    }

    private function exclusions(ImportState $state): void
    {
        $query = DB::table('person_import_exclusions')->select(['id', 'person_id', 'kind', 'source', 'title_normalized', 'committee_key']);

        foreach ($query->lazyById(self::CHUNK) as $row) {
            $state->exclusions[ImportState::exclusionKey((int) $row->person_id, $row->kind, $row->source, $row->title_normalized, (int) $row->committee_key)] = true;
        }
    }

    private function persons(ImportState $state): void
    {
        foreach (DB::table('persons')->select(self::PERSON_COLUMNS)->lazyById(self::CHUNK) as $row) {
            $person = $this->personFrom($row);
            $state->byId[$person->id] = $person;

            if ($person->nationalId !== null) {
                $state->byNationalId[$person->nationalId] = $person;

                continue;
            }

            $key = ImportState::phoneKey((string) $row->search_name, $person->phonePrimary);
            $key === null || $state->withoutId[$key] = $person;
        }
    }

    private function personFrom(object $row): PersonState
    {
        $person = new PersonState(
            (int) $row->id, (int) $row->id, $row->national_id, $row->national_id_raw, IdStatus::from($row->id_status),
            $row->full_name, $row->gender, $row->phone_primary, $row->phone_secondary,
            $this->nullableInt($row->governorate_id), $this->nullableInt($row->sector_id), $this->nullableInt($row->region_id),
            $this->nullableInt($row->org_task_id), (bool) $row->is_verified, (bool) $row->is_leadership,
            (bool) $row->in_allowance_list, $row->deleted_at !== null,
        );
        $person->setOriginForAll(0);

        return $person;
    }

    private function nullableInt(mixed $value): ?int
    {
        return $value === null ? null : (int) $value;
    }

    private function sourceRecords(ImportState $state): void
    {
        $query = DB::table('source_records')->select(['id', 'source', 'sheet_name', 'row_number', 'row_hash', 'person_id']);

        foreach ($query->lazyById(self::CHUNK) as $row) {
            $personId = $row->person_id === null ? null : (int) $row->person_id;
            $state->sourceByPosition[$row->source.'|'.$row->sheet_name.'|'.$row->row_number] = [(int) $row->id, $row->row_hash, $personId];
            $state->sourceByHash[$row->source.'|'.$row->row_hash] = $personId;
        }
    }

    private function roles(ImportState $state): void
    {
        $query = DB::table('person_roles')->select(['id', 'person_id', 'source', 'title_normalized', 'committee_id']);

        foreach ($query->lazyById(self::CHUNK) as $row) {
            $committee = $row->committee_id === null ? null : (int) $row->committee_id;
            $state->existingRoles[ImportState::roleKey((int) $row->person_id, $row->source, $row->title_normalized, $committee)] = true;
        }
    }

    private function reviewKeys(ImportState $state): void
    {
        foreach (DB::table('data_reviews')->select(['id', 'review_key'])->lazyById(self::CHUNK) as $row) {
            $state->existingReviewKeys[$row->review_key] = true;
        }
    }
}
