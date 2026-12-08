<?php

namespace App\Services\ExternalCases;

use App\Enums\ExternalCaseStatus;
use App\Models\ExternalCase;
use Illuminate\Validation\ValidationException;

/**
 * When the committee may move a humanitarian case (#207): only a case that is inside a batch (كشف), by the status
 * table of ExternalCaseStatus. The card asks `allows()` to decide which buttons to draw; the service asks `assert()`
 * on the row it holds under a lock. Both read the same rule, so a button never promises what the server refuses.
 */
final class ExternalCaseDisbursementRules
{
    public static function allows(ExternalCase $case, ExternalCaseStatus $to): bool
    {
        return self::refusal($case, $to) === null;
    }

    /** @throws ValidationException */
    public static function assert(ExternalCase $case, ExternalCaseStatus $to): void
    {
        $refusal = self::refusal($case, $to);

        $refusal === null || throw ValidationException::withMessages(['status' => $refusal]);
    }

    /** The Arabic reason the move is refused, or null when it is allowed. */
    public static function refusal(ExternalCase $case, ExternalCaseStatus $to): ?string
    {
        if ($case->batch_id === null) {
            return __('external_cases.disbursement.not_in_batch');
        }

        if (! $case->status->canTransitionTo($to)) {
            return __('external_cases.disbursement.invalid_transition', ['status' => $case->status->label()]);
        }

        return $to === ExternalCaseStatus::Disbursed && ($case->amount === null || $case->currency === null)
            ? __('external_cases.disbursement.no_amount')
            : null;
    }
}
