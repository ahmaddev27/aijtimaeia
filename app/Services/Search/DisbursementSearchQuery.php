<?php

namespace App\Services\Search;

use App\Enums\DisbursementSearchKind;

/**
 * The classified input of the approval screen: its kind, the text for an outgoing number, the person query for an ID
 * or a name, and the validation message key when the input is not usable.
 */
final readonly class DisbursementSearchQuery
{
    public function __construct(
        public DisbursementSearchKind $kind,
        public string $outgoingInput = '',
        public ?SearchQuery $person = null,
        public ?string $errorKey = null,
    ) {}

    public static function none(): self
    {
        return new self(DisbursementSearchKind::None);
    }

    public static function outgoing(string $input): self
    {
        return new self(DisbursementSearchKind::OutgoingNumber, $input);
    }

    public static function person(DisbursementSearchKind $kind, SearchQuery $person): self
    {
        return new self($kind, '', $person);
    }

    public static function invalid(string $errorKey): self
    {
        return new self(DisbursementSearchKind::Invalid, errorKey: $errorKey);
    }
}
