<?php

namespace App\Services\CaseStudies;

use App\Enums\CaseStudyStatus;
use App\Models\CaseStudy;
use App\Models\User;
use App\Repositories\Contracts\CaseStudyEditRepository;
use App\Services\Budgets\BudgetLineOptionsService;
use App\Services\Budgets\BudgetLineRef;
use App\Services\Correspondences\LetterRefreshService;
use App\Services\Correspondences\StudyCorrespondence;
use App\Services\Lookups\LookupMapCache;
use App\Support\BusinessTime;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * The money of a disbursed study on its edit page (owner, 2026-12-26): amount, currency, «البند» and day of the payment
 * that was made. The budget sheet is computed from these columns, so it follows a correction by itself.
 */
class DisbursementCorrectionService
{
    /** Everything a correction can change, as it is stored: the digest covers all of it. */
    private const MONEY_COLUMNS = ['amount', 'currency', 'budget_fund_id', 'budget_governorate_id', 'disbursed_at'];

    public function __construct(
        private readonly CaseStudyEditRepository $studies,
        private readonly BudgetLineOptionsService $lines,
        private readonly LetterRefreshService $letters,
        private readonly LookupMapCache $lookups,
    ) {}

    /**
     * The payment as the edit page shows it, or null for a study that is not disbursed.
     *
     * @return array{can_edit: bool, amount: string, currency: string, currency_label: string, budget_fund_id: int|null, budget_governorate_id: int|null, line: string|null, governorate: string|null, disbursed_on: string, seen: string, budget: array<string, mixed>, letter: array{number: string, shared: bool}|null}|null
     */
    public function forForm(int $studyId, User $viewer): ?array
    {
        $study = $this->studies->findById($studyId);

        if ($study === null || $study->status !== CaseStudyStatus::Disbursed) {
            return null;
        }

        $own = $study->governorate_id;
        $chosen = BudgetLineRef::chosen($study->budget_governorate_id, $own);

        return [
            'can_edit' => Gate::forUser($viewer)->allows('editDisbursement', CaseStudy::class),
            'amount' => (string) $study->amount,
            'currency' => (string) $study->currency?->value,
            'currency_label' => (string) $study->currency?->label(),
            'budget_fund_id' => $study->budget_fund_id,
            'budget_governorate_id' => $chosen,
            'line' => $this->lines->nameOf(BudgetLineRef::charged($own, $study->budget_fund_id, $chosen)),
            'governorate' => $own === null ? null : ($this->lookups->governorates()[$own] ?? null),
            'disbursed_on' => (string) $this->dayOf($study->disbursed_at),
            'seen' => $this->digest($study),
            'budget' => $this->lines->options($own, $chosen, $study->budget_fund_id),
            'letter' => $this->letters->currentOf($study),
        ];
    }

    /**
     * Whether this correction may be written now. The request asked for the permission already; it is asked again here
     * because the service is the last place that knows the locked study.
     *
     * @param  CaseStudy  $study  locked by the caller
     *
     * @throws ValidationException the study is not disbursed any more, or its payment is not the one the page showed
     * @throws AuthorizationException
     */
    public function assertAllowed(CaseStudy $study, DisbursementCorrection $correction, User $actor): void
    {
        $study->status === CaseStudyStatus::Disbursed || throw $this->refused('money_not_disbursed');
        Gate::forUser($actor)->authorize('editDisbursement', CaseStudy::class);
        hash_equals($this->digest($study), $correction->seen) || throw $this->refused('disbursement_changed');
    }

    /**
     * The columns a correction writes.
     *
     * @param  CaseStudy  $study  locked and not changed yet
     * @param  list<StudyCorrespondence>  $letters  the letters it is in, newest first
     * @return array<string, mixed>
     */
    public function columns(CaseStudy $study, DisbursementCorrection $correction, array $letters): array
    {
        return [
            'amount' => $correction->amount,
            'currency' => $correction->currency->value,
            'disbursed_at' => $this->paidAt($study, $correction->day, $letters),
            ...$this->lineColumns($study, $correction),
        ];
    }

    /**
     * Fund and governorate are written together or not at all. A row that names the study's own governorate as its choice
     * is the same line as one that names none, so it stays as it is until another line is chosen.
     *
     * @return array<string, int|null>
     */
    private function lineColumns(CaseStudy $study, DisbursementCorrection $correction): array
    {
        $own = $study->governorate_id;
        $chosen = BudgetLineRef::chosen($correction->governorateId, $own);
        $old = BudgetLineRef::charged($own, $study->budget_fund_id, $study->budget_governorate_id);
        $new = BudgetLineRef::charged($own, $correction->fundId, $chosen);

        return $old?->key() === $new?->key() ? [] : ['budget_fund_id' => $correction->fundId, 'budget_governorate_id' => $chosen];
    }

    /**
     * The moment to store for a day. The stored day keeps its moment to the second; another day gets its midday, but not
     * one after a letter made that day: the letter would count as older than the payment, and a second one be offered.
     *
     * @param  list<StudyCorrespondence>  $letters
     */
    private function paidAt(CaseStudy $study, string $day, array $letters): CarbonInterface
    {
        if ($study->disbursed_at !== null && $this->dayOf($study->disbursed_at) === $day) {
            return $study->disbursed_at;
        }

        $midday = BusinessTime::middayOrNow($day);
        $letter = Arr::first($letters, fn (StudyCorrespondence $each): bool => $this->dayOf($each->createdAt) === $day);

        return $letter === null ? $midday : $midday->min($letter->createdAt);
    }

    /** The stored payment in one text: a save made from a page that showed another one is refused, never written over it. */
    private function digest(CaseStudy $study): string
    {
        return hash('sha256', implode('|', array_map(
            fn (string $column): string => (string) $study->getRawOriginal($column),
            self::MONEY_COLUMNS,
        )));
    }

    private function dayOf(?CarbonInterface $moment): ?string
    {
        return $moment === null ? null : BusinessTime::fromUtc($moment)->toDateString();
    }

    private function refused(string $key): ValidationException
    {
        return ValidationException::withMessages(['status' => __('case_studies.errors.'.$key)]);
    }
}
