<?php

namespace App\Services\Governorate;

use App\Enums\CaseStudyStatus;
use App\Enums\ProposalOutcome;
use App\Models\CaseStudy;
use App\Support\DecimalAmount;
use App\Support\Money;

/**
 * The answer to a proposed amount, from the study alone: waiting, approved as it is, approved with another amount or
 * not approved. Only the status and the amount leave here, never the rejection reason or anything else of the study.
 * A study that holds no proposal (one made before #373) has no answer.
 */
final class ProposalOutcomes
{
    public function of(CaseStudy $study): ?ProposalOutcome
    {
        if ($study->proposed_amount === null || $study->proposed_currency === null) {
            return null;
        }

        return match ($study->status) {
            CaseStudyStatus::Pending => ProposalOutcome::Pending,
            CaseStudyStatus::Rejected => ProposalOutcome::Rejected,
            CaseStudyStatus::Disbursed => $this->isAsProposed($study) ? ProposalOutcome::Approved : ProposalOutcome::Changed,
        };
    }

    /** @return array{status: string, label: string}|null */
    public function present(CaseStudy $study): ?array
    {
        $outcome = $this->of($study);

        if ($outcome === null) {
            return null;
        }

        $approved = $study->amount === null || $study->currency === null ? '' : Money::exact($study->amount, $study->currency);

        return ['status' => $outcome->value, 'label' => $outcome->describe($approved)];
    }

    private function isAsProposed(CaseStudy $study): bool
    {
        return $study->currency === $study->proposed_currency
            && $study->amount !== null
            && DecimalAmount::toCents($study->amount) === DecimalAmount::toCents((string) $study->proposed_amount);
    }
}
