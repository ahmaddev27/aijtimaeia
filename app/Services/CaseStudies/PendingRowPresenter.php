<?php

namespace App\Services\CaseStudies;

use App\Models\CaseStudy;
use App\Services\Lookups\LookupMapCache;
use App\Support\BusinessTime;
use App\Support\Money;

/** One queue row for the screen: the person name comes from the study's own snapshot, never from `persons`. */
final class PendingRowPresenter
{
    public function __construct(private readonly LookupMapCache $lookups) {}

    /** @return array<string, mixed> */
    public function present(CaseStudy $study): array
    {
        return [
            'id' => $study->id,
            'number' => self::number($study),
            'person_name' => self::personName($study),
            'proposed' => self::proposed($study),
            'governorate' => $study->governorate_id === null ? null : ($this->lookups->governorates()[$study->governorate_id] ?? null),
            'creator' => $study->creator?->name,
            'created_on' => BusinessTime::fromUtc($study->created_at)->format('d-m-Y'),
            'href' => route('disbursements.show', ['caseStudy' => $study->id], false),
        ];
    }

    /** The name written on the study when it was created. */
    public static function personName(CaseStudy $study): string
    {
        $snapshot = (array) $study->getAttribute('person_snapshot');

        return (string) ($snapshot['full_name'] ?? '');
    }

    /** The amount the governorate proposed with its currency («150 شيكل»), or null for a study made without a letter. */
    public static function proposed(CaseStudy $study): ?string
    {
        return $study->proposed_amount === null || $study->proposed_currency === null
            ? null
            : Money::exact($study->proposed_amount, $study->proposed_currency);
    }

    public static function number(CaseStudy $study): string
    {
        return $study->outgoing_number.'/'.$study->outgoing_year;
    }
}
