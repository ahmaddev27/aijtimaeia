<?php

namespace App\Services\SheetCheck;

use App\Enums\SheetCheckNote;
use App\Enums\SheetCheckReason;
use App\Enums\SheetCheckStatus;
use App\Enums\SheetNameRelation;

/** The answer for one row of the sheet. */
final readonly class SheetRowResult
{
    public const BY_ID = 'id';

    public const BY_NAME = 'name';

    public const BY_CHOICE = 'choice';

    /**
     * @param  SheetCheckReason|null  $reason  only for «لم يستلم» and «غير موجود»
     * @param  string|null  $matchedBy  self::BY_ID, self::BY_NAME or self::BY_CHOICE
     * @param  list<array{note: SheetCheckNote, detail: string|null}>  $notes  in the order of the enum
     * @param  list<array{entity: SheetEntity, relation: SheetNameRelation}>  $candidates  who the user may choose from
     * @param  int  $moreCandidates  near people beyond the list; none of them received
     * @param  string|null  $choiceToken  a digest of the row and its candidates; null when there is nothing to choose
     * @param  string|null  $choice  the ref the user chose, or SheetCheckOptions::NOBODY
     * @param  int|null  $duplicateOf  the Excel row that already counts this person
     * @param  list<int>  $duplicateRows  on the row that counts: the other Excel rows of the same person
     */
    public function __construct(
        public SheetRow $row,
        public SheetCheckStatus $status,
        public ?SheetCheckReason $reason = null,
        public ?SheetEntity $person = null,
        public ?string $matchedBy = null,
        public array $notes = [],
        public array $candidates = [],
        public int $moreCandidates = 0,
        public ?string $choiceToken = null,
        public ?string $choice = null,
        public ?int $duplicateOf = null,
        public array $duplicateRows = [],
    ) {}

    public function has(SheetCheckNote $note): bool
    {
        return in_array($note, array_column($this->notes, 'note'), true);
    }
}
