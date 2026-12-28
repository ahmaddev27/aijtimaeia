<?php

namespace App\Services\Governorate;

use App\Enums\Currency;
use App\Exceptions\ExportLimitReached;
use App\Models\GovernorateLetter;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Export\ExportConcurrencyGuard;
use App\Services\Pdf\GovernorateLetterDocument;
use App\Services\Pdf\GovernorateLetterRenderer;
use App\Services\Word\GovernorateLetterWordRenderer;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Closure;

/**
 * Prints a saved letter (#255) as a PDF or a Word file, built in memory from the letter's own snapshot and never stored;
 * the number is the one given at sending. A print holds the same per-user lock and system slot as an export, and every
 * file that was built is written to the audit trail with ids only.
 */
class GovernorateLetterPrinter
{
    private const AUDIT_TABLE = 'governorate_letter_pdf';

    public function __construct(
        private readonly GovernorateLetterRenderer $renderer,
        private readonly GovernorateLetterWordRenderer $wordRenderer,
        private readonly ExportConcurrencyGuard $guard,
        private readonly AuditLogger $audit,
        private readonly ProposedTotals $totals,
    ) {}

    /** @throws ExportLimitReached another export or print holds the slot */
    public function pdf(User $user, GovernorateLetter $letter): string
    {
        return $this->produce($user, $letter, 'pdf', fn (): string => $this->renderer->render($this->document($letter)));
    }

    /** @throws ExportLimitReached another export or print holds the slot */
    public function word(User $user, GovernorateLetter $letter): string
    {
        return $this->produce($user, $letter, 'docx', fn (): string => $this->wordRenderer->render($this->document($letter)));
    }

    /** @param  Closure(): string  $build */
    private function produce(User $user, GovernorateLetter $letter, string $format, Closure $build): string
    {
        $details = ['type' => self::AUDIT_TABLE, 'format' => $format];

        try {
            $file = $this->guard->run((int) $user->getAuthIdentifier(), $build);
        } catch (ExportLimitReached $refused) {
            $this->audit->exportRefused(self::AUDIT_TABLE, [], $refused->reason, $details);

            throw $refused;
        }

        $this->audit->exported(self::AUDIT_TABLE, [], 1, [...$details, 'governorate_letter_id' => $letter->getKey()]);

        return $file;
    }

    /** `15-2026`: the number and year only, never a name. */
    public static function fileStem(GovernorateLetter $letter): string
    {
        return $letter->letter_number.'-'.$letter->letter_year;
    }

    private function document(GovernorateLetter $letter): GovernorateLetterDocument
    {
        return new GovernorateLetterDocument(
            letterNumber: $letter->displayNumber(),
            letterDate: CarbonImmutable::parse($letter->letter_date),
            governorate: $letter->governorate_name,
            accountName: $letter->account_name,
            note: $letter->note,
            rows: array_map(fn (array $row, int $index): array => [
                'serial' => $index + 1,
                'name' => $row['name'],
                'nationalId' => $row['national_id'],
                'phone' => $row['phone'],
                'region' => $row['region'],
                'summary' => $row['summary'],
                'proposed' => $this->proposed($row),
            ], $letter->snapshot, array_keys($letter->snapshot)),
            proposedTotals: $this->totals->labels($letter->snapshot),
        );
    }

    /** @param array<string, mixed> $row a frozen snapshot row */
    private function proposed(array $row): ?string
    {
        $currency = Currency::tryFrom((string) ($row['proposed_currency'] ?? ''));

        return $currency === null || ! isset($row['proposed_amount']) ? null : Money::exact((string) $row['proposed_amount'], $currency);
    }
}
