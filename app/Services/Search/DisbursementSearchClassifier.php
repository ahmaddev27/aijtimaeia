<?php

namespace App\Services\Search;

use App\Enums\DisbursementSearchKind;
use App\Enums\SearchType;
use App\Support\NumericText;

/**
 * Decides what the approval-screen box means: «15» or «15/2026» is an outgoing number, nine digits are a national ID,
 * text with letters is a name. Any other run of digits is rejected with a clear message. The ID and the name are
 * classified by the persons search classifier, so both screens read them the same way.
 */
final class DisbursementSearchClassifier
{
    /** Longest all-digit outgoing number; the next length up is the national ID. */
    private const OUTGOING_MAX_DIGITS = 8;

    public function __construct(private readonly SearchQueryClassifier $persons) {}

    public function classify(?string $input): DisbursementSearchQuery
    {
        $compact = NumericText::sanitize(trim((string) $input));

        if ($compact === '') {
            return DisbursementSearchQuery::none();
        }

        if (preg_match('#^\d+/\d+$#', $compact) === 1) {
            return DisbursementSearchQuery::outgoing($compact);
        }

        if (ctype_digit($compact)) {
            return $this->classifyDigits($compact);
        }

        return $this->fromPersonQuery($this->persons->classify($input), 'unusable');
    }

    private function classifyDigits(string $digits): DisbursementSearchQuery
    {
        if (strlen($digits) <= self::OUTGOING_MAX_DIGITS) {
            return DisbursementSearchQuery::outgoing($digits);
        }

        return $this->fromPersonQuery($this->persons->classify($digits), 'bad_digits');
    }

    private function fromPersonQuery(SearchQuery $query, string $errorKey): DisbursementSearchQuery
    {
        return match ($query->type) {
            SearchType::NationalId, SearchType::IdPrefix => DisbursementSearchQuery::person(DisbursementSearchKind::NationalId, $query),
            SearchType::Name => DisbursementSearchQuery::person(DisbursementSearchKind::Name, $query),
            SearchType::NameTooShort => DisbursementSearchQuery::invalid('name_too_short'),
            default => DisbursementSearchQuery::invalid($errorKey),
        };
    }
}
