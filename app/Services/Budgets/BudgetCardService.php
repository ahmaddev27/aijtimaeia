<?php

namespace App\Services\Budgets;

use App\Enums\Currency;
use App\Repositories\Contracts\BudgetFundRepository;
use App\Repositories\Contracts\GovernorateBudgetRepository;
use App\Services\Lookups\LookupMapCache;
use App\Support\MinorUnits;

/**
 * What the approval card says about the budget: what is left of the current month on the letter's own governorate and
 * on every other active governorate and every active fund, in each currency, and, when the letter's amount is more than what is left of its own line in its
 * currency, a warning. The screen picks the line the approver chooses. It never blocks the disbursement.
 */
class BudgetCardService
{
    public function __construct(
        private readonly BudgetReportService $report,
        private readonly BudgetFundRepository $funds,
        private readonly GovernorateBudgetRepository $budgets,
        private readonly LookupMapCache $lookups,
    ) {}

    /** Left-to-right isolate (U+2066 and U+2069), so a minus sign and the digits keep their order inside Arabic text. */
    public static function isolated(string $text): string
    {
        return mb_chr(0x2066).$text.mb_chr(0x2069);
    }

    /**
     * @return array{remaining: list<array{currency: string, label: string, remaining: string}>, governorates: list<array{id: int, name: string, remaining: list<array{currency: string, label: string, remaining: string}>}>, funds: list<array{id: int, name: string, remaining: list<array{currency: string, label: string, remaining: string}>}>, warning: string|null} `remaining` is empty when the letter has no governorate
     */
    public function forCard(?int $governorateId, ?string $amount, ?Currency $currency): ?array
    {
        $left = $this->leftByLine($governorateId);
        // A letter with no governorate has no own line: nothing to compare with, the active funds are still offered.
        $own = $governorateId === null ? null : ($left['g'.$governorateId] ?? $this->zeros());

        return [
            'remaining' => $own === null ? [] : $this->listed($own),
            'governorates' => $this->governorateOptions($left, $governorateId),
            'funds' => $this->fundOptions($left),
            'warning' => $own === null ? null : $this->warning($amount, $currency, $own),
        ];
    }

    /**
     * The active governorates other than the record's own, a disbursement may be charged to instead (#359). The figures
     * come from the report lines already read, so no query runs per governorate.
     *
     * @param  array<string, array<string, int>>  $left
     * @return list<array{id: int, name: string, remaining: list<array{currency: string, label: string, remaining: string}>}>
     */
    private function governorateOptions(array $left, ?int $ownId): array
    {
        $names = $this->lookups->governorates();
        $options = [];
        foreach ($this->budgets->activeGovernorateIds() as $id) {
            $id === $ownId || $options[] = [
                'id' => $id,
                'name' => $names[$id] ?? '',
                'remaining' => $this->listed($left['g'.$id] ?? $this->zeros()),
            ];
        }

        return $options;
    }

    /**
     * @param  array<string, array<string, int>>  $left
     * @return list<array{id: int, name: string, remaining: list<array{currency: string, label: string, remaining: string}>}>
     */
    private function fundOptions(array $left): array
    {
        return $this->funds->active()->map(fn ($fund): array => [
            'id' => $fund->id,
            'name' => $fund->name,
            'remaining' => $this->listed($left['f'.$fund->id] ?? $this->zeros()),
        ])->values()->all();
    }

    /**
     * @param  array<string, int>  $remaining  minor units per currency
     * @return list<array{currency: string, label: string, remaining: string}>
     */
    private function listed(array $remaining): array
    {
        return array_map(
            fn (Currency $each): array => ['currency' => $each->value, 'label' => $each->label(), 'remaining' => MinorUnits::toDecimal($remaining[$each->value])],
            Currency::cases(),
        );
    }

    /** @param  array<string, int>  $remaining */
    private function warning(?string $amount, ?Currency $currency, array $remaining): ?string
    {
        if ($amount === null || $amount === '' || $currency === null) {
            return null;
        }

        $left = $remaining[$currency->value];

        return MinorUnits::fromDecimal($amount) > $left
            ? (string) __('budgets.card_warning', [
                'amount' => self::isolated(MinorUnits::toDecimal(MinorUnits::fromDecimal($amount)).' '.$currency->label()),
                'remaining' => self::isolated(MinorUnits::toDecimal($left).' '.$currency->label()),
            ])
            : null;
    }

    /** @return array<string, array<string, int>> the remaining of the current month per line key and currency */
    private function leftByLine(?int $governorateId): array
    {
        $month = BudgetMonth::current();
        $left = [];
        foreach (Currency::cases() as $currency) {
            foreach ($this->report->lines(new BudgetPeriod($month, $currency)) as $line) {
                $left[(string) $line->ref?->key()][$currency->value] = $line->remaining();
            }
        }

        // A line with no figures at all in a currency has nothing left in it.
        return array_map(fn (array $own): array => $own + $this->zeros(), $left) + ($governorateId === null ? [] : ['g'.$governorateId => $this->zeros()]);
    }

    /** @return array<string, int> */
    private function zeros(): array
    {
        return array_fill_keys(array_column(Currency::cases(), 'value'), 0);
    }
}
