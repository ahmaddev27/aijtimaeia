<?php

namespace App\Services\Import\CaseStudies;

use App\Enums\CaseImportType;
use App\Services\Budgets\BudgetMonth;
use App\Support\BusinessTime;
use Carbon\CarbonImmutable;

/**
 * What the user chose on the import page: the type of the file and, for a file of disbursed studies, the one day the
 * whole file was disbursed on. The check and the import must run with the same mode, so the check hands back a token
 * that covers the file and this choice, and the import refuses any other combination.
 */
final readonly class CaseImportMode
{
    public function __construct(public CaseImportType $type, public ?string $disbursedOn = null) {}

    public function disbursed(): bool
    {
        return $this->type === CaseImportType::Disbursed;
    }

    /** One moment for the whole file: read it once, because before midday of the chosen day it is the current time. */
    public function disbursedAt(): CarbonImmutable
    {
        return BusinessTime::middayOrNow((string) $this->disbursedOn);
    }

    /** The month the studies of the file count in: the month of the payment day, or the current one for a pending file. */
    public function month(): BudgetMonth
    {
        return $this->disbursed() ? BudgetMonth::ofDate((string) $this->disbursedOn) : BudgetMonth::current();
    }

    /** The corrections and the excluded rows are part of the token too: the import must run on exactly what the check showed. */
    public function token(string $fileHash, ?ImportCorrections $corrections = null, ?ImportExclusions $exclusions = null): string
    {
        $parts = [$fileHash, $this->type->value, $this->disbursed() ? $this->disbursedOn : '', $corrections?->digest() ?? '', $exclusions?->digest() ?? ''];

        return hash_hmac('sha256', implode('|', $parts), (string) config('app.key'));
    }
}
