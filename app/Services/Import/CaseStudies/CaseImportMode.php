<?php

namespace App\Services\Import\CaseStudies;

use App\Enums\CaseImportType;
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

    /** Midday of the chosen day in the business zone, so the month of the sheet is the chosen one whatever the zone offset. */
    public function disbursedAt(): CarbonImmutable
    {
        return BusinessTime::startOfDayUtc((string) $this->disbursedOn)->addHours(12);
    }

    /** The corrections and the excluded rows are part of the token too: the import must run on exactly what the check showed. */
    public function token(string $fileHash, ?ImportCorrections $corrections = null, ?ImportExclusions $exclusions = null): string
    {
        $parts = [$fileHash, $this->type->value, $this->disbursed() ? $this->disbursedOn : '', $corrections?->digest() ?? '', $exclusions?->digest() ?? ''];

        return hash_hmac('sha256', implode('|', $parts), (string) config('app.key'));
    }
}
