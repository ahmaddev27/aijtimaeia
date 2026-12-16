<?php

namespace App\Services\Disbursements;

use App\Enums\CaseStudyStatus;
use App\Enums\Currency;
use App\Models\CaseStudy;
use App\Models\User;
use App\Repositories\Contracts\CaseStudyRepository;
use App\Services\Budgets\BudgetCardService;
use App\Services\CaseStudies\CaseStudyPresenter;
use App\Services\Lookups\LookupMapCache;
use App\Support\OutgoingNumberInput;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Support\Facades\Gate;

/**
 * The study card the approval screen shows: the person (from the frozen snapshot), the amount with its currency,
 * the status and who and when, the previous letters, and only the actions this user may take on a study in this
 * state. The server checks both again when an action arrives.
 */
class DisbursementCardService
{
    public function __construct(
        private readonly CaseStudyRepository $studies,
        private readonly LookupMapCache $lookups,
        private readonly CaseStudyPresenter $presenter,
        private readonly BudgetCardService $budgets,
        private readonly Config $config,
    ) {}

    /** @return array<string, mixed> */
    public function build(CaseStudy $study, User $viewer): array
    {
        /** @var array<string, mixed> $snapshot */
        $snapshot = (array) $study->person_snapshot;
        $actions = $this->actions($study, $viewer);

        return [
            'id' => $study->id,
            'outgoing_number' => OutgoingNumberInput::label($study->outgoing_number, $study->outgoing_year),
            'person' => ['name' => (string) ($snapshot['full_name'] ?? ''), 'national_id' => (string) ($snapshot['national_id'] ?? '')],
            'amount' => $study->amount,
            'currency' => $study->currency?->value,
            'proposed' => $this->presenter->proposed($study),
            'currencies' => array_map(fn (Currency $currency): array => ['value' => $currency->value, 'label' => $currency->label()], Currency::cases()),
            'description' => $study->case_description,
            'task_title' => $study->task_title,
            'family_size' => $study->family_size,
            'governorate' => $study->governorate_id === null ? null : ($this->lookups->governorates()[$study->governorate_id] ?? null),
            'status' => ['value' => $study->status->value, 'label' => $study->status->label()],
            'creator' => $study->creator?->name,
            'created_at' => $this->presenter->dateTime($this->carbon($study->getAttribute('created_at'))),
            'letter_date' => $this->presenter->date($this->carbon($study->getAttribute('letter_date'))) ?? '',
            'disbursed' => $this->outcome($study, 'disbursed_at', $study->disburser?->name),
            'rejected' => $this->outcome($study, 'rejected_at', $study->rejecter?->name, $study->rejection_reason),
            'previous_letters' => $this->previousLetters($study),
            'actions' => $actions,
            // Only someone who can disburse the letter is told how much is left in the budget; it is a warning, never a block.
            'budget' => $actions['approve'] ? $this->budgets->forCard($study->governorate_id, $study->amount, $study->currency) : null,
            'can_print' => $viewer->can('case_studies.print'),
        ];
    }

    /** @return array<string, bool> */
    private function actions(CaseStudy $study, User $viewer): array
    {
        $gate = Gate::forUser($viewer);

        return [
            'approve' => $study->status->canTransitionTo(CaseStudyStatus::Disbursed) && $gate->allows('approve', $study),
            'reject' => $study->status->canTransitionTo(CaseStudyStatus::Rejected) && $gate->allows('reject', $study),
            'revert' => $study->status->canTransitionTo(CaseStudyStatus::Pending) && $gate->allows('revert', $study),
        ];
    }

    /** @return list<array{amount: string|null, currency: string|null, status: string, status_value: string, date: string}> */
    private function previousLetters(CaseStudy $study): array
    {
        $limit = (int) $this->config->get('letter.previous_letters_limit');

        return $this->studies->othersForPerson($study->person_id, $study->id, $limit)
            ->map(fn (CaseStudy $previous): array => [
                'amount' => $previous->amount,
                'currency' => $previous->currency?->value,
                'status' => $previous->status->label(),
                'status_value' => $previous->status->value,
                'date' => $this->presenter->date($this->carbon($previous->getAttribute('letter_date'))) ?? '',
            ])
            ->all();
    }

    /** @return array<string, string|null>|null who and when (and why), or null when the study has no such outcome */
    private function outcome(CaseStudy $study, string $column, ?string $by, ?string $reason = null): ?array
    {
        $at = $study->getAttribute($column);

        if (! $at instanceof CarbonInterface) {
            return null;
        }

        return ['by' => $by, 'at' => $this->presenter->dateTime($at)] + ($reason === null ? [] : ['reason' => $reason]);
    }

    /** Only real dates reach the presenter, as before: any other value shows as empty. */
    private function carbon(mixed $value): ?CarbonInterface
    {
        return $value instanceof CarbonInterface ? $value : null;
    }
}
