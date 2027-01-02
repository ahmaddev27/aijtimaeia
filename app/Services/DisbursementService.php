<?php

namespace App\Services;

use App\Enums\AuditLogName;
use App\Enums\CaseStudyStatus;
use App\Exceptions\InvalidStatusTransition;
use App\Models\CaseStudy;
use App\Models\User;
use App\Repositories\Contracts\DisbursementRepository;
use App\Repositories\Contracts\PersonRepository;
use App\Services\Audit\AuditLogger;
use App\Services\Correspondences\LetterRefreshService;
use App\Services\Correspondences\StudyCorrespondence;
use App\Support\BusinessTime;
use App\Support\DataVersion;
use App\Support\OutgoingNumberInput;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Finds a study by its outgoing number and moves it between statuses (SRS section 7). Each move is one transaction
 * that locks the row, checks the transition, writes the fields and the audit entry, and bumps the data version after
 * the commit. Nothing is queued. A payment that makes a letter from before a revert current again brings that letter
 * in line in the same transaction; locks go from the study to its person to its letters, as an edit takes them.
 */
class DisbursementService
{
    /** The columns a disbursement changes besides the status and the stamps; the audit entry records their old and new values. */
    public const MONEY_FIELDS = ['amount', 'currency', 'budget_fund_id', 'budget_governorate_id'];

    public function __construct(
        private readonly DisbursementRepository $studies,
        private readonly AuditLogger $audit,
        private readonly PersonRepository $persons,
        private readonly LetterRefreshService $letters,
    ) {}

    /** «15» or «15/2026» (Hindi digits too). Anything else, and a soft-deleted study, is simply not found. */
    public function findByOutgoingNumber(?string $input): ?CaseStudy
    {
        $parsed = OutgoingNumberInput::parse($input);

        return $parsed === null ? null : $this->studies->findByOutgoingNumber($parsed->number, $parsed->year);
    }

    public function find(int $id): ?CaseStudy
    {
        return $this->studies->findForCard($id);
    }

    /**
     * The amount, its currency, the budget line («البند»: a fund, another governorate, or neither for the study's own
     * governorate) and the day are entered here, together with the status change.
     *
     * @param  string|null  $disbursedOn  the `Y-m-d` day of the payment, null for today
     */
    public function approve(int $id, User $actor, string $amount, string $currency, ?int $budgetFundId = null, ?int $budgetGovernorateId = null, ?string $disbursedOn = null): CaseStudy
    {
        return $this->transition($id, $actor, 'approve', CaseStudyStatus::Disbursed, null, self::disbursedFields(
            (int) $actor->getKey(), $amount, $currency, $budgetFundId, $budgetGovernorateId, BusinessTime::momentOf($disbursedOn),
        ));
    }

    /**
     * What a disbursement writes on a study besides its status. The Excel import of disbursed studies writes the same
     * columns through here, so the two ways of disbursing cannot drift apart.
     *
     * @return array{amount: string, currency: string, budget_fund_id: int|null, budget_governorate_id: int|null, disbursed_at: CarbonInterface, disbursed_by: int}
     */
    public static function disbursedFields(int $actorId, string $amount, string $currency, ?int $budgetFundId, ?int $budgetGovernorateId, CarbonInterface $at): array
    {
        return [
            'amount' => $amount,
            'currency' => $currency,
            'budget_fund_id' => $budgetFundId,
            'budget_governorate_id' => $budgetGovernorateId,
            'disbursed_at' => $at,
            'disbursed_by' => $actorId,
        ];
    }

    public function reject(int $id, User $actor, string $reason): CaseStudy
    {
        return $this->transition($id, $actor, 'reject', CaseStudyStatus::Rejected, $reason, [
            'rejected_at' => now(),
            'rejected_by' => $actor->getKey(),
            'rejection_reason' => $reason,
        ]);
    }

