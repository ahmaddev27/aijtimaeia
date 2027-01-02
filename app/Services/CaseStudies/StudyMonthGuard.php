<?php

namespace App\Services\CaseStudies;

use App\Enums\CaseStudyStatus;
use App\Models\CaseStudy;
use App\Repositories\Contracts\CaseStudyImportRepository;
use App\Services\Budgets\BudgetMonth;
use App\Support\BusinessTime;
use Illuminate\Validation\ValidationException;

/**
 * One study per person per month (owner, 2027-01-02), by the rule the Excel import already follows: a disbursed study
 * counts in the month of its payment, a pending one in the month of its letter, a rejected or a deleted one not at all.
 *
 * The caller of `assertFree()` holds the lock of the person, so two entries for the same person wait for each other.
 */
class StudyMonthGuard
{
    public function __construct(private readonly CaseStudyImportRepository $studies) {}

    /**
     * @param  string  $day  `Y-m-d` in the business zone
     * @param  string  $field  the form field that shows the refusal
     *
     * @throws ValidationException the person already has a study in the month of that day
     */
    public function assertFree(int $personId, string $day, string $field): void
    {
        if ($this->taken([$personId], $day, lock: true) !== []) {
            throw ValidationException::withMessages([$field => $this->message($day)]);
        }
    }

    /**
     * Of the people, those who already have a study in the month of that day.
     *
     * @param  list<int>  $personIds
     * @param  string  $day  `Y-m-d` in the business zone
     * @return list<int>
     */
    public function taken(array $personIds, string $day, bool $lock = false): array
    {
        return $this->studies->personsWithStudyIn($personIds, BudgetMonth::ofDate($day), $lock);
    }

    public function message(string $day): string
    {
        $month = BudgetMonth::ofDate($day);

        return (string) __('case_study_create.errors.same_month', ['month' => $month->name().' '.$month->year]);
    }

    /** The day that puts a pending or a disbursed study in its month. */
    public function dayOf(CaseStudy $study): string
    {
        return $study->status === CaseStudyStatus::Disbursed && $study->disbursed_at !== null
            ? BusinessTime::fromUtc($study->disbursed_at)->toDateString()
            : substr((string) $study->letter_date, 0, 10);
    }
}
