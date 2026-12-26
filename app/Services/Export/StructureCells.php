<?php

namespace App\Services\Export;

use App\Models\CaseStudy;
use App\Models\Person;
use App\Repositories\Contracts\CaseStudyListRepository;
use App\Services\Lookups\LookupMapCache;

/**
 * The four organisational cells every sheet of people ends its person block with (#358): governorate, sector, region
 * and task, always in that order. One rule for every export:
 * - governorate: the record's own `governorate_id` (what the filters and reports read), else the person's;
 * - sector and region: the live person;
 * - task: the record's own `task_title` (a letter may print another role), else the person's task name.
 * Names come from the cached lookup maps, read once per call; people come from one `whereIn` per chunk.
 */
class StructureCells
{
    public const COLUMN_COUNT = 4;

    private const CHUNK = 1000;

    public function __construct(
        private readonly CaseStudyListRepository $studies,
        private readonly LookupMapCache $lookups,
    ) {}

    /**
     * @param  list<CaseStudy>  $studies  one chunk, selected with person_id, governorate_id and task_title
     * @param  array<int, Person>|null  $people  the chunk's people when the caller already loaded them
     * @return list<list<string|null>> one four-cell row per study, in the order given
     */
    public function forStudies(array $studies, ?array $people = null): array
    {
        if ($studies === []) {
            return [];
        }

        $people ??= $this->studies->personContacts(array_values(array_unique(array_map(fn (CaseStudy $s): int => $s->person_id, $studies))));
        $maps = $this->maps();

        return array_map(
            fn (CaseStudy $study): array => $this->cells($maps, $study->governorate_id, $people[$study->person_id] ?? null, $study->task_title),
            $studies,
        );
    }

    /**
     * For a list that has people but no study of its own to read the governorate or the task from.
     *
     * @param  list<int|null>  $personIds  null = nobody of the registry: four empty cells
     * @return list<list<string|null>> one four-cell row per id, in the order given
     */
    public function forPeople(array $personIds): array
    {
        $people = [];

        foreach (array_chunk(array_values(array_unique(array_filter($personIds, is_int(...)))), self::CHUNK) as $ids) {
            $people += $this->studies->personContacts($ids);
        }

        $maps = $this->maps();

        return array_map(
            fn (?int $id): array => $this->cells($maps, null, $id === null ? null : ($people[$id] ?? null), null),
            $personIds,
        );
    }

    /**
     * Humanitarian cases hold the governorate only: their people are not in the registry, so they have no sector,
     * region or task. The three cells stay empty so the columns line up with every other sheet.
     *
     * @return list<string|null>
     */
    public static function governorateOnly(?string $governorate): array
    {
        return [$governorate, null, null, null];
    }

    /**
     * @param  array{governorates: array<int, string>, sectors: array<int, array{0: string, 1: int}>, regions: array<int, array{0: string, 1: int}>, tasks: array<int, string>}  $maps
     * @return list<string|null>
     */
    private function cells(array $maps, ?int $governorateId, ?Person $person, ?string $task): array
    {
        $governorateId ??= $person?->governorate_id;

        return [
            $governorateId === null ? null : ($maps['governorates'][$governorateId] ?? null),
            $person?->sector_id === null ? null : ($maps['sectors'][$person->sector_id][0] ?? null),
            $person?->region_id === null ? null : ($maps['regions'][$person->region_id][0] ?? null),
            filled($task) ? $task : ($person?->org_task_id === null ? null : ($maps['tasks'][$person->org_task_id] ?? null)),
        ];
    }

    /** @return array{governorates: array<int, string>, sectors: array<int, array{0: string, 1: int}>, regions: array<int, array{0: string, 1: int}>, tasks: array<int, string>} */
    private function maps(): array
    {
        return [
            'governorates' => $this->lookups->governorates(),
            'sectors' => $this->lookups->sectors(),
            'regions' => $this->lookups->regions(),
            'tasks' => $this->lookups->orgTasks(),
        ];
    }
}
