<?php

namespace App\Services\Governorate;

use App\Enums\CaseStudyStatus;
use App\Enums\Currency;
use App\Enums\MemberRequestSource;
use App\Enums\MemberRequestStatus;
use App\Models\User;
use App\Repositories\Contracts\GovernorateHomeRepository;
use App\Services\Budgets\BudgetLedgerService;
use App\Services\Budgets\BudgetLineRef;
use App\Services\Budgets\BudgetMonth;
use App\Support\MinorUnits;
use Carbon\CarbonImmutable;

/**
 * The numbers of the governorate portal's home page for one month (#281). The governorate is the account's own and
 * never a parameter, so no input can ask for another one. Only counts and amounts leave this class: no name, no id
 * number, no phone, and an amount is always per currency, never summed across two.
 *
 * @phpstan-type Requests array{link: array{total: int, pending: int, approved: int, rejected: int}, manual: int, import: int}
 * @phpstan-type Committee array{pending: int, disbursed: int, rejected: int, disbursed_amounts: list<array{currency: string, label: string, amount: string}>}
 * @phpstan-type Budget list<array<string, string>>
 */
class GovernorateHomeService
{
    public function __construct(
        private readonly GovernorateHomeRepository $counts,
        private readonly BudgetLedgerService $budgets,
    ) {}

    /**
     * @return array{period: array{year: int, month: int, name: string, from: string, to: string}, requests: Requests, letters: array{letters: int, requests: int}, committee: Committee, budget: Budget}
     */
    public function overview(User $account, BudgetMonth $month): array
    {
        $governorateId = $account->portalGovernorateId();

        return [
            'period' => $this->period($month),
            'requests' => $this->requests($governorateId, $month),
            'letters' => $this->counts->letterTotals($governorateId, $month),
            'committee' => $this->committee($governorateId, $month),
            'budget' => $this->budget($governorateId, $month),
        ];
    }

    /** @return array{months: list<array{value: int, label: string}>, years: list<int>} what the month picker offers */
    public function options(): array
    {
        $year = BudgetMonth::current()->year;

        return [
            'months' => array_map(fn (int $number, string $name): array => ['value' => $number, 'label' => $name], array_keys(BudgetMonth::NAMES), BudgetMonth::NAMES),
            'years' => range($year - 3, $year + 1),
        ];
    }

    /** @return array{year: int, month: int, name: string, from: string, to: string} the first and last day feed the date filter of the lists the numbers open */
    private function period(BudgetMonth $month): array
    {
        $last = CarbonImmutable::parse($month->startDate())->endOfMonth()->toDateString();

        return [...$month->toArray(), 'name' => $month->name(), 'from' => $month->startDate(), 'to' => $last];
    }

    /** @return Requests */
    private function requests(int $governorateId, BudgetMonth $month): array
    {
        // Every source and status of the enums starts at zero, so a new case can never raise an undefined key.
        $zeroStatuses = array_fill_keys(array_column(MemberRequestStatus::cases(), 'value'), 0);
        $by = array_fill_keys(array_column(MemberRequestSource::cases(), 'value'), $zeroStatuses);
        foreach ($this->counts->requestGroups($governorateId, $month) as $group) {
            $by[$group['source']][$group['status']] = ($by[$group['source']][$group['status']] ?? 0) + $group['total'];
        }

        $link = $by[MemberRequestSource::Link->value];

        return [
            'link' => [
                'total' => array_sum($link),
                'pending' => $link[MemberRequestStatus::Pending->value],
                'approved' => $link[MemberRequestStatus::Approved->value],
                'rejected' => $link[MemberRequestStatus::Rejected->value],
            ],
            'manual' => array_sum($by[MemberRequestSource::Manual->value]),
            'import' => array_sum($by[MemberRequestSource::Import->value]),
        ];
    }

    /** @return Committee */
    private function committee(int $governorateId, BudgetMonth $month): array
    {
        $statuses = array_fill_keys(array_column(CaseStudyStatus::cases(), 'value'), 0);
        $paid = array_fill_keys(array_column(Currency::cases(), 'value'), 0);
        foreach ($this->counts->studyGroups($governorateId, $month) as $group) {
            $statuses[$group['status']] = ($statuses[$group['status']] ?? 0) + $group['total'];
            if ($group['status'] === CaseStudyStatus::Disbursed->value && $group['currency'] !== null) {
                $paid[$group['currency']] = ($paid[$group['currency']] ?? 0) + MinorUnits::fromDecimal($group['amount']);
            }
        }

        return [
            'pending' => $statuses[CaseStudyStatus::Pending->value],
            'disbursed' => $statuses[CaseStudyStatus::Disbursed->value],
            'rejected' => $statuses[CaseStudyStatus::Rejected->value],
            'disbursed_amounts' => array_map(
                fn (Currency $currency): array => ['currency' => $currency->value, 'label' => $currency->label(), 'amount' => MinorUnits::toDecimal($paid[$currency->value])],
                Currency::cases(),
            ),
        ];
    }

    /** @return Budget the budget line of the governorate itself (#277), one entry per currency, from the same calculator as the report */
    private function budget(int $governorateId, BudgetMonth $month): array
    {
        return array_map(
            fn (array $figures): array => [
                'currency' => (string) $figures['currency'],
                'currency_label' => (string) $figures['currency_label'],
                'monthly' => (string) $figures['monthly'],
                'carried' => (string) $figures['carried'],
                'extra' => (string) $figures['extra'],
                'spent' => (string) $figures['spent'],
                'remaining' => (string) $figures['remaining'],
            ],
            $this->budgets->figures(BudgetLineRef::governorate($governorateId), $month),
        );
    }
}
