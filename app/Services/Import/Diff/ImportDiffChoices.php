<?php

namespace App\Services\Import\Diff;

use App\Enums\ImportChoice;
use App\Services\Import\CaseStudies\CaseImportPlan;
use App\Services\Import\CaseStudies\CaseImportPlanRow;
use Illuminate\Validation\ValidationException;

/**
 * Applies the user's choices to the plan of an import (#264). The plan is the one the server just computed from the
 * file, so a choice only decides what to do with a difference the server found itself: a client cannot claim that a
 * row matched. Every differing row needs an allowed choice, or the whole save is refused. Only an unknown id has a
 * default, so a request that never heard of the choices behaves as before (#253, #263).
 */
class ImportDiffChoices
{
    /**
     * @param  array<int|string, mixed>  $raw  Excel row number => choice, as the save request sent them
     * @return CaseImportPlan the plan without the skipped rows; a row that took the file's values is marked for it
     *
     * @throws ValidationException when a differing row has no choice, or one it does not allow
     */
    public function resolve(CaseImportPlan $plan, array $raw): CaseImportPlan
    {
        $rows = [];

        foreach ($plan->rows as $planned) {
            $chosen = $this->apply($planned, $raw);
            $chosen === null || $rows[] = $chosen;
        }

        return new CaseImportPlan($plan->fileErrors, $plan->errors, $plan->warnings, $rows);
    }

    /** @param  array<int|string, mixed>  $raw */
    private function apply(CaseImportPlanRow $planned, array $raw): ?CaseImportPlanRow
    {
        $diff = $planned->diff;
        if ($diff === null) {
            return $planned;
        }

        $choice = ImportChoice::tryFrom((string) ($raw[$diff->row] ?? '')) ?? $diff->defaultChoice();
        if ($choice === null || ! $diff->allows($choice)) {
            throw ValidationException::withMessages(['file' => __('case_study_import.errors.choices_missing')]);
        }

        return match ($choice) {
            ImportChoice::Skip => null,
            ImportChoice::File => $planned->withFile(),
            ImportChoice::Ours => $planned,
        };
    }
}
