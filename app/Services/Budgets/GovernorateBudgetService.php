<?php

namespace App\Services\Budgets;

use App\Enums\AuditLogName;
use App\Enums\Currency;
use App\Models\Governorate;
use App\Models\GovernorateBudgetEntry;
use App\Models\User;
use App\Repositories\Contracts\GovernorateBudgetRepository;
use App\Services\Audit\AuditLogger;
use App\Services\Lookups\LookupMapCache;
use App\Support\MinorUnits;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** The ledger of one governorate: its figures per currency, its lines, and the append-only way to add one. */
class GovernorateBudgetService
{
    public const PER_PAGE = 25;

    public function __construct(
        private readonly GovernorateBudgetRepository $budgets,
        private readonly BudgetReportService $report,
        private readonly LookupMapCache $lookups,
        private readonly AuditLogger $audit,
    ) {}

    /** @throws ModelNotFoundException a governorate that does not exist */
    public function name(int $governorateId): string
    {
        return $this->lookups->governorates()[$governorateId] ?? throw (new ModelNotFoundException)->setModel(Governorate::class, [$governorateId]);
    }

    /** @return list<array<string, mixed>> the cumulative figures of this governorate, one row per currency it has a line in */
    public function figures(int $governorateId): array
    {
        return $this->report->report(new BudgetFilters(governorateId: $governorateId))['rows'];
    }

    /** @return LengthAwarePaginator<int, GovernorateBudgetEntry> */
    public function entries(int $governorateId): LengthAwarePaginator
    {
        return $this->budgets->entriesPage($governorateId, self::PER_PAGE);
    }

    /**
     * Adds an allocation (positive) or a correction (negative, with its reason). A line is never changed afterwards.
     *
     * @throws ValidationException a correction with no reason, or no amount
     */
    public function record(User $actor, int $governorateId, Currency $currency, string $amount, string $entryDate, ?string $note): GovernorateBudgetEntry
    {
        $this->guard($amount, $note);

        return DB::transaction(function () use ($actor, $governorateId, $currency, $amount, $entryDate, $note): GovernorateBudgetEntry {
            $entry = $this->budgets->addEntry([
                'governorate_id' => $governorateId,
                'currency' => $currency->value,
                'amount' => $amount,
                'entry_date' => $entryDate,
                'note' => $note,
                'created_by' => (int) $actor->getKey(),
            ]);

            $this->audit->created(AuditLogName::Budget, $entry, [
                'governorate_id' => $governorateId, 'currency' => $currency->value, 'amount' => $amount, 'entry_date' => $entryDate, 'note' => $note,
            ]);

            return $entry;
        });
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
