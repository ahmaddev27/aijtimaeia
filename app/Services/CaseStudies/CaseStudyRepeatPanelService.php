<?php

namespace App\Services\CaseStudies;

use App\Enums\CaseStudyStatus;
use App\Enums\Currency;
use App\Enums\Permission;
use App\Models\CaseStudy;
use App\Models\Person;
use App\Models\User;
use App\Repositories\Contracts\CaseStudyRepository;
use App\Services\Budgets\BudgetCardService;
use App\Services\Lookups\LookupMapCache;
use App\Support\BusinessTime;

/**
 * What the «صرف جديد» button of the study page needs (#337): whether it shows, whether it opens the dialog or the
 * filled form, and the dialog's data for the person's CURRENT governorate. It only decides what is shown; the route
 * and the repeat service check everything again.
 */
class CaseStudyRepeatPanelService
{
    public const MODE_DIALOG = 'dialog';

    public const MODE_FORM = 'form';

    public function __construct(
        private readonly CaseStudyRepository $studies,
        private readonly RepeatedStudyFields $fields,
        private readonly BudgetCardService $budgets,
        private readonly LookupMapCache $lookups,
        private readonly CaseStudyPresenter $presenter,
    ) {}

    /** @return array<string, mixed>|null null unless the study is disbursed, its person is live and the viewer may create */
    public function build(int $studyId, User $viewer): ?array
    {
        if (! $viewer->can(Permission::CaseStudiesCreate->value)) {
            return null;
        }

        $source = $this->studies->findForRepeat($studyId);
        $person = $source === null || $source->status !== CaseStudyStatus::Disbursed ? null : $this->studies->personById((int) $source->person_id);

        if ($source === null || $person === null || $person->trashed()) {
            return null;
        }

        return $this->payload($source, $person, $viewer);
    }

    /** @return array<string, mixed> */
    private function payload(CaseStudy $source, Person $person, User $viewer): array
    {
        $dialog = $viewer->can(Permission::DisbursementsApprove->value) && $this->fields->isComplete($source);
        $governorateId = $person->governorate_id === null ? null : (int) $person->governorate_id;
        $budget = $this->budgets->forCard($governorateId, $source->amount, $source->currency);

        return [
            'mode' => $dialog ? self::MODE_DIALOG : self::MODE_FORM,
            'complete' => $this->fields->isComplete($source),
            'source' => [
                'number' => $this->presenter->number($source),
                'date' => $source->disbursed_at === null ? null : $this->presenter->date(BusinessTime::fromUtc($source->disbursed_at)),
                'amount' => $source->amount,
                'currency' => $source->currency?->value,
                'currency_label' => $source->currency?->label(),
                'budget_fund_id' => $this->activeFundId($source->budget_fund_id, $budget),
            ],
            'today' => BusinessTime::today()->format('d-m-Y'),
            'currencies' => array_map(fn (Currency $case): array => ['value' => $case->value, 'label' => $case->label()], Currency::cases()),
            'governorate' => $governorateId === null ? null : ($this->lookups->governorates()[$governorateId] ?? null),
            'budget' => $budget,
            'pending' => $this->pending((int) $person->getKey()),
        ];
    }

    /**
     * @param  array<string, mixed>|null  $budget
     */
    private function activeFundId(?int $fundId, ?array $budget): ?int
    {
        $active = array_column($budget['funds'] ?? [], 'id');

        return $fundId !== null && in_array($fundId, $active, true) ? $fundId : null;
    }

    /** @return array{id: int, number: string}|null the person's newest pending study: a warning, never a block */
    private function pending(int $personId): ?array
    {
        $study = $this->studies->ofPersonWithStatus($personId, CaseStudyStatus::Pending, 1)->first();

        return $study === null ? null : ['id' => $study->getKey(), 'number' => $this->presenter->number($study)];
    }
}
