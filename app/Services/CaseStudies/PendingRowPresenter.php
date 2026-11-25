<?php

namespace App\Services\CaseStudies;

use App\Models\CaseStudy;
use App\Services\Lookups\LookupMapCache;
use App\Support\BusinessTime;
use Illuminate\Support\Facades\Route;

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
            'amount' => (string) $study->amount,
            'currency' => ['value' => $study->currency->value, 'label' => $study->currency->label(), 'symbol' => $study->currency->symbol()],
            'governorate' => $study->governorate_id === null ? null : ($this->lookups->governorates()[$study->governorate_id] ?? null),
            'creator' => $study->creator?->name,
            'created_on' => BusinessTime::fromUtc($study->created_at)->format('d-m-Y'),
            'href' => Route::has('disbursements.show') ? route('disbursements.show', ['caseStudy' => $study->id], false) : null,
        ];
    }

    /** The name written on the study when it was created. */
    public static function personName(CaseStudy $study): string
    {
        $snapshot = $study->person_snapshot;

        return is_array($snapshot) && is_string($snapshot['full_name'] ?? null) ? $snapshot['full_name'] : '';
    }

    public static function number(CaseStudy $study): string
    {
        return $study->outgoing_number.'/'.$study->outgoing_year;
    }
}
