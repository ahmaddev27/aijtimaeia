<?php

namespace App\Services\CaseStudies;

use App\Models\CaseStudy;
use App\Repositories\Contracts\CaseStudyListRepository;
use App\Services\Lookups\LookupMapCache;
use App\Support\BusinessTime;
use App\Support\OutgoingNumber;
use Illuminate\Support\Carbon;

/**
 * Turns study rows into what the list, the export and the person's tab show. It is not the show page's presenter.
 *
 * Names come from the cached governorate map and two `whereIn` queries per batch (people, creators), never a
 * JOIN or a query per row. Every amount carries its own currency; amounts are never added together.
 */
class CaseStudyListRows
{
    public function __construct(
        private readonly CaseStudyListRepository $studies,
        private readonly LookupMapCache $lookups,
    ) {}

    /**
     * @param  iterable<CaseStudy>  $studies  one page or one chunk: the name lookups run once for all of it
     * @return list<array<string, mixed>>
     */
    public function present(iterable $studies): array
    {
        $studies = is_array($studies) ? $studies : iterator_to_array($studies, false);

        if ($studies === []) {
            return [];
        }

        $people = $this->studies->personNames(array_values(array_unique(array_map(fn (CaseStudy $s): int => $s->person_id, $studies))));
        $creators = $this->studies->creatorNames(array_values(array_unique(array_filter(array_map(fn (CaseStudy $s): ?int => $s->created_by, $studies)))));
        $governorates = $this->lookups->governorates();

        return array_map(fn (CaseStudy $study): array => $this->row($study, [
            'person' => $people[$study->person_id] ?? null,
            'creator' => $study->created_by === null ? null : ($creators[$study->created_by] ?? null),
            'governorate' => $study->governorate_id === null ? null : ($governorates[$study->governorate_id] ?? null),
        ]), $studies);
    }

    /**
     * @param  array{person: ?string, creator: ?string, governorate: ?string}  $names
     * @return array<string, mixed>
     */
    private function row(CaseStudy $study, array $names): array
    {
        return [
            'id' => $study->id,
            'number' => (new OutgoingNumber($study->outgoing_number, $study->outgoing_year))->display(),
            'person_id' => $study->person_id,
            'person_name' => $names['person'],
            'letter_date' => Carbon::parse($study->letter_date)->format('d-m-Y'),
            'governorate_id' => $study->governorate_id,
            'governorate' => $names['governorate'],
            'amount' => $study->amount,
            'currency' => $study->currency?->value,
            'currency_label' => $study->currency?->label(),
            'status' => ['value' => $study->status->value, 'label' => $study->status->label()],
            'sender' => $study->sender_name,
            'creator' => $names['creator'],
            'created_at' => $study->created_at === null ? null : BusinessTime::fromUtc($study->created_at)->format('Y-m-d H:i'),
        ];
    }
}