    public function revert(int $id, User $actor, string $reason): CaseStudy
    {
        return $this->transition($id, $actor, 'revert', CaseStudyStatus::Pending, $reason, [
            'amount' => null,
            'currency' => null,
            'budget_fund_id' => null,
            'budget_governorate_id' => null,
            'disbursed_at' => null,
            'disbursed_by' => null,
            'rejected_at' => null,
            'rejected_by' => null,
            'rejection_reason' => null,
        ]);
    }

    /**
     * @param  array<string, mixed>  $fields
     */
    private function transition(int $id, User $actor, string $ability, CaseStudyStatus $to, ?string $reason, array $fields): CaseStudy
    {
        return DB::transaction(function () use ($id, $actor, $ability, $to, $reason, $fields): CaseStudy {
            $study = $this->studies->lockForTransition($id) ?? throw (new ModelNotFoundException)->setModel(CaseStudy::class, [$id]);
            Gate::forUser($actor)->authorize($ability, $study);

            // Checked under the lock: a second request for the same move sees the new status here and is refused.
            $from = $study->status;
            if (! $from->canTransitionTo($to)) {
                throw InvalidStatusTransition::currently($from);
            }

            $letters = [];
            if ($to === CaseStudyStatus::Disbursed) {
                $this->persons->lockById($study->person_id);
                $letters = $this->letters->lock($study);
                $fields['disbursed_at'] = $this->notAfterLetterOfDay($fields['disbursed_at'], $letters);
            }

            $previous = $this->previousState($study);
            $money = Arr::only($fields, self::MONEY_FIELDS);
            $this->studies->applyTransition($study, ['status' => $to, 'updated_by' => $actor->getKey()] + $fields);
            $this->audit->statusTransition(
                AuditLogName::CaseStudy, $study, $from->value, $to->value, $reason, $previous,
                Arr::only($previous, array_keys($money)), $money,
            );
            // The study did not change besides the payment, so it is its own «before»: only a current letter is written.
            $letters === [] || $this->letters->refresh($study, clone $study, $letters);
            DataVersion::bumpAfterCommit();

            return $study;
        });
    }

    /**
     * A day other than today is stored at its midday, but not after a letter made that day: the letter would count as
     * older than the payment, and a second one be offered.
     *
     * @param  list<StudyCorrespondence>  $letters
     */
    private function notAfterLetterOfDay(CarbonInterface $paidAt, array $letters): CarbonInterface
    {
        $day = BusinessTime::fromUtc($paidAt)->toDateString();

        if ($day === BusinessTime::today()->toDateString()) {
            return $paidAt;
        }

        $letter = Arr::first($letters, fn (StudyCorrespondence $each): bool => BusinessTime::fromUtc($each->createdAt)->toDateString() === $day);

        return $letter === null ? $paidAt : $paidAt->min($letter->createdAt);
    }

    /**
     * The state a study that was just created has, as `previousState()` reads it: the audit entry of a study that is
     * written already disbursed (the Excel import) carries it, so every status entry has the same shape.
     *
     * @return array<string, mixed>
     */
    public static function pendingState(): array
    {
        return [
            'status' => CaseStudyStatus::Pending->value,
            'rejection_reason' => null,
            'disbursed_by' => null,
            'disbursed_at' => null,
            'rejected_by' => null,
            'rejected_at' => null,
            'amount' => null,
            'currency' => null,
            'budget_fund_id' => null,
            'budget_governorate_id' => null,
        ];
    }

    /** @return array<string, mixed> */
    private function previousState(CaseStudy $study): array
    {
        return [
            'status' => $study->status->value,
            'rejection_reason' => $study->rejection_reason,
            'disbursed_by' => $study->disbursed_by,
            'disbursed_at' => self::iso($study->getAttribute('disbursed_at')),
            'rejected_by' => $study->rejected_by,
            'rejected_at' => self::iso($study->getAttribute('rejected_at')),
            'amount' => $study->amount,
            'currency' => $study->currency?->value,
            'budget_fund_id' => $study->budget_fund_id,
            'budget_governorate_id' => $study->budget_governorate_id,
        ];
    }

    private static function iso(mixed $moment): ?string
    {
        return $moment instanceof CarbonInterface ? $moment->toIso8601String() : null;
    }
}
