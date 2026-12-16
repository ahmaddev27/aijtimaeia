<?php

namespace Tests\Support;

use App\Enums\BudgetEntryKind;
use App\Enums\Currency;
use App\Enums\ExternalCaseStatus;
use App\Models\BudgetFund;
use App\Models\CaseStudy;
use App\Models\ExternalCase;
use App\Models\ExternalCaseBatch;
use App\Models\GovernorateBudgetEntry;
use App\Models\User;
use App\Services\Budgets\BudgetLineRef;
use Spatie\Permission\Models\Permission;

/** Fake ledger lines, disbursed letters, funds and users for the monthly-budget tests (#276). */
final class BudgetTestKit
{
    /** The two default funds. The migration seeds them, but a truncating suite wipes them, so a test makes sure they exist. */
    public const CENTRAL = 'اللجان المركزية';

    public const EMERGENCY = 'صندوق الطوارئ';

    public static function user(string ...$permissions): User
    {
        foreach ($permissions as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        return User::factory()->create()->givePermissionTo($permissions);
    }

    /**
     * Makes sure the two default funds exist and are active-ordered, whether or not the migration rows survived.
     *
     * @return array{0: BudgetFund, 1: BudgetFund}
     */
    public static function seedFunds(): array
    {
        return [
            BudgetFund::query()->firstOrCreate(['name' => self::CENTRAL], ['sort_order' => 1, 'is_active' => true]),
            BudgetFund::query()->firstOrCreate(['name' => self::EMERGENCY], ['sort_order' => 2, 'is_active' => true]),
        ];
    }

    /** A default fund looked up by its name, created when it is missing. */
    public static function fund(string $name): BudgetFund
    {
        self::seedFunds();

        return BudgetFund::query()->where('name', $name)->firstOrFail();
    }

    public static function governorateLine(int $governorateId): BudgetLineRef
    {
        return BudgetLineRef::governorate($governorateId);
    }

    public static function fundLine(string $name): BudgetLineRef
    {
        return BudgetLineRef::fund(self::fund($name)->id);
    }

    /**
     * One ledger line; `$month` is `Y-m` and the line counts for that month, dated on its first day.
     */
    public static function entry(BudgetLineRef $line, Currency $currency, string $amount, string $month = '2026-01', BudgetEntryKind $kind = BudgetEntryKind::Monthly, ?string $note = null): GovernorateBudgetEntry
    {
        return GovernorateBudgetEntry::query()->create([
            'governorate_id' => $line->governorateId, 'budget_fund_id' => $line->fundId, 'currency' => $currency->value,
            'kind' => $kind->value, 'budget_month' => $month.'-01', 'amount' => $amount, 'entry_date' => $month.'-01', 'note' => $note,
        ]);
    }

    public static function monthly(BudgetLineRef $line, Currency $currency, string $amount, string $month = '2026-01'): GovernorateBudgetEntry
    {
        return self::entry($line, $currency, $amount, $month, BudgetEntryKind::Monthly);
    }

    public static function extra(BudgetLineRef $line, Currency $currency, string $amount, string $month = '2026-01', ?string $note = null): GovernorateBudgetEntry
    {
        return self::entry($line, $currency, $amount, $month, BudgetEntryKind::Extra, $note);
    }

    /** A disbursed case study; `$disbursedAt` is UTC and `$fundId` charges it to a fund and `$chosenGovernorateId` to another governorate instead of its own. */
    public static function study(int $governorateId, Currency $currency, string $amount, string $disbursedAt = '2026-01-20 09:00:00', ?int $fundId = null, ?int $chosenGovernorateId = null): CaseStudy
    {
        return CaseStudy::factory()->disbursed()->create([
            'governorate_id' => $governorateId, 'currency' => $currency, 'amount' => $amount, 'disbursed_at' => $disbursedAt, 'budget_fund_id' => $fundId,
            'budget_governorate_id' => $chosenGovernorateId,
        ]);
    }

    public static function pendingStudy(int $governorateId): CaseStudy
    {
        return CaseStudy::factory()->create(['governorate_id' => $governorateId]);
    }

    public static function rejectedStudy(int $governorateId): CaseStudy
    {
        return CaseStudy::factory()->rejected()->create(['governorate_id' => $governorateId]);
    }

    /** A humanitarian case disbursed at `$disbursedAt` (UTC), charged to `$fundId` when given. */
    public static function external(int $governorateId, Currency $currency, string $amount, string $disbursedAt = '2026-01-20 09:00:00', ?int $fundId = null, ?int $chosenGovernorateId = null): ExternalCase
    {
        return ExternalCase::factory()->disbursed()->create([
            'governorate_id' => $governorateId, 'currency' => $currency, 'amount' => $amount, 'disbursed_at' => $disbursedAt, 'budget_fund_id' => $fundId,
            'budget_governorate_id' => $chosenGovernorateId,
        ]);
    }

    /** A humanitarian case waiting in a batch of its governorate, ready for the committee. */
    public static function batched(int $governorateId, Currency $currency, string $amount): ExternalCase
    {
        $batch = ExternalCaseBatch::factory()->create(['governorate_id' => $governorateId]);

        return ExternalCase::factory()->create([
            'governorate_id' => $governorateId, 'batch_id' => $batch->id, 'status' => ExternalCaseStatus::InBatch,
            'currency' => $currency, 'amount' => $amount,
        ]);
    }
}
