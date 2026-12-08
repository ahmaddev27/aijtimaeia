<?php

namespace App\Services\ExternalCases;

use App\Enums\ExternalCaseStatus;
use App\Models\ExternalCase;
use App\Models\User;
use App\Repositories\Contracts\ExternalCaseRepository;
use App\Services\Budgets\BudgetCardService;
use App\Services\Lookups\LookupMapCache;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Support\Facades\Gate;

/**
 * The card the approval screen shows for a humanitarian case: the person from the frozen snapshot, the amount with its
 * currency, the stage, the batch, who decided and when, the person's other requests, and only the actions this user
 * may take in this state. The shape matches the structure's card, so one screen component draws both. The server
 * checks the same rules again when an action arrives.
 */
class ExternalDisbursementCardService
{
    public function __construct(
        private readonly ExternalCaseRepository $cases,
        private readonly ExternalCasePresenter $presenter,
        private readonly LookupMapCache $lookups,
        private readonly BudgetCardService $budgets,
        private readonly Config $config,
    ) {}

    /** @return array<string, mixed>|null null when the case is gone */
    public function forId(int $id, User $viewer): ?array
    {
        $case = $this->cases->findForDisbursement($id);

        return $case === null ? null : $this->build($case, $viewer);
    }

    /**
     * The case must have its batch (number only), creator, disburser and rejecter loaded (names only).
     *
     * @return array<string, mixed>
     */
    public function build(ExternalCase $case, User $viewer): array
    {
        $snapshot = (array) $case->person_snapshot;
        $actions = $this->actions($case, $viewer);

        return [
            'section' => 'external',
            'id' => $case->id,
            'outgoing_number' => $this->presenter->number($case),
            'person' => ['name' => (string) ($snapshot['full_name'] ?? ''), 'national_id' => (string) ($snapshot['national_id'] ?? '')],
            'amount' => $case->amount,
            'currency' => $case->currency?->value,
            'currencies' => [],
            'description' => $case->case_description,
            'task_title' => null,
            'family_size' => $case->family_size,
            'governorate' => $this->lookups->governorates()[$case->governorate_id] ?? null,
            'status' => ['value' => $case->status->value, 'label' => $case->status->label()],
            'batch' => $case->batch === null ? null : $case->batch->batch_number.'/'.$case->batch->batch_year,
            'creator' => $case->creator?->name,
            'created_at' => $this->presenter->dateTime($case->created_at),
            'letter_date' => $this->presenter->date($case->letter_date) ?? '',
            'disbursed' => $this->outcome($case->disbursed_at, $case->disburser?->name),
            'rejected' => $this->outcome($case->rejected_at, $case->rejecter?->name, $case->rejection_reason),
            'previous_letters' => $this->previousLetters($case, $viewer),
            'actions' => $actions,
            'budget' => $actions['approve'] ? $this->budgets->forCard($case->governorate_id, $case->amount, $case->currency) : null,
            'hint' => $this->hint($case),
            'can_print' => $viewer->can('print', $case),
        ];
    }

    /** @return array{approve: bool, reject: bool, revert: bool} the names are the screen's, shared with the structure's card */
    private function actions(ExternalCase $case, User $viewer): array
    {
        $gate = Gate::forUser($viewer);

        return [
            'approve' => ExternalCaseDisbursementRules::allows($case, ExternalCaseStatus::Disbursed) && $gate->allows('disburse', $case),
            'reject' => ExternalCaseDisbursementRules::allows($case, ExternalCaseStatus::Rejected) && $gate->allows('reject', $case),
            'revert' => ExternalCaseDisbursementRules::allows($case, ExternalCaseStatus::InBatch) && $gate->allows('revert', $case),
        ];
    }

    /**
     * Why a case that still waits for the governorate or the batch has no buttons, so the screen never looks broken.
     */
    private function hint(ExternalCase $case): ?string
    {
        return $case->batch_id === null && ! in_array($case->status, [ExternalCaseStatus::Disbursed, ExternalCaseStatus::Rejected], true)
            ? (string) __('external_cases.disbursement.not_in_batch')
            : null;
    }

    /** @return list<array{amount: string|null, currency: string|null, status: string, status_value: string, date: string}> */
    private function previousLetters(ExternalCase $case, User $viewer): array
    {
        $limit = (int) $this->config->get('letter.previous_letters_limit');

        return $this->cases->ofPerson($case->external_person_id, $case->id, $limit, $viewer)
            ->map(fn (ExternalCase $previous): array => [
                'amount' => $previous->amount,
                'currency' => $previous->currency?->value,
                'status' => $previous->status->label(),
                'status_value' => $previous->status->value,
                'date' => $this->presenter->date($previous->letter_date) ?? '',
            ])
            ->all();
    }

    /** @return array<string, string|null>|null who and when (and why), or null when the case has no such outcome */
    private function outcome(?CarbonInterface $at, ?string $by, ?string $reason = null): ?array
    {
        return $at === null ? null : ['by' => $by, 'at' => $this->presenter->dateTime($at)] + ($reason === null ? [] : ['reason' => $reason]);
    }
}
