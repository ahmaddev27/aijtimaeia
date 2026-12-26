<?php

namespace App\Repositories\Contracts;

use stdClass;

/**
 * The reads of the sheet check, as plain rows with explicit columns. Every method is set-based: none is called per
 * row of the sheet. «Paid» means a live row with status disbursed.
 */
interface SheetCheckRepository
{
    /**
     * One step of the pass over the registry, soft-deleted people included (their raw ID still has to be found).
     *
     * @return list<stdClass> id, search_name, other_names (JSON text), national_id_raw, deleted_at; ordered by id
     */
    public function registryNames(int $afterId, int $limit): array;

    /**
     * One step of the pass over the living humanitarian people.
     *
     * @return list<stdClass> id, national_id, search_name; ordered by id
     */
    public function externalNames(int $afterId, int $limit): array;

    /**
     * @param  list<string>  $nationalIds
     * @return list<stdClass> id, national_id, national_id_raw, full_name, search_name, other_names, governorate_id, deleted_at; soft-deleted included
     */
    public function personsByNationalIds(array $nationalIds): array;

    /**
     * @param  list<int>  $ids
     * @return list<stdClass> the columns of personsByNationalIds(); soft-deleted included
     */
    public function personsByIds(array $ids): array;

    /**
     * @param  list<string>  $nationalIds
     * @return list<stdClass> id, national_id, full_name, search_name, governorate_id, deleted_at; soft-deleted included
     */
    public function externalPersonsByNationalIds(array $nationalIds): array;

    /**
     * @param  list<int>  $ids
     * @return list<stdClass> the columns of externalPersonsByNationalIds(); soft-deleted included
     */
    public function externalPersonsByIds(array $ids): array;

    /**
     * The live studies of those people, every status.
     *
     * @param  list<int>  $personIds
     * @return list<stdClass> id, person_id, status, outgoing_number, outgoing_year, amount, currency, disbursed_at
     */
    public function studiesOf(array $personIds): array;

    /**
     * The live humanitarian cases of those people, every status and governorate: who may see them is decided by the caller.
     *
     * @param  list<int>  $externalPersonIds
     * @return list<stdClass> id, external_person_id, governorate_id, status, outgoing_number, outgoing_year, amount, currency, disbursed_at
     */
    public function externalCasesOf(array $externalPersonIds): array;

    /** @return list<stdClass> person_id, full_name and national_id as frozen in each paid study */
    public function paidStudies(): array;

    /** @return list<stdClass> external_person_id, full_name and national_id as frozen in each paid case */
    public function paidExternalCases(): array;
}
