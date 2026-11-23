<?php

namespace App\Services\Import;

use App\Enums\DataReviewType;
use App\Enums\RoleSource;

/** One row for data_reviews, built by the engine and written by the PersonWriter. */
final readonly class ReviewDraft
{
    public const VALUE_LIMIT = 500;

    public function __construct(
        public DataReviewType $type,
        public ?PersonState $person,
        public RoleSource $incomingSource,
        public string $sheet,
        public int $rowNumber,
        public ?string $field = null,
        public ?string $existingValue = null,
        public ?string $incomingValue = null,
        public ?RoleSource $existingSource = null,
    ) {}

    /** sha1(type|person_id_or_0|source|sheet|row_number|field|incoming_value), see docs/DATA_MODEL.md 6.11. */
    public function key(int $personId): string
    {
        return sha1(implode('|', [
            $this->type->value, $personId, $this->incomingSource->value, $this->sheet,
            $this->rowNumber, $this->field ?? '', self::clip($this->incomingValue) ?? '',
        ]));
    }

    /** Longer values keep their beginning, which is what a reviewer needs to recognise them. */
    public static function clip(?string $value): ?string
    {
        return $value === null ? null : mb_substr($value, 0, self::VALUE_LIMIT);
    }
}
