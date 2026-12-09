<?php

namespace App\Models;

use App\Enums\BudgetEntryKind;
use App\Enums\Currency;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * One line of the budget ledger of a governorate or a fund (exactly one of the two): a positive amount or a
 * correction (negative), of a kind (monthly amount, extra balance) that counts for a budget month.
 *
 * @property int $id
 * @property int|null $governorate_id
 * @property int|null $budget_fund_id
 * @property BudgetEntryKind $kind
 * @property CarbonInterface $budget_month
 * @property Currency $currency
 * @property string $amount
 * @property CarbonInterface $entry_date
 * @property string|null $note
 * @property int|null $created_by
 */
#[Fillable(['governorate_id', 'budget_fund_id', 'kind', 'budget_month', 'currency', 'amount', 'entry_date', 'note', 'created_by'])]
class GovernorateBudgetEntry extends Model
{
    /** A ledger line is final: a mistake is fixed by a new reverse line, so no number loses its trail. */
    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('A budget entry is append-only.'));
        static::deleting(fn () => throw new LogicException('A budget entry is append-only.'));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['currency' => Currency::class, 'kind' => BudgetEntryKind::class, 'budget_month' => 'date:Y-m-d', 'amount' => 'decimal:2', 'entry_date' => 'date:Y-m-d'];
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
