<?php

namespace App\Services\CaseStudies;

use App\Models\CaseStudy;
use App\Models\Person;
use App\Repositories\Contracts\CaseStudyListRepository;

/**
 * The rows of the monthly contact sheet: name, national ID, phone and sender, one row per study. The three personal
 * columns come from the live person in one `whereIn` per batch; the sender is the one stored with the study.
 */
class ContactSheetRows
{
    public function __construct(private readonly CaseStudyListRepository $studies) {}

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

        return array_map(fn (CaseStudy $study): array => $this->row($study, $people[$study->person_id] ?? null), $studies);
    }

    /** @return list<string|null> */
    private function row(CaseStudy $study, ?Person $person): array
    {
        return [
            $person?->full_name,
            $person === null ? null : $this->firstFilled($person->national_id, $person->national_id_raw),
            $person === null ? null : $this->firstFilled($person->phone_primary, $person->phone_secondary),
            $study->sender_name,
        ];
    }

    private function firstFilled(?string $first, ?string $second): ?string
    {
        return filled($first) ? $first : (filled($second) ? $second : null);
    }
}
