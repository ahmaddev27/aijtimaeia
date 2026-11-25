<?php

namespace App\Repositories\Eloquent;

use App\Enums\DataReviewStatus;
use App\Enums\DataReviewType;
use App\Models\DataReview;
use App\Models\Person;
use App\Models\PersonRole;
use App\Repositories\Contracts\PersonReportRepository;
use Closure;
use Illuminate\Database\Eloquent\Builder;

/**
 * Soft-deleted people are excluded without reading the whole table: the count of everybody comes from a
 * covering index, and the few soft-deleted people (idx_persons_is_deleted) are subtracted from it.
 */
class EloquentPersonReportRepository implements PersonReportRepository
{
    private const UNLINKED = ['governorate' => 'governorate_id', 'sector' => 'sector_id', 'region' => 'region_id', 'org_task' => 'org_task_id'];

    // idx_persons_structure (covering, GROUP BY), or idx_persons_sector when only a sector is chosen
    public function structureCounts(?int $governorateId, ?int $sectorId): array
    {
        return $this->active(['governorate_id', 'sector_id', 'region_id'], function (Builder $query) use ($governorateId, $sectorId): void {
            $query->when($governorateId !== null, fn (Builder $q) => $q->where('governorate_id', $governorateId))
                ->when($sectorId !== null, fn (Builder $q) => $q->where('sector_id', $sectorId));
        });
    }

    // idx_persons_org_task (covering), or idx_persons_structure with a governorate
    public function taskCounts(?int $governorateId): array
    {
        return $this->active(['org_task_id'], $this->inGovernorate($governorateId));
    }

    // idx_persons_is_leadership
    public function leadershipCount(?int $governorateId): int
    {
        return $this->flagCount('is_leadership', $governorateId);
    }

    // idx_persons_in_allowance
    public function allowanceCount(?int $governorateId): int
    {
        return $this->flagCount('in_allowance_list', $governorateId);
    }

    // idx_person_roles_committee, forced: most roles carry a committee, so the optimizer would prefer a table scan.
    public function committeeCounts(?int $governorateId, ?int $committeeId): array
    {
        $rows = PersonRole::query()
            ->from('person_roles', 'pr')
            ->forceIndex('idx_person_roles_committee')
            ->join('persons as p', 'p.id', '=', 'pr.person_id')
            ->whereNull('p.deleted_at')
            ->whereNotNull('pr.committee_id')
            ->when($governorateId !== null, fn (Builder $q) => $q->where('p.governorate_id', $governorateId))
            ->when($committeeId !== null, fn (Builder $q) => $q->where('pr.committee_id', $committeeId))
            ->groupBy('pr.committee_id')
            ->selectRaw('pr.committee_id as committee_id, COUNT(DISTINCT pr.person_id) as total')
            ->toBase()
            ->get();

        return $rows->mapWithKeys(fn (object $row): array => [(int) $row->committee_id => (int) $row->total])->all();
    }

    // idx_persons_id_status (covering), or idx_persons_structure with a governorate
    public function idStatusCounts(?int $governorateId): array
    {
        $counts = [];

        foreach ($this->active(['id_status'], $this->inGovernorate($governorateId)) as $row) {
            $counts[(string) $row['id_status']] = $row['total'];
        }

        return $counts;
    }

    // `IS NULL` on idx_persons_structure, idx_persons_sector, idx_persons_region or idx_persons_org_task
    public function unlinkedCounts(?int $governorateId): array
    {
        $counts = [];

        foreach (self::UNLINKED as $key => $column) {
            $rows = $this->active([], fn (Builder $query) => $this->unlinkedScope($query, $column, $governorateId));
            $counts[$key] = $rows[0]['total'] ?? 0;
        }

        return $counts;
    }

