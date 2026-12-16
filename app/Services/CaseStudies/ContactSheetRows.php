<?php

namespace App\Services\CaseStudies;

use App\Models\CaseStudy;
use App\Models\Person;
use App\Repositories\Contracts\CaseStudyListRepository;
use App\Services\Export\StructureCells;

/**
 * The rows of the monthly contact sheet: name, national ID, phone, governorate, sector, region, task and sender, one
 * row per study. The personal columns come from the live person in one `whereIn` per batch, the four organisational
 * cells from StructureCells; the sender is the one stored with the study.
 */
class ContactSheetRows
{
    public function __construct(
        private readonly CaseStudyListRepository $studies,
        private readonly StructureCells $structure,
    ) {}

    /**
     * @param  iterable<CaseStudy>  $studies  one chunk
     * @return list<list<string|null>>
     */
    public function present(iterable $studies): array
    {
        $studies = is_array($studies) ? $studies : iterator_to_array($studies, false);

        if ($studies === []) {
            return [];
        }

        $people = $this->studies->personContacts(array_values(array_unique(array_map(fn (CaseStudy $s): int => $s->person_id, $studies))));

        $structure = $this->structure->forStudies($studies, $people);

        return array_map(fn (CaseStudy $study, array $cells): array => $this->row($study, $people[$study->person_id] ?? null, $cells), $studies, $structure);
    }

    /**
     * @param  list<string|null>  $structure  governorate, sector, region, task
     * @return list<string|null>
     */
    private function row(CaseStudy $study, ?Person $person, array $structure): array
    {
        return [
            $person?->full_name,
            $person === null ? null : $this->firstFilled($person->national_id, $person->national_id_raw),
            $person === null ? null : $this->firstFilled($person->phone_primary, $person->phone_secondary),
            ...$structure,
            $study->sender_name,
        ];
    }

    private function firstFilled(?string $first, ?string $second): ?string
    {
        return filled($first) ? $first : (filled($second) ? $second : null);
    }
}
