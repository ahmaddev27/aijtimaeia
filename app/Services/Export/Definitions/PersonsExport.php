<?php

namespace App\Services\Export\Definitions;

use App\Enums\CaseStudyStatus;
use App\Enums\Gender;
use App\Enums\IdStatus;
use App\Enums\Permission;
use App\Enums\PersonSource;
use App\Enums\SearchType;
use App\Models\User;
use App\Repositories\Contracts\PersonSearchRepository;
use App\Services\Export\ExcelOnlyDefinition;
use App\Services\Export\ExportCriteria;
use App\Services\Export\PersonExportColumns;
use App\Services\Lookups\LookupMapCache;
use App\Services\Persons\ColumnPreferenceService;
use App\Services\Search\PersonSearchCriteria;
use App\Services\Search\PersonSearchFilters;
use App\Services\Search\SearchQueryClassifier;
use Generator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Every person a search matches (FR-EXP-01): the search criteria and the user's visible columns, read in batches of
 * 1000 by `id` (keyset, never OFFSET), so rows come out in `id` order whatever the page's sort. Names come from the
 * cached lookup maps.
 */
final class PersonsExport extends ExcelOnlyDefinition
{
    public const KEY = 'persons';

    public const BATCH_SIZE = 1000;

    public function __construct(
        private readonly PersonSearchRepository $people,
        private readonly LookupMapCache $lookups,
        private readonly SearchQueryClassifier $classifier,
        private readonly ColumnPreferenceService $preferences,
    ) {}

    public function key(): string
    {
        return self::KEY;
    }

    public function title(): string
    {
        return (string) __('export.persons_title');
    }

    public function fileStem(): string
    {
        return 'persons';
    }

    public function permissions(): array
    {
        return [Permission::PersonsExport->value];
    }

    /** The search filters, without paging and sorting. */
    public function rules(): array
    {
        $id = ['nullable', 'integer', 'min:1'];

        return [
            'q' => ['nullable', 'string', 'max:100'],
            'governorate_id' => $id,
            'sector_id' => $id,
            'region_id' => $id,
            'org_task_id' => $id,
            'committee_id' => $id,
            'is_leadership' => ['nullable', 'boolean'],
            'in_allowance_list' => ['nullable', 'boolean'],
            'id_status' => ['nullable', Rule::enum(IdStatus::class)],
            'is_verified' => ['nullable', 'boolean'],
            'gender' => ['nullable', Rule::enum(Gender::class)],
            'source' => ['nullable', Rule::enum(PersonSource::class)],
            // Ignored without case_studies.view (see filtersFrom), so a bad value is no reason for a 422 either.
            'case_study_status' => $this->mayFilterByCaseStudy() ? ['nullable', Rule::enum(CaseStudyStatus::class)] : ['nullable'],
        ];
    }

    private function mayFilterByCaseStudy(): bool
    {
        return (bool) auth()->user()?->can(Permission::CaseStudiesView->value);
    }

    public function criteria(array $input, User $user): ExportCriteria
    {
        $search = new PersonSearchCriteria($this->classifier->classify($input['q'] ?? null), $this->filtersFrom($input, $user));
        $this->assertExportable($search);

        return $this->forSearch($search, PersonExportColumns::for($this->preferences->visibleFor($user), $this->lookups));
    }

    public function forSearch(PersonSearchCriteria $search, PersonExportColumns $columns): ExportCriteria
    {
        return new ExportCriteria(query: $search, columns: $columns);
    }

    public function columns(ExportCriteria $criteria): array
    {
        return $this->exportColumns($criteria)->headings();
    }

    public function columnKeys(ExportCriteria $criteria): array
    {
        return $this->exportColumns($criteria)->keys;
    }

    public function textColumns(ExportCriteria $criteria): array
    {
        return $this->exportColumns($criteria)->textColumns();
    }

