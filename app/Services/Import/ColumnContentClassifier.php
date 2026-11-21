<?php

namespace App\Services\Import;

use App\Support\NationalId;
use App\Support\NumericText;
use App\Support\PhoneNormalizer;

/**
 * Decides what an unlabeled or mislabeled column holds, from its cells (docs/DATA_MODEL.md 6.3 item 6).
 */
final class ColumnContentClassifier
{
    public const PHONE = 'phone_primary';

    public const NATIONAL_ID = 'national_id';

    public const COMMITTEE = 'committee';

    /**
     * @param  list<mixed>  $cells  the column's cells; blanks are dropped here
     * @param  bool  $allowCommittee  text columns count as a committee only where the source allows it
     */
    public function classify(array $cells, bool $allowCommittee): ?string
    {
        $filled = array_values(array_filter($cells, self::isFilled(...)));
        $sample = array_slice($filled, 0, (int) config('import.classifier_sample_cells'));

        if ($sample === []) {
            return null;
        }

        return match (true) {
            $this->agrees($sample, fn (mixed $cell): bool => PhoneNormalizer::normalize($cell) !== null) => self::PHONE,
            $this->agrees($sample, fn (mixed $cell): bool => NationalId::inspect($cell)->normalized !== null) => self::NATIONAL_ID,
            $allowCommittee && $this->agrees($sample, self::isText(...)) => self::COMMITTEE,
            default => null,
        };
    }

    public static function isFilled(mixed $cell): bool
    {
        if (is_string($cell)) {
            return trim(NumericText::prepare($cell)) !== '';
        }

        return $cell !== null && ! is_bool($cell);
    }

    /** Text with letters that is not a phone number. */
    private static function isText(mixed $cell): bool
    {
        return is_string($cell)
            && preg_match('/\p{L}/u', NumericText::prepare($cell)) === 1
            && PhoneNormalizer::normalize($cell) === null;
    }

    /** @param  list<mixed>  $sample */
    private function agrees(array $sample, callable $matches): bool
    {
        $hits = count(array_filter($sample, $matches));

        return $hits / count($sample) >= (float) config('import.classifier_threshold');
    }
}