    // An item with no person belongs to no governorate: it is counted without a governorate filter and never with one
    // (the report's footnote says so; keep both in step).
    // idx_data_reviews_status_type, and idx_data_reviews_person with a governorate. Without one, the items of
    // soft-deleted people (idx_persons_is_deleted, idx_data_reviews_person) are subtracted, as in active().
    public function reviewCounts(?int $governorateId, ?DataReviewType $type, ?DataReviewStatus $status): array
    {
        $filtered = fn (): Builder => DataReview::query()
            ->when($type !== null, fn (Builder $q) => $q->where('type', $type))
            ->when($status !== null, fn (Builder $q) => $q->where('status', $status));
        $everybody = $this->reviewTally($filtered()
            ->when($governorateId !== null, fn (Builder $q) => $q->whereIn('person_id', Person::query()->select('id')->where('governorate_id', $governorateId))));
        $deleted = $governorateId === null
            ? $this->reviewTally($filtered()->whereIn('person_id', Person::withTrashed()->select('id')->whereRaw('(deleted_at IS NOT NULL) = 1')))
            : [];
        $rows = [];

        foreach ($everybody as $key => $row) {
            $row['total'] = max(0, $row['total'] - ($deleted[$key]['total'] ?? 0));
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * @param  Builder<DataReview>  $query
     * @return array<string, array{type: string, status: string, total: int}>
     */
    private function reviewTally(Builder $query): array
    {
        return $query->groupBy('type', 'status')
            ->selectRaw('type, status, COUNT(*) as total')
            ->toBase()
            ->get()
            ->mapWithKeys(fn (object $row): array => [$row->type.'|'.$row->status => ['type' => (string) $row->type, 'status' => (string) $row->status, 'total' => (int) $row->total]])
            ->all();
    }

    /**
     * Within a governorate every person is linked to it, so its row counts the people whose sector or region is not
     * linked; the other rows count their own NULL values inside the governorate.
     *
     * @param  Builder<Person>  $query
     */
    private function unlinkedScope(Builder $query, string $column, ?int $governorateId): void
    {
        if ($governorateId === null) {
            $query->whereNull($column);

            return;
        }

        $query->where('governorate_id', $governorateId);
        $column === 'governorate_id'
            ? $query->where(fn (Builder $q) => $q->whereNull('sector_id')->orWhereNull('region_id'))
            : $query->whereNull($column);
    }

    private function flagCount(string $column, ?int $governorateId): int
    {
        $rows = $this->active([], function (Builder $query) use ($column, $governorateId): void {
            $query->where($column, true)->when($governorateId !== null, fn (Builder $q) => $q->where('governorate_id', $governorateId));
        });

        return $rows[0]['total'] ?? 0;
    }

    /** @return Closure(Builder<Person>): void */
    private function inGovernorate(?int $governorateId): Closure
    {
        return function (Builder $query) use ($governorateId): void {
            $query->when($governorateId !== null, fn (Builder $q) => $q->where('governorate_id', $governorateId));
        };
    }

    /**
     * Active people grouped by $columns (none: one row with only the total). Groups with no active person are dropped.
     *
     * @param  list<string>  $columns
     * @param  Closure(Builder<Person>): void  $scope
     * @return list<array<string, mixed>>
     */
    private function active(array $columns, Closure $scope): array
    {
        $everybody = $this->tally($columns, $scope, deleted: false);
        $deleted = $this->tally($columns, $scope, deleted: true);
        $rows = [];

        foreach ($everybody as $key => $row) {
            $row['total'] = max(0, $row['total'] - ($deleted[$key]['total'] ?? 0));
            $row['total'] > 0 && $rows[] = $row;
        }

        return $rows;
    }

    /**
     * @param  list<string>  $columns
     * @param  Closure(Builder<Person>): void  $scope
     * @return array<string, array<string, mixed>>
     */
    private function tally(array $columns, Closure $scope, bool $deleted): array
    {
        $query = Person::withTrashed();
        $scope($query);
        // The exact expression of the functional index idx_persons_is_deleted.
        $deleted && $query->whereRaw('(deleted_at IS NOT NULL) = 1');
        $columns !== [] && $query->select($columns)->groupBy($columns);

        return $query->selectRaw('COUNT(*) as total')->toBase()->get()
            ->mapWithKeys(fn (object $row): array => [$this->groupKey($row, $columns) => $this->normalized($row, $columns)])
            ->all();
    }

    /** @param  list<string>  $columns */
    private function groupKey(object $row, array $columns): string
    {
        return implode('|', array_map(fn (string $column): string => (string) ($row->{$column} ?? ''), $columns));
    }

    /**
     * @param  list<string>  $columns
     * @return array<string, mixed>
     */
    private function normalized(object $row, array $columns): array
    {
        $values = [];

        foreach ($columns as $column) {
            $values[$column] = is_numeric($row->{$column}) ? (int) $row->{$column} : $row->{$column};
        }

        return $values + ['total' => (int) $row->total];
    }
}
