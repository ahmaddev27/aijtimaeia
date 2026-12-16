<?php

namespace App\Services\CaseStudies;

use App\Enums\ListDateBasis;
use App\Models\CaseStudy;
use App\Models\Person;
use App\Repositories\Contracts\CaseStudyListRepository;
use App\Services\Export\StructureCells;
use App\Support\ArabicDate;
use App\Support\BusinessTime;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * The rows of the monthly contact sheet: name, national ID, phone, governorate, sector, region, task, amount, currency,
 * weekday, date and sender, one row per study. The personal columns come from the live person in one `whereIn` per batch, the four organisational
 * cells from StructureCells; the sender is the one stored with the study. The amount and currency are the study's own, in two cells, never
 * added together. The weekday and the date are read from the date that puts the study in the month (the basis the
 * caller passes), in business time.
 */
class ContactSheetRows
{
    public function __construct(
        private readonly CaseStudyListRepository $studies,
        private readonly StructureCells $structure,
    ) {}

    /**
     * @param  iterable<CaseStudy>  $studies  one chunk
     * @param  ListDateBasis  $basis  the date column that decides the month, the same for every row
     * @return list<list<scalar|null>>
     */
    public function present(iterable $studies, ListDateBasis $basis): array
    {
        $studies = is_array($studies) ? $studies : iterator_to_array($studies, false);

        if ($studies === []) {
            return [];
        }

        $people = $this->studies->personContacts(array_values(array_unique(array_map(fn (CaseStudy $s): int => $s->person_id, $studies))));

        $structure = $this->structure->forStudies($studies, $people);

        return array_map(fn (CaseStudy $study, array $cells): array => $this->row($study, $people[$study->person_id] ?? null, $cells, $basis), $studies, $structure);
    }

    /**
     * @param  list<string|null>  $structure  governorate, sector, region, task
     * @return list<scalar|null>
     */
    private function row(CaseStudy $study, ?Person $person, array $structure, ListDateBasis $basis): array
    {
        return [
            $person?->full_name,
            $person === null ? null : $this->firstFilled($person->national_id, $person->national_id_raw),
            $person === null ? null : $this->firstFilled($person->phone_primary, $person->phone_secondary),
            ...$structure,
            $study->amount === null ? null : (float) $study->amount,
            $study->currency?->label(),
            ...$this->dayAndDate($this->moment($study, $basis)),
            $study->sender_name,
        ];
    }

    /** @return list<string|null> weekday name and dd-mm-yyyy */
    private function dayAndDate(?CarbonInterface $moment): array
    {
        return $moment === null ? [null, null] : [ArabicDate::dayName($moment), ArabicDate::date($moment)];
    }

    /** A letter date is a plain date, read as that day in business time; the other bases are UTC instants. */
    private function moment(CaseStudy $study, ListDateBasis $basis): ?CarbonInterface
    {
        return match ($basis) {
            ListDateBasis::DisbursedAt => $study->disbursed_at,
            ListDateBasis::RejectedAt => $study->rejected_at,
            default => CarbonImmutable::createFromFormat('Y-m-d', $study->letter_date->format('Y-m-d'), BusinessTime::zone())->startOfDay(),
        };
    }

    private function firstFilled(?string $first, ?string $second): ?string
    {
        return filled($first) ? $first : (filled($second) ? $second : null);
    }
}
