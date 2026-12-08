<?php

namespace App\Services\Budgets;

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Enums\BudgetEntryKind;
use App\Enums\Currency;
use App\Models\BudgetFund;
use App\Models\Governorate;
use App\Models\GovernorateBudgetEntry;
use App\Models\User;
use App\Repositories\Contracts\BudgetFundRepository;
use App\Repositories\Contracts\GovernorateBudgetRepository;
use App\Services\Audit\AuditLogger;
use App\Services\Lookups\LookupMapCache;
use App\Support\MinorUnits;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The append-only ledger: the page of one line (a governorate or a fund) with its figures, an extra balance or a
 * correction of it, and the monthly grid. A line is never changed afterwards; a changed monthly amount is the
 * difference as a new line with its reason.
 */
class BudgetLedgerService
{
    public const PER_PAGE = 25;

    public function __construct(
        private readonly GovernorateBudgetRepository $budgets,
        private readonly BudgetFundRepository $funds,
        private readonly BudgetReportService $report,
        private readonly LookupMapCache $lookups,
        private readonly AuditLogger $audit,
    ) {}

    /** @throws ModelNotFoundException an unknown governorate or fund */
    public function name(BudgetLineRef $line): string
    {
        if ($line->isFund()) {
            return $this->funds->find((int) $line->fundId)?->name ?? throw (new ModelNotFoundException)->setModel(BudgetFund::class, [$line->fundId]);
        }

        return $this->lookups->governorates()[(int) $line->governorateId] ?? throw (new ModelNotFoundException)->setModel(Governorate::class, [$line->governorateId]);
    }

    /** @return list<array<string, mixed>> the line's figures of the month, one row per currency */
    public function figures(BudgetLineRef $line, BudgetMonth $month): array
    {
        return array_map(function (Currency $currency) use ($line, $month): array {
            $found = collect($this->report->lines(new BudgetPeriod($month, $currency)))->first(fn (BudgetLine $each): bool => $each->ref?->key() === $line->key());
            $found ??= new BudgetLine($line, '');

            return ['currency' => $currency->value, 'currency_label' => $currency->label()] + $found->decimals();
        }, Currency::cases());
    }

    /** @return LengthAwarePaginator<int, GovernorateBudgetEntry> */
    public function entries(BudgetLineRef $line): LengthAwarePaginator
    {
        return $this->budgets->entriesPage($line, self::PER_PAGE);
    }

    /**
     * Adds an extra balance (positive) or a correction of one (negative, with its reason), for the month of its date.
     *
     * @throws ValidationException no amount, or a correction with no reason
     */
    public function recordExtra(User $actor, BudgetLineRef $line, Currency $currency, string $amount, string $entryDate, ?string $note): GovernorateBudgetEntry
    {
        $this->guard($amount, $note);

        return DB::transaction(function () use ($actor, $line, $currency, $amount, $entryDate, $note): GovernorateBudgetEntry {
            $entry = $this->budgets->addEntry($this->attributes($actor, $line, $currency, BudgetEntryKind::Extra, BudgetMonth::ofDate($entryDate), $amount, $entryDate, $note));
            $this->audit->created(AuditLogName::Budget, $entry, [
                'governorate_id' => $line->governorateId, 'budget_fund_id' => $line->fundId, 'kind' => BudgetEntryKind::Extra->value,
                'budget_month' => $entry->budget_month->toDateString(), 'currency' => $currency->value, 'amount' => $amount, 'note' => $note,
            ]);

            return $entry;
        });
    }

    /**
     * The grid of the «موازنة شهر» screen: every line of the month with the monthly amount it holds now.
     *
     * @return list<array{key: string|null, name: string, monthly: string}>
     */
    public function grid(BudgetPeriod $period): array
    {
        return array_map(
            fn (BudgetLine $line): array => ['key' => $line->ref?->key(), 'name' => $line->name, 'monthly' => MinorUnits::toDecimal($line->monthly)],
            $this->report->lines($period),
        );
    }

