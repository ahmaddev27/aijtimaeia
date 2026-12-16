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
        private readonly RepeatedStudy $fields,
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

    /**
     * The dialog's live budget, loaded when it opens: building it reads the whole month's report, which a normal view
     * of the page must not pay for. It is for the person's CURRENT governorate and the source's amount and currency.
     *
     * @return array<string, mixed>|null
     */
    public function budget(int $studyId, User $viewer): ?array
    {
        $source = $this->studies->findForRepeat($studyId);
        $person = $source === null ? null : $this->studies->personById((int) $source->person_id);

        if ($source === null || $person === null || ! $viewer->can(Permission::DisbursementsApprove->value)) {
            return null;
        }

        $governorateId = $person->governorate_id === null ? null : (int) $person->governorate_id;

        return $this->budgets->forCard($governorateId, $source->amount, $source->currency);
    }

    /** @return array<string, mixed> */
    private function payload(CaseStudy $source, Person $person, User $viewer): array
    {
        $dialog = $viewer->can(Permission::DisbursementsApprove->value) && $this->fields->isComplete($source);
        $governorateId = $person->governorate_id === null ? null : (int) $person->governorate_id;

        return [
            'mode' => $dialog ? self::MODE_DIALOG : self::MODE_FORM,
            'complete' => $this->fields->isComplete($source),
            'today' => BusinessTime::today()->format('d-m-Y'),
            'source' => [
                'number' => $this->presenter->number($source),
                'date' => $source->disbursed_at === null ? null : $this->presenter->date(BusinessTime::fromUtc($source->disbursed_at)),
                'amount' => $source->amount,
                'currency' => $source->currency?->value,
                'currency_label' => $source->currency?->label(),
                'budget_fund_id' => $source->budget_fund_id,
                'budget_governorate_id' => $source->budget_governorate_id,
            ],
            'currencies' => array_map(fn (Currency $case): array => ['value' => $case->value, 'label' => $case->label()], Currency::cases()),
            'governorate' => $governorateId === null ? null : ($this->lookups->governorates()[$governorateId] ?? null),
            'disbursed_count' => $this->studies->countDisbursedOfPerson((int) $person->getKey()),
            'pending' => $this->pending((int) $person->getKey()),
        ];
    }

    /** @return array{id: int, number: string}|null the person's newest pending study: a warning, never a block */
    private function pending(int $personId): ?array
    {
        $study = $this->studies->ofPersonWithStatus($personId, CaseStudyStatus::Pending, 1)->first();

        return $study === null ? null : ['id' => $study->getKey(), 'number' => $this->presenter->number($study)];
    }
}
