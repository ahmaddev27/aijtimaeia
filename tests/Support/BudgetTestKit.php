<?php

namespace Tests\Support;

use App\Enums\Currency;
use App\Enums\ExternalCaseStatus;
use App\Models\CaseStudy;
use App\Models\ExternalCase;
use App\Models\ExternalCaseBatch;
use App\Models\GovernorateBudgetEntry;
use App\Models\User;
use Spatie\Permission\Models\Permission;

/** Fake ledger lines, disbursed letters and users for the governorate-budget tests (#248). */
final class BudgetTestKit
{
    public static function user(string ...$permissions): User
    {
        foreach ($permissions as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        return User::factory()->create()->givePermissionTo($permissions);
    }

    public static function entry(int $governorateId, Currency $currency, string $amount, string $date = '2026-01-10', ?string $note = null): GovernorateBudgetEntry
    {
        return GovernorateBudgetEntry::query()->create([
            'governorate_id' => $governorateId, 'currency' => $currency->value, 'amount' => $amount, 'entry_date' => $date, 'note' => $note,
        ]);
    }

    /** A disbursed case study; `$disbursedAt` is UTC. */
    public static function study(int $governorateId, Currency $currency, string $amount, string $disbursedAt = '2026-01-20 09:00:00'): CaseStudy
    {
        return CaseStudy::factory()->disbursed()->create([
            'governorate_id' => $governorateId, 'currency' => $currency, 'amount' => $amount, 'disbursed_at' => $disbursedAt,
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

    /** A humanitarian case disbursed at `$disbursedAt` (UTC). */
    public static function external(int $governorateId, Currency $currency, string $amount, string $disbursedAt = '2026-01-20 09:00:00'): ExternalCase
    {
        return ExternalCase::factory()->disbursed()->create([
            'governorate_id' => $governorateId, 'currency' => $currency, 'amount' => $amount, 'disbursed_at' => $disbursedAt,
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