    /**
     * Saves the monthly amounts of a whole month. A line whose amount changed gets the difference as a new ledger line;
     * once a line already held an amount, the change needs a reason. Lines that did not change get nothing.
     *
     * @param  array<string, string>  $amounts  line key => decimal amount, for the lines of the grid
     * @return int how many lines were written
     *
     * @throws ValidationException an unknown line, or a change of an entered amount with no reason
     */
    public function saveMonth(User $actor, BudgetPeriod $period, array $amounts, ?string $note): int
    {
        $lock = Cache::lock('budget-month:'.$period->month->startDate().':'.$period->currency->value, 15);

        try {
            return $lock->block(5, fn (): int => DB::transaction(fn (): int => $this->writeMonth($actor, $period, $amounts, $note)));
        } catch (LockTimeoutException) {
            // Another manager is saving the same month and currency right now; saving twice would double the differences.
            throw ValidationException::withMessages(['amounts' => __('budgets.errors.month_busy')]);
        }
    }

    /** @param  array<string, string>  $amounts */
    private function writeMonth(User $actor, BudgetPeriod $period, array $amounts, ?string $note): int
    {
        $current = [];
        foreach ($this->report->lines($period) as $line) {
            $current[(string) $line->ref?->key()] = $line;
        }
        array_diff_key($amounts, $current) === [] || throw ValidationException::withMessages(['amounts' => __('budgets.errors.unknown_line')]);

        $changes = $this->changes($current, $amounts);
        $reason = trim((string) $note);
        $needsReason = array_filter($changes, fn (array $change): bool => $change['entered']) !== [];
        $needsReason && $reason === '' && throw ValidationException::withMessages(['note' => __('budgets.errors.change_note_required')]);

        $this->budgets->addEntries(array_map(
            fn (array $change): array => $this->row($actor, $period, $change, $reason === '' ? null : $reason),
            array_values($changes),
        ));
        $changes === [] || $this->audit->event(AuditLogName::Budget, AuditEvent::Created, null, [
            'budget_month' => $period->month->startDate(), 'currency' => $period->currency->value, 'note' => $reason === '' ? null : $reason,
            'lines' => array_map(fn (array $change): array => ['line' => $change['ref']->key(), 'amount' => MinorUnits::toDecimal($change['diff'])], array_values($changes)),
        ]);

        return count($changes);
    }

    /**
     * @param  array<string, BudgetLine>  $current
     * @param  array<string, string>  $amounts
     * @return array<string, array{ref: BudgetLineRef, diff: int, entered: bool}>
     */
    private function changes(array $current, array $amounts): array
    {
        $changes = [];
        foreach ($amounts as $key => $amount) {
            $line = $current[$key];
            $diff = MinorUnits::fromDecimal($amount) - $line->monthly;
            $diff === 0 || $changes[$key] = ['ref' => $line->ref ?? throw new ModelNotFoundException, 'diff' => $diff, 'entered' => $line->monthly !== 0];
        }

        return $changes;
    }

    /**
     * @param  array{ref: BudgetLineRef, diff: int, entered: bool}  $change
     * @return array<string, mixed>
     */
    private function row(User $actor, BudgetPeriod $period, array $change, ?string $note): array
    {
        $today = now()->timezone(config('app.business_timezone'))->toDateString();

        return $this->attributes($actor, $change['ref'], $period->currency, BudgetEntryKind::Monthly, $period->month, MinorUnits::toDecimal($change['diff']), $today, $note)
            + ['created_at' => now(), 'updated_at' => now()];
    }

    /** @return array<string, mixed> */
    private function attributes(User $actor, BudgetLineRef $line, Currency $currency, BudgetEntryKind $kind, BudgetMonth $month, string $amount, string $entryDate, ?string $note): array
    {
        return [
            'governorate_id' => $line->governorateId,
            'budget_fund_id' => $line->fundId,
            'currency' => $currency->value,
            'kind' => $kind->value,
            'budget_month' => $month->startDate(),
            'amount' => $amount,
            'entry_date' => $entryDate,
            'note' => $note,
            'created_by' => (int) $actor->getKey(),
        ];
    }

    /** The request checks the same rules; this keeps a caller that skips it from writing a nameless correction. */
    private function guard(string $amount, ?string $note): void
    {
        $negative = str_starts_with($amount, '-');
        $zero = MinorUnits::fromDecimal($amount) === 0;

        $zero && throw ValidationException::withMessages(['amount' => __('budgets.errors.amount_zero')]);
        $negative && trim((string) $note) === '' && throw ValidationException::withMessages(['note' => __('budgets.errors.note_required')]);
    }
}
