<?php

namespace App\Repositories\Eloquent;

use App\Enums\CaseStudyStatus;
use App\Enums\IdStatus;
use App\Models\BudgetFund;
use App\Models\CaseStudy;
use App\Models\CaseStudyImport;
use App\Models\Governorate;
use App\Models\LookupAlias;
use App\Models\Person;
use App\Repositories\Contracts\CaseStudyImportRepository;
use App\Services\Budgets\BudgetMonth;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Json;
use Illuminate\Support\Collection;

class EloquentCaseStudyImportRepository implements CaseStudyImportRepository
{
    private const CHUNK = 1000;

    /** What the snapshot, the field guard and the hierarchy check need of a person. */
    private const PERSON_COLUMNS = [
        'id', 'national_id', 'national_id_raw', 'id_status', 'full_name', 'gender', 'birth_date', 'marital_status', 'address',
        'phone_primary', 'governorate_id', 'sector_id', 'region_id', 'org_task_id', 'deleted_at',
    ];

    /** The columns the audit entry of a created study records, plus the id. */
    private const AUDIT_COLUMNS = [
        'id', 'person_id', 'outgoing_number', 'outgoing_year', 'letter_date', 'family_size', 'housing_type',
        'rent_amount', 'rent_currency', 'status', 'sender_type', 'sender_name',
        'amount', 'currency', 'budget_fund_id', 'budget_governorate_id', 'disbursed_at',
    ];

    public function findByHash(string $sha256): ?CaseStudyImport
    {
        return CaseStudyImport::query()->select(['id', 'file_sha256', 'rows_count', 'created_at'])->where('file_sha256', $sha256)->first();
    }

    public function create(?int $userId, string $sha256, int $rowsCount): CaseStudyImport
    {
        return CaseStudyImport::query()->create(['user_id' => $userId, 'file_sha256' => $sha256, 'rows_count' => $rowsCount]);
    }

    public function personsByNationalIds(array $nationalIds): Collection
    {
        return $nationalIds === [] ? new Collection : $this->personsQuery($nationalIds)->get();
    }

    public function personsByUncheckedIds(array $ids): Collection
    {
        return $ids === [] ? new Collection : $this->uncheckedIdsQuery($ids)->get()->whereNull('national_id')->values();
    }

    /**
     * Read through the few people whose check digit is off, public so the EXPLAIN test runs exactly what the import runs.
     *
     * @param  list<string>  $ids
     * @return Builder<Person>
     */
    public function uncheckedIdsQuery(array $ids): Builder
    {
        return Person::withTrashed()->select(self::PERSON_COLUMNS)
            ->where('id_status', IdStatus::InvalidChecksum->value)
            ->whereIn('national_id_raw', $ids);
    }

    public function lockPersons(array $personIds): Collection
    {
        return $personIds === [] ? new Collection : Person::withTrashed()->select(self::PERSON_COLUMNS)->whereIn('id', $personIds)->orderBy('id')->lockForUpdate()->get();
    }

    /**
     * The people query itself, public so the EXPLAIN test runs exactly what the import runs.
     *
     * @param  list<string>  $nationalIds
     * @return Builder<Person>
     */
    public function personsQuery(array $nationalIds): Builder
    {
        return Person::withTrashed()->select(self::PERSON_COLUMNS)->whereIn('national_id', $nationalIds);
    }

    public function studyCountsByPerson(array $personIds): array
    {
        if ($personIds === []) {
            return [];
        }

        $counts = [];
        foreach ($this->studyCountsQuery($personIds)->get() as $row) {
            $key = (int) $row->getAttribute('person_id');
            $number = (int) $row->getAttribute('total');
            $pending = $row->status === CaseStudyStatus::Pending ? $number : 0;
            $counts[$key] = [
                'pending' => ($counts[$key]['pending'] ?? 0) + $pending,
                'previous' => ($counts[$key]['previous'] ?? 0) + $number - $pending,
            ];
        }

        return $counts;
    }

    /**
     * One grouped query for every person of the file, public so the EXPLAIN test runs exactly what the import runs.
     *
     * @param  list<int>  $personIds
     * @return Builder<CaseStudy>
     */
    public function studyCountsQuery(array $personIds): Builder
    {
        return CaseStudy::query()
            ->selectRaw('person_id, status, count(*) as total')
            ->whereIn('person_id', $personIds)
            ->groupBy('person_id', 'status');
    }

    public function personsWithStudyIn(array $personIds, BudgetMonth $month, bool $lock = false): array
    {
        if ($personIds === []) {
            return [];
        }

        $ids = $this->studiesInMonthQuery($personIds, $month)->when($lock, fn (Builder $query) => $query->lockForUpdate())->pluck('person_id');

        return array_values(array_unique(array_map(intval(...), $ids->all())));
    }

    /**
     * One query for every person of the file, public so the EXPLAIN test runs exactly what the import runs.
     *
     * @param  list<int>  $personIds
     * @return Builder<CaseStudy>
     */
    public function studiesInMonthQuery(array $personIds, BudgetMonth $month): Builder
    {
        return CaseStudy::query()
            ->select('person_id')
            ->whereIn('person_id', $personIds)
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $paid) => $paid
                    ->where('status', CaseStudyStatus::Disbursed->value)
                    ->where('disbursed_at', '>=', $month->startUtc())
                    ->where('disbursed_at', '<', $month->endUtc()))
                ->orWhere(fn (Builder $waiting) => $waiting
                    ->where('status', CaseStudyStatus::Pending->value)
                    ->whereBetween('letter_date', [$month->startDate(), $month->endDate()])));
    }

    public function lookupAliases(): array
    {
        return LookupAlias::query()
            ->get(['type', 'scope_id', 'alias_normalized', 'target_id'])
            ->map(fn (LookupAlias $alias): array => [
                'type' => (string) $alias->type,
                'scope_id' => (int) $alias->scope_id,
                'alias_normalized' => (string) $alias->alias_normalized,
                'target_id' => (int) $alias->target_id,
            ])
            ->all();
    }

    // A handful of rows each: the funds read idx_budget_funds_active_order, the governorates are a few dozen at most.
    public function activeBudgetSources(): array
    {
        return [
            'funds' => BudgetFund::query()->where('is_active', true)->orderBy('sort_order')->orderBy('id')->pluck('name', 'id')->all(),
            'governorates' => Governorate::query()->where('is_active', true)->orderBy('id')->pluck('name', 'id')->all(),
        ];
    }

    public function insertStudies(array $rows): void
    {
        $now = now()->toDateTimeString();

        foreach (array_chunk($rows, self::CHUNK) as $chunk) {
            CaseStudy::query()->insert(array_map(
                fn (array $row): array => [...$row, 'person_snapshot' => Json::encode($row['person_snapshot']), 'created_at' => $now, 'updated_at' => $now],
                $chunk,
            ));
        }
    }

    public function studiesOfImport(int $importId): Collection
    {
        return CaseStudy::query()->select(self::AUDIT_COLUMNS)->where('import_id', $importId)->orderBy('outgoing_number')->get();
    }
}
