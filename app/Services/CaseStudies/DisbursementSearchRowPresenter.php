<?php

namespace App\Services\CaseStudies;

use App\Models\CaseStudy;
use Carbon\CarbonInterface;

/** One row of the approval-search list: the person comes from the study's own snapshot, so no second query runs. */
final class DisbursementSearchRowPresenter
{
    public function __construct(private readonly CaseStudyPresenter $presenter) {}

    /** @return array<string, mixed> */
    public function present(CaseStudy $study): array
    {
        /** @var array<string, mixed> $snapshot */
        $snapshot = (array) $study->person_snapshot;
        $letterDate = $study->getAttribute('letter_date');

        return [
            'id' => $study->id,
            'person_name' => (string) ($snapshot['full_name'] ?? ''),
            'national_id' => (string) ($snapshot['national_id'] ?? ''),
            'number' => PendingRowPresenter::number($study),
            'letter_date' => $this->presenter->date($letterDate instanceof CarbonInterface ? $letterDate : null) ?? '',
            'amount' => $study->amount,
            'currency' => $study->currency === null ? null : ['value' => $study->currency->value, 'label' => $study->currency->label()],
            'status' => ['value' => $study->status->value, 'label' => $study->status->label()],
            'href' => route('disbursements.show', ['caseStudy' => $study->id], false),
        ];
    }
}