    public function filterLines(ExportCriteria $criteria): array
    {
        $search = $this->search($criteria);
        $lines = [];
        if ($search->query->value !== '') {
            $lines[] = __('export.person_filters.q').' '.$search->query->value;
        }
        foreach ($search->filters->toArray() as $key => $value) {
            $lines[] = __("export.person_filters.$key").' '.$this->filterValue($key, $value);
        }

        return $lines;
    }

    /** The free text is kept as itself only so the logger can store its length. */
    public function auditFilters(ExportCriteria $criteria): array
    {
        $search = $this->search($criteria);
        $filters = array_map(fn (mixed $value): bool => true, $search->filters->toArray());

        return ($search->query->value !== '' ? ['q' => $search->query->value] : []) + $filters;
    }

    /** @return Generator<int, list<scalar|null>> */
    public function rows(ExportCriteria $criteria): iterable
    {
        $search = $this->search($criteria);
        $columns = $this->exportColumns($criteria);
        $afterId = 0;

        do {
            $batch = $this->people->exportBatch($search, $afterId, self::BATCH_SIZE);

            foreach ($batch as $person) {
                yield $columns->row($person);
                $afterId = $person->id;
            }
        } while (count($batch) === self::BATCH_SIZE);
    }

    private function search(ExportCriteria $criteria): PersonSearchCriteria
    {
        /** @var PersonSearchCriteria */
        return $criteria->query;
    }

    private function exportColumns(ExportCriteria $criteria): PersonExportColumns
    {
        /** @var PersonExportColumns */
        return $criteria->columns;
    }

    /** @param  array<string, mixed>  $input */
    private function filtersFrom(array $input, User $user): PersonSearchFilters
    {
        $id = fn (string $key): ?int => filled($input[$key] ?? null) ? (int) $input[$key] : null;
        $flag = fn (string $key): bool => filter_var($input[$key] ?? false, FILTER_VALIDATE_BOOLEAN);

        return new PersonSearchFilters(
            $id('governorate_id'),
            $id('sector_id'),
            $id('region_id'),
            $id('org_task_id'),
            $id('committee_id'),
            $flag('is_leadership'),
            $flag('in_allowance_list'),
            IdStatus::tryFrom((string) ($input['id_status'] ?? '')),
            filled($input['is_verified'] ?? null) ? $flag('is_verified') : null,
            Gender::tryFrom((string) ($input['gender'] ?? '')),
            PersonSource::tryFrom((string) ($input['source'] ?? '')),
            // Ignored without case_studies.view, like the search screen.
            $user->can(Permission::CaseStudiesView->value) ? CaseStudyStatus::tryFrom((string) ($input['case_study_status'] ?? '')) : null,
        );
    }

    /** @throws ValidationException the search text is unusable, a secondary filter stands alone, or nothing is chosen */
    private function assertExportable(PersonSearchCriteria $search): void
    {
        $type = $search->query->type;
        $filters = $search->filters;

        $message = match (true) {
            $type->isRejected() => __("persons.errors.{$type->value}"),
            $filters->hasSecondaryFilter() && $type === SearchType::None && ! $filters->hasIndexedFilter() => __('persons.errors.secondary_filter_alone'),
            $search->isEmpty() => __('export.errors.nothing_to_export'),
            default => null,
        };

        $message === null || throw ValidationException::withMessages(['q' => $message]);
    }

    private function filterValue(string $key, mixed $value): string
    {
        return match ($key) {
            'governorate_id' => $this->lookups->governorates()[$value] ?? (string) $value,
            'sector_id' => $this->lookups->sectors()[$value][0] ?? (string) $value,
            'region_id' => $this->lookups->regions()[$value][0] ?? (string) $value,
            'org_task_id' => $this->lookups->orgTasks()[$value] ?? (string) $value,
            'committee_id' => $this->lookups->committees()[$value] ?? (string) $value,
            'gender' => Gender::from($value)->label(),
            'id_status' => IdStatus::from($value)->label(),
            'source' => PersonSource::from($value)->label(),
            'case_study_status' => CaseStudyStatus::from($value)->label(),
            default => (string) __($value ? 'export.yes' : 'export.no'),
        };
    }
}
