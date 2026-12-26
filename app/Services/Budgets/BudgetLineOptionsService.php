<?php

namespace App\Services\Budgets;

use App\Repositories\Contracts\BudgetFundRepository;
use App\Repositories\Contracts\GovernorateBudgetRepository;
use App\Services\Lookups\LookupMapCache;

/**
 * The «البند» choices for correcting a payment that was already made, and the name of the line it is charged to.
 *
 * They come in the shape of the approval card but without its figures: what is left of this month says nothing about a
 * payment of another one, and reading it costs the whole monthly report.
 */
class BudgetLineOptionsService
{
    private const SWITCHED_OFF = ' (معطّلة)';

    public function __construct(
        private readonly BudgetFundRepository $funds,
        private readonly GovernorateBudgetRepository $budgets,
        private readonly LookupMapCache $lookups,
    ) {}

    /**
     * The active governorates other than the record's own and the active funds, plus the line the payment is charged to
     * when that one was switched off since. It has to be in the list: the screen shows the record's own governorate for a
     * stored line it does not find, and a save would then move the money without anyone choosing it.
     *
     * @param  int|null  $chosenGovernorateId  the governorate chosen for the payment, null for the record's own (BudgetLineRef::chosen())
     * @return array{remaining: list<never>, governorates: list<array{id: int, name: string, remaining: list<never>}>, funds: list<array{id: int, name: string, remaining: list<never>}>, warning: null}
     */
    public function options(?int $ownGovernorateId, ?int $chosenGovernorateId, ?int $fundId): array
    {
        return [
            'remaining' => [],
            'governorates' => $this->listed($this->governorates($ownGovernorateId, $chosenGovernorateId)),
            'funds' => $this->listed($this->funds($fundId)),
            'warning' => null,
        ];
    }

    /** The name of a line for a screen that only shows it, null when the record has none. */
    public function nameOf(?BudgetLineRef $line): ?string
    {
        return match (true) {
            $line === null => null,
            $line->isFund() => $this->fundName((int) $line->fundId),
            default => $this->lookups->governorates()[(int) $line->governorateId] ?? null,
        };
    }

    /** @return array<int, string> id => name */
    private function governorates(?int $ownId, ?int $chosenId): array
    {
        $names = $this->lookups->governorates();
        $options = [];

        foreach (array_diff($this->budgets->activeGovernorateIds(), [$ownId]) as $id) {
            $options[$id] = $names[$id] ?? '';
        }

        return $this->withCharged($options, $chosenId, fn (int $id): ?string => $names[$id] ?? null);
    }

    /** @return array<int, string> id => name */
    private function funds(?int $chargedId): array
    {
        return $this->withCharged($this->funds->active()->pluck('name', 'id')->all(), $chargedId, $this->fundName(...));
    }

    /**
     * @param  array<int, string>  $options
     * @param  callable(int): (string|null)  $nameOf
     * @return array<int, string>
     */
    private function withCharged(array $options, ?int $chargedId, callable $nameOf): array
    {
        return $chargedId === null || isset($options[$chargedId])
            ? $options
            : $options + [$chargedId => $nameOf($chargedId).self::SWITCHED_OFF];
    }

    private function fundName(int $id): ?string
    {
        return $this->funds->find($id)?->name;
    }

    /**
     * @param  array<int, string>  $options
     * @return list<array{id: int, name: string, remaining: list<never>}>
     */
    private function listed(array $options): array
    {
        return array_map(
            fn (int $id, string $name): array => ['id' => $id, 'name' => $name, 'remaining' => []],
            array_keys($options),
            $options,
        );
    }
}
