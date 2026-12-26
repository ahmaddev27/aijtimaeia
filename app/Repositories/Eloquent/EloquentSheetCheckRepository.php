<?php

namespace App\Repositories\Eloquent;

use App\Enums\CaseStudyStatus;
use App\Enums\ExternalCaseStatus;
use App\Models\CaseStudy;
use App\Models\ExternalCase;
use App\Models\ExternalPerson;
use App\Models\Person;
use App\Repositories\Contracts\SheetCheckRepository;
use Closure;
use Illuminate\Database\Query\Builder;
use stdClass;

final class EloquentSheetCheckRepository implements SheetCheckRepository
{
    private const CHUNK = 1000;

    private const PERSON_COLUMNS = [
        'id', 'national_id', 'national_id_raw', 'full_name', 'search_name', 'other_names', 'governorate_id', 'deleted_at',
    ];

    private const EXTERNAL_PERSON_COLUMNS = ['id', 'national_id', 'full_name', 'search_name', 'governorate_id', 'deleted_at'];

    private const RECORD_COLUMNS = ['id', 'status', 'outgoing_number', 'outgoing_year', 'amount', 'currency', 'disbursed_at'];

    /** Only the two frozen fields leave the database, never the whole snapshot. */
    private const FROZEN_COLUMNS = "JSON_UNQUOTE(JSON_EXTRACT(person_snapshot, '$.full_name')) as full_name, "
        ."JSON_UNQUOTE(JSON_EXTRACT(person_snapshot, '$.national_id')) as national_id";

    public function registryNames(int $afterId, int $limit): array
    {
        return $this->keyset(
            Person::withTrashed()->toBase()->select(['id', 'search_name', 'other_names', 'national_id_raw', 'deleted_at']),
            $afterId,
            $limit,
        );
    }

    public function externalNames(int $afterId, int $limit): array
    {
        return $this->keyset(ExternalPerson::query()->toBase()->select(['id', 'national_id', 'search_name']), $afterId, $limit);
    }

    public function personsByNationalIds(array $nationalIds): array
    {
        return $this->chunked(array_map(strval(...), $nationalIds), fn (array $chunk): Builder => Person::withTrashed()
            ->toBase()->select(self::PERSON_COLUMNS)->whereIn('national_id', $chunk));
    }

    public function personsByIds(array $ids): array
    {
        return $this->chunked($ids, fn (array $chunk): Builder => Person::withTrashed()
            ->toBase()->select(self::PERSON_COLUMNS)->whereIn('id', $chunk));
    }

    public function externalPersonsByNationalIds(array $nationalIds): array
    {
        return $this->chunked(array_map(strval(...), $nationalIds), fn (array $chunk): Builder => ExternalPerson::withTrashed()
            ->toBase()->select(self::EXTERNAL_PERSON_COLUMNS)->whereIn('national_id', $chunk));
    }

    public function externalPersonsByIds(array $ids): array
    {
        return $this->chunked($ids, fn (array $chunk): Builder => ExternalPerson::withTrashed()
            ->toBase()->select(self::EXTERNAL_PERSON_COLUMNS)->whereIn('id', $chunk));
    }

    public function studiesOf(array $personIds): array
    {
        return $this->chunked($personIds, fn (array $chunk): Builder => CaseStudy::query()
            ->toBase()->select([...self::RECORD_COLUMNS, 'person_id'])->whereIn('person_id', $chunk));
    }

    public function externalCasesOf(array $externalPersonIds): array
    {
        return $this->chunked($externalPersonIds, fn (array $chunk): Builder => ExternalCase::query()
            ->toBase()->select([...self::RECORD_COLUMNS, 'external_person_id', 'governorate_id'])->whereIn('external_person_id', $chunk));
    }

    public function paidStudies(): array
    {
        return $this->rows(CaseStudy::query()
            ->toBase()->select('person_id')->selectRaw(self::FROZEN_COLUMNS)
            ->where('status', CaseStudyStatus::Disbursed->value));
    }

    public function paidExternalCases(): array
    {
        return $this->rows(ExternalCase::query()
            ->toBase()->select('external_person_id')->selectRaw(self::FROZEN_COLUMNS)
            ->where('status', ExternalCaseStatus::Disbursed->value));
    }

    /** @return list<stdClass> */
    private function keyset(Builder $query, int $afterId, int $limit): array
    {
        return $this->rows($query->where('id', '>', $afterId)->orderBy('id')->limit($limit));
    }

    /**
     * One statement per thousand values; none for an empty list.
     *
     * @param  array<int, int|string>  $values
     * @param  Closure(array<int, int|string>): Builder  $query
     * @return list<stdClass>
     */
    private function chunked(array $values, Closure $query): array
    {
        $rows = [];
        foreach (array_chunk($values, self::CHUNK) as $chunk) {
            array_push($rows, ...$this->rows($query($chunk)));
        }

        return $rows;
    }

    /** @return list<stdClass> */
    private function rows(Builder $query): array
    {
        return array_values($query->get()->all());
    }
}
